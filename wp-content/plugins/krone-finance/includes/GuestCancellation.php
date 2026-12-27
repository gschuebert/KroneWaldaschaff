<?php
namespace Krone\Finance;

defined( 'ABSPATH' ) || exit;

final class GuestCancellation {
	// Guest cancellation stays limited to the local test environment.
	public static function enabled(): bool {
		return 'local' === wp_get_environment_type();
	}

	private static function offer( bool $lock ): ?array {
		global $wpdb;
		if ( 'booking' !== \VikRequest::getString( 'view' ) ||
			\VikBooking::getReservationModCanc() <= 2 || \VikBooking::getReservationModCancMin() > 0 ) {
			return null;
		}
		$sid = \VikRequest::getString( 'sid', '', 'request' );
		$ts = \VikRequest::getString( 'ts', '', 'request' );
		if ( empty( $sid ) || ! ctype_digit( $ts ) || (int) $ts < 1 ) {
			return null;
		}
		$orders = $wpdb->get_results( $wpdb->prepare(
			"SELECT id, checkin, checkout, checked, roomsnum FROM {$wpdb->prefix}vikbooking_orders
			 WHERE BINARY sid = %s AND ts = %d AND status = 'confirmed' AND checked = 0 LIMIT 2" . ( $lock ? ' FOR UPDATE' : '' ),
			$sid, (int) $ts
		), ARRAY_A );
		if ( 1 !== count( $orders ) ) {
			return null;
		}
		$order = $orders[0];
		$expiry = \VikBooking::expiredBookingRevokeAccessDays();
		if ( $expiry && time() > strtotime( "+$expiry days", (int) $order['checkout'] ) ) {
			return null;
		}
		$id = (int) $order['id'];
		$row = VikBooking::bookings( $id )[0] ?? null;
		if ( ! $row || RefundOperations::pending( $id ) ) {
			return null;
		}
		$preview = self::preview( $row + $order, current_datetime() );
		if ( ! $preview ) {
			return null;
		}
		$action = 'kf_cancel_' . hash( 'sha256', json_encode( array( $id, $sid, $ts, $order['checkin'], $preview ), JSON_THROW_ON_ERROR ) );
		return compact( 'id', 'preview', 'action' );
	}

	public static function submit(): void {
		if ( ! self::enabled() || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! isset( $_POST['kf_cancel'] ) ) {
			return;
		}
		// Redirect to the booking page so the answer stays inside the site's own layout.
		[ $status ] = self::cancel( $_POST['kf_cancel'] );
		wp_safe_redirect( self::booking_url( $status ), 303 );
		exit;
	}

	/** Returns the result status and the message for the guest. */
	public static function cancel( $nonce ): array {
		try {
			$offer = self::confirm( $nonce );
		} catch ( \Throwable $error ) {
			return array( 'error', 'Die Stornierung konnte nicht bestätigt werden. Bitte prüfen Sie Ihre Buchung erneut.' );
		}
		return array( 'ok', self::receipt( $offer['id'] ) );
	}

	private static function booking_url( string $status ): string {
		$page = get_queried_object_id();
		$url = $page ? get_permalink( $page ) : home_url( '/' );
		$view = \VikRequest::getString( 'view', '', 'request' );
		return add_query_arg( array(
			'view'         => '' === $view ? 'booking' : $view,
			'sid'          => \VikRequest::getString( 'sid', '', 'request' ),
			'ts'           => \VikRequest::getString( 'ts', '', 'request' ),
			'kf_cancelled' => $status,
		), $url );
	}

	private static function notice(): string {
		$status = \VikRequest::getString( 'kf_cancelled' );
		if ( ! in_array( $status, array( 'ok', 'error' ), true ) ) {
			return '';
		}
		$message = 'error' === $status
			? 'Die Stornierung konnte nicht bestätigt werden. Bitte prüfen Sie Ihre Buchung erneut.'
			: self::receipt( self::cancelled_booking() );
		if ( '' === $message ) {
			return '';
		}
		return '<section class="vbo-guest-cancellation-preview" role="status" style="margin:2rem 0;padding:clamp(1rem,3vw,2rem);border:1px solid #d8d1c5;border-radius:8px;background:#fff;color:#292722;max-width:42rem">'
			. '<p style="margin:0">' . esc_html( $message ) . '</p></section>';
	}

	private static function cancelled_booking(): int {
		global $wpdb;
		if ( 'booking' !== \VikRequest::getString( 'view' ) ) {
			return 0;
		}
		$sid = \VikRequest::getString( 'sid', '', 'request' );
		$ts = \VikRequest::getString( 'ts', '', 'request' );
		if ( empty( $sid ) || ! ctype_digit( $ts ) || (int) $ts < 1 ) {
			return 0;
		}
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT id FROM {$wpdb->prefix}vikbooking_orders
			 WHERE BINARY sid = %s AND ts = %d AND status = 'cancelled' LIMIT 2",
			$sid, (int) $ts
		), ARRAY_A );
		return 1 === count( (array) $rows ) ? (int) $rows[0]['id'] : 0;
	}

	private static function confirm( $nonce ): array {
		global $wpdb;
		if ( ! is_string( $nonce ) || \JFactory::getDbo()->getPrefix() !== $wpdb->prefix ||
			'0' !== (string) $wpdb->get_var( 'SELECT @@in_transaction' ) || false === $wpdb->query( 'START TRANSACTION' ) ) {
			throw new \RuntimeException();
		}
		try {
			$offer = self::offer( true );
			if ( ! $offer || ! wp_verify_nonce( $nonce, $offer['action'] ) ) {
				throw new \RuntimeException();
			}
			$id = $offer['id'];
			$fee = number_format( $offer['preview']['fee'] / 100, 2, '.', '' );
			$model = new \VBOModelReservation();
			$model->setCaller( 'Krone Finance · Gaststorno am Anreisetag' );
			$model->setHistoryData( array( 'kf_guest' => true, 'canc_fee' => $fee ) );
			// Native history and cancellation listeners must see the agreed fee.
			if ( false === $wpdb->update( $wpdb->prefix . 'vikbooking_orders', array( 'canc_fee' => $fee ),
				array( 'id' => $id, 'status' => 'confirmed', 'checked' => 0 ) ) ||
				! $model->delete( array( 'booking_id' => $id, 'purge_remove' => false ) ) || $model->getError() ) {
				throw new \RuntimeException();
			}
			$entry = Journal::read( $id )[0] ?? null;
			$row = VikBooking::bookings( $id )[0] ?? null;
			// The native cancellation appends further history rows after the CB entry.
			$history = array_column( is_array( $row['history'] ?? null ) ? $row['history'] : array(), null, 'id' );
			$last = $history[ $entry['history_id'] ?? 0 ] ?? null;
			$data = json_decode( $last['data'] ?? '', true );
			if ( 'CB' !== ( $entry['event_type'] ?? null ) || 'recorded' !== $entry['status'] ||
				! $last || true !== ( $data['kf_guest'] ?? false ) ||
				! $row || 'cancelled' !== $row['status'] || Finance::cents( $row['canc_fee'] ) !== $offer['preview']['fee'] ||
				false === $wpdb->query( 'COMMIT' ) ) {
				throw new \RuntimeException();
			}
		} catch ( \Throwable $error ) {
			$wpdb->query( 'ROLLBACK' );
			throw $error;
		}
		return $offer;
	}

	private static function money( int $cents, string $currency ): string {
		return number_format( $cents / 100, 2, ',', '.' ) . ' ' . ( 'EUR' === $currency ? '€' : $currency );
	}

	/** The cancellation is final. Report the refund state instead of promising a payout. */
	private static function receipt( int $booking ): string {
		$notice = 'Ihre Reservierung wurde storniert.';
		$row = VikBooking::bookings( $booking )[0] ?? null;
		if ( ! $row || 'cancelled' !== $row['status'] ) {
			return $notice;
		}
		$currency = (string) ( $row['currency'] ?? '' );
		$fee = Finance::cents( $row['canc_fee'] ?? null );
		$paid = $row['finance']['net'] ?? null;
		if ( null === $fee || ! is_int( $paid ) || ! preg_match( '/^[A-Z]{3}$/D', $currency ) ) {
			return $notice;
		}
		if ( $paid < $fee ) {
			return $notice . ' Es sind noch ' . self::money( $fee - $paid, $currency ) . ' zu zahlen.';
		}
		$refund = $paid - $fee;
		if ( $refund < 1 ) {
			return $notice;
		}
		$text = 'Die Rückerstattung von ' . self::money( $refund, $currency );
		try {
			if ( 0 !== $row['finance']['balance'] ) {
				// Without a recorded automatic refund this returns without any provider call.
				StripeRefund::backend_cancellation( $booking );
				$row = VikBooking::bookings( $booking )[0] ?? null;
			}
			if ( $row && 'cancelled' === $row['status'] && 0 === $row['finance']['balance'] ) {
				return $notice . ' ' . $text . ' wurde über das ursprünglich verwendete Zahlungsmittel veranlasst.';
			}
		} catch ( \Throwable $error ) {
			error_log( 'Krone Finance: Gaststorno für Buchung #' . $booking . ' prüfen.' );
		}
		return $notice . ' ' . $text . ' wird nach Prüfung über das ursprünglich verwendete Zahlungsmittel veranlasst.';
	}

	public static function append_preview( $output, $tag ) {
		if ( 'vikbooking' !== $tag || ! is_string( $output ) || '' === trim( $output ) ) {
			return $output;
		}

		try {
			$notice = self::notice();
			if ( '' !== $notice ) {
				return $output . $notice;
			}
			$offer = self::offer( false );
			if ( ! $offer ) {
				return $output;
			}
			$preview = $offer['preview'];
			$confirmable = self::enabled();
			ob_start();
			try {
				require __DIR__ . '/../templates/guest-cancellation.php';
				return $output . ob_get_contents();
			} finally {
				ob_end_clean();
			}
		} catch ( \Throwable $error ) {
			// A preview failure must not interrupt the native booking page.
			return $output;
		}
	}

	public static function preview( array $row, \DateTimeImmutable $now ): ?array {
		if ( 'confirmed' !== $row['status'] || '0' !== (string) $row['checked'] ||
			! empty( $row['channel'] ) || ! empty( $row['idorderota'] ) ||
			null === $row['finance']['balance'] || ! is_int( $row['finance']['net'] ) ||
			$row['finance']['net'] < 0 || ! preg_match( '/^[A-Z]{3}$/D', (string) $row['currency'] ) ) {
			return null;
		}
		$id = (int) $row['id'];
		$snapshot = get_option( 'krone_finance_cancellation_' . $id, false );
		if ( empty( $snapshot['timezone'] ) || count( $snapshot['rooms'] ?? array() ) !== (int) $row['roomsnum'] ) {
			return null;
		}
		$zone = new \DateTimeZone( $snapshot['timezone'] );
		$day = $now->setTimezone( $zone )->format( 'Y-m-d' );
		$arrival = $now->setTimestamp( (int) $row['checkin'] )->setTimezone( $zone );
		if ( $day !== ( $snapshot['arrival'] ?? null ) || $day !== $arrival->format( 'Y-m-d' ) ) {
			return null;
		}
		$prices = get_option( 'steuer2027_prices_' . $id, array() );
		$fee = CancellationPolicy::fee_details( $snapshot, 'CW', $now, is_array( $prices ) ? $prices : array() );
		if ( ! $fee || $fee['total'] <= 0 ) {
			return null;
		}
		$paid = $row['finance']['net'];
		return array(
			'percent'   => $fee['percent'],
			'breakfast' => $snapshot['supplement']['breakfast'],
			'currency'  => $row['currency'],
			'paid'      => $paid,
			'fee'       => $fee['total'],
			'refund'    => max( 0, $paid - $fee['total'] ),
			// Mirrors the opt-in CancellationSnapshot requires for an automatic payout.
			'automatic' => true === ( $snapshot['supplement']['refund'] ?? null ),
		);
	}
}
