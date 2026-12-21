<?php
namespace Krone\Finance;

defined( 'ABSPATH' ) || exit;

/** Internal sandbox bookkeeping. No HTTP handler or provider calls. */
final class RefundOperations {
	public static function pending( int $booking ): ?array {
		global $wpdb;
		$table = Database::refund_operations();
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE active_booking = %d", $booking ), ARRAY_A );
		if ( $wpdb->last_error ) {
			throw new \RuntimeException( 'Erstattungsvorgänge nicht verfügbar.' );
		}
		return $row;
	}

	public static function snapshot( array $row, array $source ): string {
		return hash( 'sha256', wp_json_encode( array( $row['status'], $row['finance']['total'],
			$row['finance']['due'], $row['finance']['net'], $row['finance']['refund'], $source ) ) );
	}

	private static function begin(): void {
		global $wpdb;
		if ( \JFactory::getDbo()->getPrefix() !== $wpdb->prefix || '0' !== (string) $wpdb->get_var( 'SELECT @@in_transaction' ) ||
			false === $wpdb->query( 'START TRANSACTION' ) ) {
			throw new \RuntimeException( 'Keine separate Erstattungstransaktion möglich.' );
		}
	}

	private static function lock_booking( int $id ): array {
		global $wpdb;
		$before = $wpdb->get_row( $wpdb->prepare(
			"SELECT id, total, totpaid, refund FROM {$wpdb->prefix}vikbooking_orders WHERE id = %d FOR UPDATE", $id
		), ARRAY_A );
		if ( ! $before ) {
			throw new \RuntimeException( 'Buchung konnte nicht gesperrt werden.' );
		}
		return $before;
	}

	private static function state( int $booking, int $payment, int $amount ): array {
		$row = VikBooking::bookings( $booking )[0] ?? null;
		if ( ! $row || (int) $row['id'] !== $booking ) {
			throw new \RuntimeException( 'Buchung fehlt.' );
		}
		$overview = Refunds::overview( $row, Journal::read( $booking ) );
		$source = $overview['payments'][ $payment ] ?? null;
		if ( $overview['review'] || ! $source || 'stripe.php' !== $source['provider'] ||
			$amount <= 0 || $amount > $overview['need'] || $amount > $source['amount'] - $source['refund'] ) {
			throw new \RuntimeException( 'Erstattungsbetrag oder Zahlungszuordnung prüfen.' );
		}
		return array(
			'payment_intent' => $source['reference'],
			'currency'       => $row['currency'],
			'snapshot'       => self::snapshot( $row, $source ),
		);
	}

	/** Only a new reservation may initiate a request. Reuse its UUID as the provider idempotency key. */
	public static function reserve( string $key, int $booking, int $payment, int $amount, ?string $expected = null ): void {
		global $wpdb;
		$user = get_current_user_id();
		if ( ! $user || $booking < 1 || ! wp_is_uuid( $key, 4 ) || strtolower( $key ) !== $key ) {
			throw new \RuntimeException( 'Ungültige Erstattungsfreigabe.' );
		}
		self::begin();
		$previous = $wpdb->suppress_errors();
		try {
			self::lock_booking( $booking );
			$data = self::state( $booking, $payment, $amount );
			if ( null !== $expected && $expected !== $data['snapshot'] ) {
				throw new \RuntimeException( 'Die Vorschau ist nicht mehr aktuell.' );
			}
			if ( 1 !== $wpdb->insert( Database::refund_operations(), $data + array(
				'request_key'    => $key,
				'booking_id'     => $booking,
				'active_booking' => $booking,
				'payment_id'     => $payment,
				'amount_minor'   => $amount,
				'approved_by'    => $user,
				'approved_at'    => gmdate( 'Y-m-d H:i:s' ),
			) ) || false === $wpdb->query( 'COMMIT' ) ) {
				throw new \RuntimeException( 'Erstattung bereits vorgemerkt oder Speicherung fehlgeschlagen.' );
			}
		} catch ( \Throwable $error ) {
			$wpdb->query( 'ROLLBACK' );
			throw $error;
		} finally {
			$wpdb->suppress_errors( $previous );
		}
	}

	/** Accept only a provider response obtained server-side, never submitted form fields. */
	public static function confirm( string $key, object $refund ): void {
		global $wpdb;
		$table = Database::refund_operations();
		if ( false !== ( $refund->livemode ?? null ) || 'succeeded' !== ( $refund->status ?? null ) ||
			$key !== ( $refund->metadata->kf_request ?? null ) || ! is_int( $refund->amount ?? null ) ||
			! preg_match( '/^re_[A-Za-z0-9]{1,188}$/D', $refund->id ?? '' ) ) {
			throw new \RuntimeException( 'Keine bestätigte Sandbox-Erstattung.' );
		}
		$sql = $wpdb->prepare(
			"UPDATE $table SET refund_id = %s, confirmed_at = UTC_TIMESTAMP()
			 WHERE request_key = %s AND payment_intent = %s AND amount_minor = %d AND currency = %s
			 AND active_booking IS NOT NULL AND refund_id IS NULL",
			$refund->id, $key, $refund->payment_intent ?? '', $refund->amount, strtoupper( $refund->currency ?? '' )
		);
		$previous = $wpdb->suppress_errors();
		try {
			if ( 1 !== $wpdb->query( $sql ) ) {
				throw new \RuntimeException( 'Erstattung nicht eindeutig bestätigt. Vorgang prüfen.' );
			}
		} finally {
			$wpdb->suppress_errors( $previous );
		}
	}

	public static function parent_payment( string $key, array $row, string $reference, ?string $currency, ?int $amount ): ?int {
		global $wpdb;
		$table = Database::refund_operations();
		$id = $wpdb->get_var( $wpdb->prepare(
			"SELECT payment_id FROM $table WHERE request_key = %s AND booking_id = %d AND payment_intent = %s
			 AND currency = %s AND amount_minor = %d AND refund_id IS NOT NULL AND (history_id IS NULL OR history_id = %d)",
			$key, $row['idorder'], $reference, $currency, $amount, $row['id']
		) );
		return $id ? (int) $id : null;
	}

	/** Retry only the local transaction after provider success. */
	public static function post( string $key ): void {
		global $wpdb;
		$table = Database::refund_operations();
		$orders = $wpdb->prefix . 'vikbooking_orders';
		$journal = Database::table();
		self::begin();
		try {
			$op = $wpdb->get_row( $wpdb->prepare(
				"SELECT * FROM $table WHERE request_key = %s AND refund_id IS NOT NULL AND active_booking IS NOT NULL FOR UPDATE", $key
			), ARRAY_A );
			if ( ! $op ) {
				throw new \RuntimeException( 'Keine offene bestätigte Erstattung.' );
			}
			$id = (int) $op['booking_id'];
			$before = self::lock_booking( $id );
			$amount = (int) $op['amount_minor'];
			$state = self::state( $id, (int) $op['payment_id'], $amount );
			if ( array_diff_assoc( $state, $op ) ) {
				throw new \RuntimeException( 'Buchungsstand inzwischen geändert.' );
			}
			VikBooking::record_refund( $before, $op );
			$history = $wpdb->get_row( $wpdb->prepare(
				"SELECT j.history_id, h.data FROM $journal j JOIN $orders o ON o.id = j.booking_id
				 JOIN {$wpdb->prefix}vikbooking_orderhistory h ON h.id = j.history_id AND h.idorder = o.id
				 WHERE j.booking_id = %d AND j.parent_event_id = %d AND j.event_type = 'RF' AND j.status = 'recorded'
				 AND j.amount_minor = %d AND j.current_paid = %d AND o.totpaid = j.current_paid / 100
				 AND o.total = %s AND o.refund = %s ORDER BY j.id DESC LIMIT 1",
				$id, $op['payment_id'], $amount, Finance::cents( $before['totpaid'] ) - $amount, $before['total'],
				number_format( ( Finance::cents( $before['refund'] ?? 0 ) + $amount ) / 100, 2, '.', '' )
			) );
			if ( ! $history || ( json_decode( $history->data, true )['kf_refund'] ?? null ) !== $key ||
				1 !== $wpdb->update( $table, array(
				'history_id' => $history->history_id, 'active_booking' => null, 'completed_at' => gmdate( 'Y-m-d H:i:s' ),
			), array( 'request_key' => $key ) ) || false === $wpdb->query( 'COMMIT' ) ) {
				throw new \RuntimeException( 'Erstattungsbuchung nicht bestätigt.' );
			}
		} catch ( \Throwable $error ) {
			$wpdb->query( 'ROLLBACK' );
			throw $error;
		}
	}
}
