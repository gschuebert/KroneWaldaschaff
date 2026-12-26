<?php
namespace Krone\Finance;

defined( 'ABSPATH' ) || exit;

final class Refunds {
	/** Match completed operations by Stripe ID, never by amount alone. */
	public static function external( array $source, string $currency, array $stripe, iterable $receipts, array $posted ): array {
		return self::verified_receipts( $source, $currency, $stripe, $receipts, $posted ) ?? array();
	}

	/** An empty list means fully matched. Null means missing or uncertain evidence. */
	public static function verified_receipts( array $source, string $currency, array $stripe, iterable $receipts, array $posted ): ?array {
		if ( $source['amount'] !== $stripe['amount'] || $source['refund'] > $stripe['refund'] ||
			! is_string( $stripe['charge'] ?? null ) || '' === $stripe['charge'] ||
			array_sum( $posted ) !== $source['refund'] ) {
			return null;
		}
		$missing = array();
		foreach ( $receipts as $receipt ) {
			$id = $receipt->id ?? '';
			$amount = $receipt->amount ?? null;
			if ( ! preg_match( '/^(?:re|pyr)_[A-Za-z0-9]{1,188}$/D', $id ) || ( $receipt->livemode ?? false ) ||
				( $receipt->payment_intent ?? null ) !== $source['reference'] || ( $receipt->charge ?? null ) !== $stripe['charge'] ||
				( $receipt->currency ?? null ) !== strtolower( $currency ) || ! is_int( $amount ) || $amount <= 0 ) {
				return null;
			}
			if ( in_array( $receipt->status ?? null, array( 'failed', 'canceled' ), true ) ) {
				continue;
			}
			if ( 'succeeded' !== ( $receipt->status ?? null ) || isset( $missing[ $id ] ) ) {
				return null;
			}
			if ( isset( $posted[ $id ] ) ) {
				if ( $posted[ $id ] !== $amount ) {
					return null;
				}
				unset( $posted[ $id ] );
			} elseif ( isset( $receipt->metadata->kf_request ) ) {
				// Krone requests must use their existing recovery path.
				return null;
			} else {
				$missing[ $id ] = $amount;
			}
		}
		return ! $posted && array_sum( $missing ) === $stripe['refund'] - $source['refund'] ? $missing : null;
	}

	/**
	 * Calculation only. Supply StripeReadOnly::read results by payment intent.
	 * Null means no reliable automatic plan. An empty allocation means no refund is due.
	 */
	public static function automatic_plan( array $row, ?array $entries, array $stripe, bool $pending ): ?array {
		if ( $pending ) {
			return null;
		}
		$fee = CancellationPolicy::automatic_fee( $row );
		if ( null === $fee || $row['finance']['due'] !== $fee ) {
			return null;
		}
		$overview = self::overview( $row, $entries );
		if ( $overview['review'] ) {
			return null;
		}
		$need = $overview['need'];
		$remaining = $need;
		$allocations = array();
		// Match VikBooking's oldest-first order. Check every payment even after covering the need.
		foreach ( $overview['payments'] as $id => $payment ) {
			$remote = $stripe[ $payment['reference'] ] ?? null;
			if ( 'stripe.php' !== $payment['provider'] || null === $remote ) {
				return null;
			}
			$comparison = self::compare( $payment, $remote );
			if ( $comparison['differs'] ) {
				return null;
			}
			$amount = min( $remaining, $comparison['remaining'] );
			if ( $amount > 0 ) {
				$allocations[ $id ] = $amount;
				$remaining -= $amount;
			}
		}
		return 0 === $remaining ? compact( 'fee', 'need', 'allocations' ) : null;
	}

	/** Preview one payment only, using the current reconciliation in minor units. */
	public static function preview( array $overview, array $results, ?string $selection, ?string $input ): array {
		if ( $overview['review'] || null === $overview['need'] ) {
			return array( 'error' => 'Bitte zuerst die Buchung und die Zahlungszuordnung klären.' );
		}
		$limits = array();
		foreach ( $results as $id => $result ) {
			if ( null === $result || $result['differs'] ) {
				return array( 'error' => 'Bitte zuerst den Stripe-Abgleich klären.' );
			}
			if ( $result['remaining'] > 0 ) {
				$limits[ $id ] = min( $overview['need'], $result['remaining'] );
			}
		}
		if ( ! $overview['need'] ) {
			return array( 'error' => 'Es besteht kein Erstattungsbedarf.' );
		}
		if ( ! $limits ) {
			return array( 'error' => 'Keine Stripe-Zahlung mit verbleibendem Betrag.' );
		}
		if ( null === $selection && null === $input && 1 === count( $results ) ) {
			$selection = (string) array_key_first( $limits );
		}
		if ( ! isset( $limits[ $selection ] ) ) {
			return array( 'limits' => $limits );
		}
		$limit = $limits[ $selection ];
		$amount = null === $input ? $limit : Finance::cents( str_replace( ',', '.', trim( $input ) ) );
		$preview = compact( 'limits', 'selection', 'limit' );
		if ( null === $amount || $amount <= 0 || $amount > $limit ) {
			return $preview + array( 'error' => 'Bitte einen positiven Betrag bis zum Vorschlag eingeben.' );
		}
		return $preview + array(
			'amount'    => $amount,
			'remaining' => $results[ $selection ]['remaining'] - $amount,
			'need'      => $overview['need'] - $amount,
		);
	}

	public static function compare( array $payment, array $stripe ): array {
		return array(
			'remaining' => $stripe['amount'] - $stripe['refund'],
			'differs'   => $payment['amount'] !== $stripe['amount'] || $payment['refund'] !== $stripe['refund'],
		);
	}

	/** Reconcile the booking's journal with Finance::analyse(). No provider availability is inferred. */
	public static function overview( array $row, ?array $entries ): array {
		$finance = $row['finance'];
		$need = null === $finance['balance'] ? null : max( 0, $finance['balance'] );
		$payments = array();
		$references = array();
		$unassigned = 0;
		$review = null === $entries || null === $need;

		// Journal::read returns newest first. A refund may refer only to an earlier payment.
		foreach ( array_reverse( $entries ?? array() ) as $entry ) {
			$type = $entry['event_type'];
			if ( ! in_array( $type, array( 'P0', 'PN', 'RF' ), true ) ) {
				continue;
			}
			$amount = (int) $entry['amount_minor'];
			if ( (int) $entry['booking_id'] !== (int) $row['id'] || $entry['currency'] !== $row['currency'] || $amount <= 0 ) {
				$review = true;
				continue;
			}
			$reference = $entry['transaction_reference'];
			$id = $references[ $reference ] ?? null;
			if ( 'RF' === $type ) {
				$native = json_decode( $entry['details'] ?? '', true )['native_stripe'] ?? null;
				if ( is_array( $native ) && 'recorded' === $entry['status'] ) {
					$sum = 0;
					foreach ( $native as [ $payment, $part ] ) {
						if ( ! isset( $payments[ $payment ] ) || ! is_int( $part ) || $part <= 0 ||
							$part > $payments[ $payment ]['amount'] - $payments[ $payment ]['refund'] ) {
							$review = true;
							break;
						}
						$payments[ $payment ]['refund'] += $part;
						$sum += $part;
					}
					$review = $review || $sum !== $amount;
					continue;
				}
				$parent = (int) $entry['parent_event_id'];
				if ( ! $reference && $parent ) {
					$id = $parent;
				}
				if ( ! isset( $payments[ $id ] ) || ( $parent && $parent !== $id ) ||
					( $entry['provider'] && $entry['provider'] !== $payments[ $id ]['provider'] ) ||
					$amount > $payments[ $id ]['amount'] - $payments[ $id ]['refund'] ) {
					$unassigned += $amount;
					$review = true;
					continue;
				}
				$payments[ $id ]['refund'] += $amount;
				if ( 'review' === $entry['status'] ) {
					$review = true;
				}
				continue;
			}
			if ( ! $reference || 'recorded' !== $entry['status'] ) {
				$review = true;
				continue;
			}
			if ( null !== $id ) {
				if ( $amount !== $payments[ $id ]['amount'] || $entry['provider'] !== $payments[ $id ]['provider'] ) {
					$review = true;
				}
				continue;
			}
			if ( ! empty( $entry['repeated_id'] ) ) {
				// The first observation belongs to another booking or is missing here.
				$review = true;
				continue;
			}
			$id = (int) $entry['id'];
			$references[ $reference ] = $id;
			$payments[ $id ] = array(
				'type' => $type, 'date' => $entry['occurred_at'], 'provider' => $entry['provider'],
				'reference' => $reference,
				'amount' => $amount, 'refund' => 0,
			);
		}
		if ( array_sum( array_column( $payments, 'amount' ) ) !== $finance['paid'] ||
			array_sum( array_column( $payments, 'refund' ) ) + $unassigned !== $finance['refund'] ) {
			$review = true;
		}
		return compact( 'need', 'payments', 'unassigned', 'review' );
	}
}
