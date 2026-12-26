<?php
namespace Krone\Finance;

defined( 'ABSPATH' ) || exit;

/** Internal sandbox bookkeeping. No HTTP handler or provider calls. */
final class RefundOperations {
	public static function notification_data( int $booking, string $key ): ?array {
		global $wpdb;
		$table = Database::refund_operations();
		return $wpdb->get_row( $wpdb->prepare(
			"SELECT amount_minor, currency, completed_at FROM $table WHERE booking_id = %d AND request_key = %s",
			$booking, $key
		), ARRAY_A );
	}

	public static function pending( int $booking ): ?array {
		global $wpdb;
		$table = Database::refund_operations();
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE active_booking = %d", $booking ), ARRAY_A );
		if ( $wpdb->last_error ) {
			throw new \RuntimeException( 'Erstattungsvorgänge nicht verfügbar.' );
		}
		return $row;
	}

	public static function posted( int $booking, int $payment ): array {
		global $wpdb;
		$table = Database::refund_operations();
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT refund_id, amount_minor FROM $table WHERE booking_id = %d AND payment_id = %d
			 AND refund_id IS NOT NULL AND history_id IS NOT NULL AND completed_at IS NOT NULL",
			$booking, $payment
		), ARRAY_A );
		if ( $wpdb->last_error ) {
			throw new \RuntimeException( 'Erstattungsnachweise nicht verfügbar.' );
		}
		return array_map( 'intval', array_column( $rows, 'amount_minor', 'refund_id' ) );
	}

	/** Match native receipts against the journal state before VikBooking attempted its refund. */
	public static function guest_receipts( \Stripe\StripeClient $client, int $booking, array $context ): array {
		$missing = array();
		$skipped = true;
		foreach ( $context['overview']['payments'] as $id => $payment ) {
			$reference = $payment['reference'];
			$stripe = StripeReadOnly::read( $client, $reference, $context['currency'] );
			$receipts = $stripe ? Refunds::verified_receipts(
				$payment, $context['currency'], $stripe, StripeReadOnly::refunds( $client, $reference ), self::posted( $booking, $id )
			) : null;
			if ( null === $receipts ) {
				throw new \RuntimeException( 'Stripe-Erstattungen nicht eindeutig bestätigt.' );
			}
			// VikStripe skips intents with prior refunds. Never retry an uncertain native request.
			if ( $stripe['refund'] < $payment['amount'] && ( ! $payment['refund'] || $receipts ) ) {
				$skipped = false;
			}
			foreach ( $receipts as $refund => $amount ) {
				if ( isset( $missing[ $refund ] ) ) {
					throw new \RuntimeException( 'Mehrdeutige Stripe-Erstattung.' );
				}
				$missing[ $refund ] = array( $id, $amount );
			}
		}
		return array( $missing, $skipped );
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
		self::start( $key, $booking, $payment, $amount, $expected, null );
	}

	public static function reserve_automatic( int $booking, int $payment, int $amount, array $overview ): string {
		$key = wp_generate_uuid4();
		self::store( $booking, 0, array( array( $key, $payment, $amount, null, null ) ), $overview );
		return $key;
	}

	/** Only called after server-side verification. Never leave a pending provider request. */
	public static function import( string $key, int $booking, int $payment, int $amount, string $expected, string $refund ): void {
		self::start( $key, $booking, $payment, $amount, $expected, $refund );
	}

	private static function start( string $key, int $booking, int $payment, int $amount, ?string $expected, ?string $refund ): void {
		$user = get_current_user_id();
		if ( ! $user || $booking < 1 || ! wp_is_uuid( $key, 4 ) || strtolower( $key ) !== $key ) {
			throw new \RuntimeException( 'Ungültige Erstattungsfreigabe.' );
		}
		self::store( $booking, $user, array( array( $key, $payment, $amount, $expected, $refund ) ) );
	}

	/** Internal only. Receipts verified by StripeRefund::import_automatic, keyed by Stripe refund ID. */
	public static function import_verified_batch( int $booking, array $overview, array $receipts ): void {
		$items = array();
		foreach ( $receipts as $refund => [ $payment, $amount ] ) {
			if ( ! is_string( $refund ) || ! preg_match( '/^(?:re|pyr)_[A-Za-z0-9]{1,188}$/D', $refund ) ) {
				throw new \RuntimeException( 'Ungültige Erstattungsreferenz.' );
			}
			$items[] = array( wp_generate_uuid4(), $payment, $amount, null, $refund );
		}
		self::store( $booking, 0, $items, $overview );
	}

	private static function store( int $booking, int $user, array $items, ?array $overview = null ): void {
		global $wpdb;
		self::begin();
		$previous = $wpdb->suppress_errors();
		try {
			self::lock_booking( $booking );
			if ( 0 === $user ) {
				$row = VikBooking::bookings( $booking )[0] ?? null;
				$fee = $row ? CancellationPolicy::automatic_fee( $row ) : null;
				if ( null === $fee || $fee !== $row['finance']['due'] || self::pending( $booking ) ||
					$overview !== Refunds::overview( $row, Journal::read( $booking ) ) ) {
					throw new \RuntimeException( 'Buchung seit dem Stripe-Abgleich geändert.' );
				}
			}
			foreach ( $items as [ $key, $payment, $amount, $expected, $refund ] ) {
				$data = self::state( $booking, $payment, $amount );
				if ( null !== $expected && $expected !== $data['snapshot'] ) {
					throw new \RuntimeException( 'Die Vorschau ist nicht mehr aktuell.' );
				}
				if ( null !== $refund ) {
					$data['refund_id'] = $refund;
					$data['confirmed_at'] = gmdate( 'Y-m-d H:i:s' );
				}
				if ( 1 !== $wpdb->insert( Database::refund_operations(), $data + array(
					'request_key'    => $key,
					'booking_id'     => $booking,
					'active_booking' => $booking,
					'payment_id'     => $payment,
					'amount_minor'   => $amount,
					'approved_by'    => $user,
					'approved_at'    => gmdate( 'Y-m-d H:i:s' ),
				) ) ) {
					throw new \RuntimeException( 'Erstattung bereits vorgemerkt oder Speicherung fehlgeschlagen.' );
				}
				if ( null !== $refund ) {
					self::post_locked( $key, true );
				}
			}
			if ( false === $wpdb->query( 'COMMIT' ) ) {
				throw new \RuntimeException( 'Speicherung der Erstattung fehlgeschlagen.' );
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
			! preg_match( '/^(?:re|pyr)_[A-Za-z0-9]{1,188}$/D', $refund->id ?? '' ) ) {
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
		self::begin();
		try {
			self::post_locked( $key, false );
			if ( false === $wpdb->query( 'COMMIT' ) ) {
				throw new \RuntimeException( 'Erstattungsbuchung nicht bestätigt.' );
			}
		} catch ( \Throwable $error ) {
			$wpdb->query( 'ROLLBACK' );
			throw $error;
		}
	}

	private static function post_locked( string $key, bool $external ): void {
		global $wpdb;
		$table = Database::refund_operations();
		$orders = $wpdb->prefix . 'vikbooking_orders';
		$journal = Database::table();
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
		VikBooking::record_refund( $before, $op, $external );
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
		), array( 'request_key' => $key ) ) ) {
			throw new \RuntimeException( 'Erstattungsbuchung nicht bestätigt.' );
		}
	}
}
