<?php
namespace Krone\Finance;

defined( 'ABSPATH' ) || exit;

final class StripeReadOnly {
	public static function sandbox( string $payment_id ): ?\Stripe\StripeClient {
		try {
			$method = \VikBooking::getPayment( $payment_id );
			if ( ! in_array( $method['file'] ?? '', array( 'stripe', 'stripe.php' ), true ) ) {
				return null;
			}
			$key = json_decode( $method['params'], true )['secretkey'] ?? '';
			if ( is_string( $key ) && preg_match( '/^(sk|rk)_test_[a-zA-Z0-9]+$/D', $key ) ) {
				return new \Stripe\StripeClient( $key );
			}
		} catch ( \Throwable $error ) {
			// Never expose credentials or SDK messages in the booking view.
		}
		return null;
	}

	public static function read( \Stripe\StripeClient $client, string $reference, string $currency ): ?array {
		if ( ! preg_match( '/^pi_[a-zA-Z0-9]+$/D', $reference ) ) {
			return null;
		}
		try {
			$list = $client->charges->all( array( 'payment_intent' => $reference ) );
			return self::amounts( $list, $reference, $currency );
		} catch ( \Throwable $error ) {
			return null;
		}
	}

	public static function refunds( \Stripe\StripeClient $client, string $reference ): iterable {
		return $client->refunds->all( array( 'payment_intent' => $reference ) )->autoPagingIterator();
	}

	public static function amounts( object $list, string $reference, string $currency ): ?array {
		if ( false !== ( $list->has_more ?? null ) || ! is_array( $list->data ?? null ) ) {
			return null;
		}
		$result = null;
		foreach ( $list->data as $charge ) {
			if ( false !== ( $charge->livemode ?? null ) || ( $charge->payment_intent ?? null ) !== $reference ||
				strtolower( $currency ) !== ( $charge->currency ?? null ) ) {
				return null;
			}
			if ( 'failed' === ( $charge->status ?? null ) ) {
				continue;
			}
			$amount = $charge->amount_captured ?? null;
			$refund = $charge->amount_refunded ?? null;
			if ( null !== $result || 'succeeded' !== ( $charge->status ?? null ) || true !== ( $charge->captured ?? null ) ||
				! is_int( $amount ) || $amount <= 0 || ! is_int( $refund ) || $refund < 0 || $refund > $amount ) {
				return null;
			}
			$result = compact( 'amount', 'refund' ) + array( 'charge' => $charge->id ?? null );
		}
		return $result;
	}
}
