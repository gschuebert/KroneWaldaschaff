<?php
namespace Krone\Finance;

defined( 'ABSPATH' ) || exit;

final class Refunds {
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
