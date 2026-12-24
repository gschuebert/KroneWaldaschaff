<?php
namespace Krone\Finance;

defined( 'ABSPATH' ) || exit;

final class GuestCancellation {
	// No public submission until the payout step is connected.
	public static function isolated(): bool {
		return 'cli' === PHP_SAPI && defined( 'KRONE_FINANCE_ISOLATED_TEST' ) && true === KRONE_FINANCE_ISOLATED_TEST
			&& 'local' === wp_get_environment_type();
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
		if ( ! self::isolated() || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! isset( $_POST['kf_cancel'] ) ) {
			return;
		}
		try {
			self::confirm( $_POST['kf_cancel'] );
		} catch ( \Throwable $error ) {
			wp_die( 'Die Stornierung konnte nicht bestätigt werden. Bitte prüfen Sie Ihre Buchung erneut.', '', array( 'response' => 409 ) );
			return;
		}
		wp_die( 'Ihre Reservierung wurde storniert. Die Rückerstattung steht noch aus.', '', array( 'response' => 200 ) );
	}

	private static function confirm( $nonce ): void {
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
			$history = $row['history'] ?? array();
			$last = end( $history );
			$data = json_decode( $last['data'] ?? '', true );
			if ( 'CB' !== ( $entry['event_type'] ?? null ) || 'recorded' !== $entry['status'] ||
				! $last || $last['id'] !== $entry['history_id'] || true !== ( $data['kf_guest'] ?? false ) ||
				! $row || 'cancelled' !== $row['status'] || Finance::cents( $row['canc_fee'] ) !== $offer['preview']['fee'] ||
				false === $wpdb->query( 'COMMIT' ) ) {
				throw new \RuntimeException();
			}
		} catch ( \Throwable $error ) {
			$wpdb->query( 'ROLLBACK' );
			throw $error;
		}
	}

	public static function append_preview( $output, $tag ) {
		if ( 'vikbooking' !== $tag || ! is_string( $output ) || '' === trim( $output ) ) {
			return $output;
		}

		try {
			$offer = self::offer( false );
			if ( ! $offer ) {
				return $output;
			}
			$preview = $offer['preview'];
			$confirmable = self::isolated();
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
		);
	}
}
