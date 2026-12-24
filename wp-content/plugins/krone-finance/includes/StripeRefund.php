<?php
namespace Krone\Finance;

defined( 'ABSPATH' ) || exit;

final class ConfirmedRefundFailure extends \RuntimeException {}

final class StripeRefund {
	private static function sandbox( \Stripe\StripeClient $client ): void {
		if ( ! preg_match( '/^(sk|rk)_test_[a-zA-Z0-9]+$/D', (string) $client->getApiKey() ) ) {
			throw new \RuntimeException( 'Keine Sandbox-Verbindung.' );
		}
	}

	public static function external( \Stripe\StripeClient $client, array $row, array $overview, int $payment, array $stripe ): array {
		self::sandbox( $client );
		$source = $overview['payments'][ $payment ] ?? null;
		if ( $overview['review'] || ! $source || 'stripe.php' !== $source['provider'] ||
			$stripe['refund'] <= $source['refund'] || $stripe['refund'] - $source['refund'] > $overview['need'] ) {
			return array();
		}
		$posted = RefundOperations::posted( (int) $row['id'], $payment );
		$receipts = StripeReadOnly::refunds( $client, $source['reference'] );
		return Refunds::external( $source, $row['currency'], $stripe, $receipts, $posted );
	}

	/** Read all Stripe payments before posting any missing receipts. Never create a refund here. */
	public static function import_automatic( \Stripe\StripeClient $client, int $booking ): int {
		self::sandbox( $client );
		$row = VikBooking::bookings( $booking )[0] ?? null;
		$fee = $row ? CancellationPolicy::automatic_fee( $row ) : null;
		if ( null === $fee || $fee !== $row['finance']['due'] || RefundOperations::pending( $booking ) ) {
			throw new \RuntimeException( 'Automatische Übernahme nicht eindeutig freigegeben.' );
		}
		$overview = Refunds::overview( $row, Journal::read( $booking ) );
		if ( $overview['review'] ) {
			throw new \RuntimeException( 'Zahlungszuordnung prüfen.' );
		}
		$missing = array();
		$remaining = $overview['need'];
		foreach ( $overview['payments'] as $id => $payment ) {
			$stripe = 'stripe.php' === $payment['provider']
				? StripeReadOnly::read( $client, $payment['reference'], $row['currency'] ) : null;
			if ( ! $stripe ) {
				throw new \RuntimeException( 'Stripe-Abgleich unvollständig.' );
			}
			if ( ! Refunds::compare( $payment, $stripe )['differs'] ) {
				continue;
			}
			$receipts = self::external( $client, $row, $overview, $id, $stripe );
			if ( ! $receipts ) {
				throw new \RuntimeException( 'Externe Erstattung nicht eindeutig nachgewiesen.' );
			}
			foreach ( $receipts as $refund => $amount ) {
				if ( isset( $missing[ $refund ] ) || $amount > $remaining ) {
					throw new \RuntimeException( 'Erstattungszuordnung oder Gesamtbetrag prüfen.' );
				}
				$missing[ $refund ] = array( $id, $amount );
				$remaining -= $amount;
			}
		}
		if ( $missing ) {
			RefundOperations::import_verified_batch( $booking, $overview, $missing );
		}
		return count( $missing );
	}

	public static function import( \Stripe\StripeClient $client, int $booking, string $key, int $payment, int $amount, string $snapshot, string $refund ): void {
		self::sandbox( $client );
		$row = VikBooking::bookings( $booking )[0] ?? null;
		if ( ! $row || RefundOperations::pending( $booking ) ) {
			throw new \RuntimeException( 'Buchung oder offenen Vorgang prüfen.' );
		}
		$overview = Refunds::overview( $row, Journal::read( $booking ) );
		$source = $overview['payments'][ $payment ] ?? null;
		if ( ! $source || $snapshot !== RefundOperations::snapshot( $row, $source ) ) {
			throw new \RuntimeException( 'Vorschau nicht mehr aktuell.' );
		}
		$stripe = StripeReadOnly::read( $client, $source['reference'], $row['currency'] );
		if ( ! $stripe || $amount !== ( self::external( $client, $row, $overview, $payment, $stripe )[ $refund ] ?? null ) ) {
			throw new \RuntimeException( 'Externe Erstattung nicht bestätigt.' );
		}
		RefundOperations::import( $key, $booking, $payment, $amount, $snapshot, $refund );
	}

	public static function execute( \Stripe\StripeClient $client, int $booking, string $key, int $payment, int $amount, string $snapshot ): void {
		self::sandbox( $client );
		$row = VikBooking::bookings( $booking )[0] ?? null;
		if ( ! $row || RefundOperations::pending( $booking ) || \Stripe\Stripe::getMaxNetworkRetries() > 0 ) {
			throw new \RuntimeException( 'Erstattung nicht ausführbar.' );
		}
		$overview = Refunds::overview( $row, Journal::read( $booking ) );
		$source = $overview['payments'][ $payment ] ?? null;
		if ( ! $source || $snapshot !== RefundOperations::snapshot( $row, $source ) ) {
			throw new \RuntimeException( 'Vorschau nicht mehr aktuell.' );
		}
		$results = array();
		foreach ( $overview['payments'] as $id => $entry ) {
			if ( 'stripe.php' === $entry['provider'] ) {
				$data = StripeReadOnly::read( $client, $entry['reference'], $row['currency'] );
				$results[ $id ] = $data ? Refunds::compare( $entry, $data ) : null;
			}
		}
		$preview = Refunds::preview( $overview, $results, (string) $payment, number_format( $amount / 100, 2, '.', '' ) );
		if ( $amount !== ( $preview['amount'] ?? null ) ) {
			throw new \RuntimeException( 'Stripe-Abgleich oder Betrag prüfen.' );
		}
		RefundOperations::reserve( $key, $booking, $payment, $amount, $snapshot );
		self::create( $client, $booking, $key, $source['reference'], $amount );
	}

	private static function booking_client( int $booking ): ?\Stripe\StripeClient {
		global $wpdb;
		// getPayment needs the original ID, before the display label is extracted.
		$method = $wpdb->get_var( $wpdb->prepare( "SELECT idpayment FROM {$wpdb->prefix}vikbooking_orders WHERE id = %d", $booking ) );
		return StripeReadOnly::sandbox( (string) $method );
	}

	public static function guest_context( int $booking ): ?array {
		$row = VikBooking::bookings( $booking )[0] ?? null;
		if ( ! $row || 0 !== CancellationPolicy::automatic_fee( $row ) || 0 !== $row['finance']['due'] ||
			RefundOperations::pending( $booking ) ) {
			return null;
		}
		$overview = Refunds::overview( $row, Journal::read( $booking ) );
		if ( $overview['review'] || ! $overview['need'] ) {
			return null;
		}
		foreach ( $overview['payments'] as $payment ) {
			if ( 'stripe.php' !== $payment['provider'] ) {
				return null;
			}
		}
		return array( 'overview' => $overview, 'currency' => $row['currency'] );
	}

	/** A successful native refund already changed the booking. Enrich its single RF, never post another. */
	public static function native_receipt( array $entry, array $context ): array {
		$booking = $entry['booking_id'];
		$info = json_decode( $entry['details'], true );
		if ( $entry['amount_minor'] !== $context['overview']['need'] || $entry['currency'] !== $context['currency'] ||
			array( Events::UNVERIFIED_REFUND ) !== $info['issues'] ) {
			return $entry;
		}
		try {
			$client = self::booking_client( $booking );
			if ( ! $client ) {
				return $entry;
			}
			[ $missing ] = RefundOperations::guest_receipts( $client, $booking, $context );
			if ( array_sum( array_column( $missing, 1 ) ) === $entry['amount_minor'] ) {
				$info['native_stripe'] = $missing;
				$info['issues'] = array();
				$entry['details'] = wp_json_encode( $info );
				$entry['status'] = 'recorded';
			}
		} catch ( \Throwable $error ) {
			// Keep the native journal entry marked for review.
		}
		return $entry;
	}

	public static function guest_remainder( int $booking, array $context ): void {
		try {
			if ( self::guest_context( $booking ) !== $context ) {
				return;
			}
			$client = self::booking_client( $booking );
			if ( ! $client ) {
				return;
			}
			[ $missing, $skipped ] = RefundOperations::guest_receipts( $client, $booking, $context );
			if ( $missing ) {
				RefundOperations::import_verified_batch( $booking, $context['overview'], $missing );
			}
			if ( $skipped && array_sum( array_column( $missing, 1 ) ) < $context['overview']['need'] ) {
				self::execute_automatic( $client, $booking );
			}
		} catch ( \Throwable $error ) {
			error_log( 'Krone Finance: Gaststorno für Buchung #' . $booking . ' prüfen.' );
		}
	}

	public static function backend_cancellation( int $booking ): void {
		try {
			$row = VikBooking::bookings( $booking )[0] ?? null;
			if ( ! $row || null === CancellationPolicy::automatic_fee( $row ) ) {
				return;
			}
			$client = self::booking_client( $booking );
			if ( $client ) {
				self::execute_automatic( $client, $booking );
			}
		} catch ( \Throwable $error ) {
			error_log( 'Krone Finance: Automatische Sandbox-Erstattung für Buchung #' . $booking . ' prüfen.' );
		}
	}

	/** Internal sandbox execution. Recover uncertain requests before planning another payment. */
	public static function execute_automatic( \Stripe\StripeClient $client, int $booking ): void {
		self::sandbox( $client );
		if ( \Stripe\Stripe::getMaxNetworkRetries() > 0 ) {
			throw new \RuntimeException( 'Erstattung nicht ausführbar.' );
		}
		$pending = RefundOperations::pending( $booking );
		if ( $pending && 0 === (int) $pending['approved_by'] ) {
			self::reconcile( $client, $booking, $pending['request_key'] );
		}
		self::import_automatic( $client, $booking );
		do {
			$row = VikBooking::bookings( $booking )[0] ?? null;
			if ( ! $row ) {
				throw new \RuntimeException( 'Buchung fehlt.' );
			}
			$entries = Journal::read( $booking );
			$overview = Refunds::overview( $row, $entries );
			$stripe = array();
			foreach ( $overview['payments'] as $source ) {
				if ( 'stripe.php' === $source['provider'] ) {
					$stripe[ $source['reference'] ] = StripeReadOnly::read( $client, $source['reference'], $row['currency'] );
				}
			}
			$plan = Refunds::automatic_plan( $row, $entries, $stripe, null !== RefundOperations::pending( $booking ) );
			if ( null === $plan ) {
				throw new \RuntimeException( 'Automatische Erstattung nicht eindeutig freigegeben.' );
			}
			$payment = array_key_first( $plan['allocations'] );
			if ( null === $payment ) {
				return;
			}
			$amount = $plan['allocations'][ $payment ];
			$key = RefundOperations::reserve_automatic( $booking, $payment, $amount, $overview );
			self::create( $client, $booking, $key, $overview['payments'][ $payment ]['reference'], $amount );
		} while ( $amount < $plan['need'] );
	}

	private static function create( \Stripe\StripeClient $client, int $booking, string $key, string $reference, int $amount ): void {
		$refund = $client->refunds->create( array(
			'payment_intent' => $reference,
			'amount'         => $amount,
			'metadata'       => array( 'kf_request' => $key ),
		), array( 'idempotency_key' => $key ) );
		self::finish( $client, $booking, $key, $refund );
	}

	/** Recovery never calls create, even if Stripe has no matching result. */
	public static function reconcile( \Stripe\StripeClient $client, int $booking, string $key ): void {
		self::sandbox( $client );
		$op = RefundOperations::pending( $booking );
		if ( ! $op || $op['request_key'] !== $key ) {
			throw new \RuntimeException( 'Kein passender offener Vorgang.' );
		}
		$refund = null;
		if ( $op['refund_id'] ) {
			$refund = $client->refunds->retrieve( $op['refund_id'] );
		} else {
			$list = $client->refunds->all( array( 'payment_intent' => $op['payment_intent'] ) );
			foreach ( $list->autoPagingIterator() as $candidate ) {
				if ( $key === ( $candidate->metadata->kf_request ?? null ) ) {
					if ( $refund ) {
						throw new \RuntimeException( 'Mehrdeutige Zuordnung.' );
					}
					$refund = $candidate;
				}
			}
		}
		if ( ! $refund ) {
			throw new \RuntimeException( 'Erstattungsstatus offen.' );
		}
		self::finish( $client, $booking, $key, $refund );
	}

	private static function finish( \Stripe\StripeClient $client, int $booking, string $key, object $refund ): void {
		$op = RefundOperations::pending( $booking );
		if ( ! $op || $op['request_key'] !== $key ||
			$key !== ( $refund->metadata->kf_request ?? null ) || $op['payment_intent'] !== ( $refund->payment_intent ?? null ) ||
			(int) $op['amount_minor'] !== ( $refund->amount ?? null ) || strtolower( $op['currency'] ) !== ( $refund->currency ?? null ) ||
			( $op['refund_id'] && $op['refund_id'] !== $refund->id ) || ! is_string( $refund->charge ?? null ) ) {
			throw new \RuntimeException( 'Erstattung nicht eindeutig bestätigt.' );
		}
		if ( 'failed' === ( $refund->status ?? null ) && ! ( $refund->livemode ?? false ) ) {
			throw new ConfirmedRefundFailure( 'Stripe meldet die Erstattung als fehlgeschlagen.' );
		}
		if ( 'succeeded' !== ( $refund->status ?? null ) ) {
			throw new \RuntimeException( 'Erstattung nicht eindeutig bestätigt.' );
		}
		// The refund itself need not carry livemode. Verify the associated charge.
		$charge = $client->charges->retrieve( $refund->charge );
		if ( false !== ( $charge->livemode ?? null ) || $charge->id !== $refund->charge ||
			$charge->payment_intent !== $op['payment_intent'] || $charge->currency !== $refund->currency ||
			$charge->amount_refunded < $refund->amount || ( $refund->livemode ?? false ) ) {
			throw new \RuntimeException( 'Sandbox-Zahlung nicht bestätigt.' );
		}
		if ( ! $op['refund_id'] ) {
			RefundOperations::confirm( $key, (object) array(
				'id' => $refund->id, 'status' => $refund->status, 'livemode' => $charge->livemode,
				'payment_intent' => $refund->payment_intent, 'metadata' => $refund->metadata,
				'currency' => $refund->currency, 'amount' => $refund->amount,
			) );
		}
		RefundOperations::post( $key );
	}
}
