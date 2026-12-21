<?php
namespace Krone\Finance;

defined( 'ABSPATH' ) || exit;

final class StripeRefund {
	private static function sandbox( \Stripe\StripeClient $client ): void {
		if ( ! preg_match( '/^(sk|rk)_test_[a-zA-Z0-9]+$/D', (string) $client->getApiKey() ) ) {
			throw new \RuntimeException( 'Keine Sandbox-Verbindung.' );
		}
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
		$refund = $client->refunds->create( array(
			'payment_intent' => $source['reference'],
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
		if ( ! $op || $op['request_key'] !== $key || 'succeeded' !== ( $refund->status ?? null ) ||
			$key !== ( $refund->metadata->kf_request ?? null ) || $op['payment_intent'] !== ( $refund->payment_intent ?? null ) ||
			(int) $op['amount_minor'] !== ( $refund->amount ?? null ) || strtolower( $op['currency'] ) !== ( $refund->currency ?? null ) ||
			( $op['refund_id'] && $op['refund_id'] !== $refund->id ) || ! is_string( $refund->charge ?? null ) ) {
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
