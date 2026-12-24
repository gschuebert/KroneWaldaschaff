<?php
namespace Krone\Finance;

defined( 'ABSPATH' ) || exit;

final class FinancialStatus {
	/** Keep the full archive visible. Only the calculation uses this subset. */
	public static function effective( array $docs, array $checks, ?int $selected ): array {
		if ( ! $selected ) {
			return $docs;
		}
		$result = array();
		$found = false;
		foreach ( $docs as $doc ) {
			if ( 'invoice' === $doc['document_type'] ) {
				if ( 'Original geprüft' !== ( $checks[ $doc['id'] ] ?? null ) ) {
					return $docs;
				}
				if ( (int) $doc['id'] !== $selected ) {
					continue;
				}
				$found = true;
			} elseif ( (int) $doc['original_document_id'] !== $selected ) {
				return $docs;
			}
			$result[] = $doc;
		}
		return $found ? $result : $docs;
	}

	/** Use the verified chain only when it accounts for every archived document. */
	public static function invoice( ?array $docs, array $checks, string $currency ): ?int {
		$roots = array_filter( $docs ?? array(), static fn( $doc ) => 'invoice' === $doc['document_type'] );
		if ( 1 !== count( $roots ) ) {
			return null;
		}
		$root = reset( $roots );
		if ( $currency !== $root['currency'] || 'Original geprüft' !== ( $checks[ $root['id'] ] ?? null ) ) {
			return null;
		}
		try {
			$chain = Documents::chain( $root );
			if ( count( $chain ) !== count( $docs ) ) {
				return null;
			}
			foreach ( $chain as $doc ) {
				if ( 'invoice' !== $doc['document_type'] && 'Positionen archiviert' !== ( $checks[ $doc['id'] ] ?? null ) ) {
					return null;
				}
			}
			return array_sum( array_column( Corrections::remaining( $chain ), 'gross' ) );
		} catch ( \DomainException | \RuntimeException $error ) {
			return null;
		}
	}

	/** Zero means no fee document. An unverified or ambiguous fee stays unresolved. */
	public static function fee( array $docs, array $checks, array $effective ): ?int {
		$fees = array_values( array_filter( $docs, static fn( $doc ) => 'fee' === $doc['document_type'] ) );
		if ( ! $fees ) {
			return 0;
		}
		$fee = $fees[0];
		$cancel = $effective[0] ?? null;
		$details = json_decode( (string) ( $fee['details'] ?? '' ), true )['fee'] ?? null;
		if ( 1 !== count( $fees ) || 'cancellation' !== ( $cancel['document_type'] ?? null ) ||
			'Gebührenbeleg archiviert' !== ( $checks[ $fee['id'] ] ?? null ) || 'archived' !== $fee['status'] ||
			(int) $fee['previous_document_id'] !== (int) $cancel['id'] ||
			(int) $fee['original_document_id'] !== (int) $cancel['original_document_id'] ||
			(int) $fee['booking_id'] !== (int) $cancel['booking_id'] || $fee['currency'] !== $cancel['currency'] ||
			'damages' !== ( $details['tax'] ?? null ) || (int) $fee['booking_id'] !== ( $details['booking'] ?? null ) ||
			(int) $fee['gross_minor'] <= 0 || (int) $fee['gross_minor'] !== ( $details['total'] ?? null ) ) {
			return null;
		}
		return $details['total'];
	}

	public static function summary( array $finance, ?array $docs, ?int $invoice, bool $review, bool $pending, ?int $fee = 0 ): array {
		$roots = array_values( array_filter( $docs ?? array(), static fn( $doc ) => 'invoice' === $doc['document_type'] ) );
		$hints = array();
		$actions = array();
		$original = null;
		if ( null === $docs ) {
			$hints[] = 'Dokumentenarchiv nicht verfügbar.';
		} elseif ( ! $docs ) {
			$hints[] = 'Keine Rechnung im Archiv zugeordnet. Zuerst vorhandene Belege prüfen. Bei Bedarf oben in VikBooking „Rechnung erstellen“ verwenden.';
		} elseif ( count( $roots ) > 1 ) {
			$actions[ count( $hints ) ] = 'compare';
			$hints[] = 'Mehrere Originalrechnungen. Zuordnung manuell prüfen.';
		} elseif ( null === $invoice || ! $roots ) {
			$hints[] = 'Dokumentenkette und Währung prüfen.';
		} else {
			$original = (int) $roots[0]['gross_minor'];
		}
		if ( null === $original ) {
			$invoice = null;
		}
		$changes = null === $invoice ? null : $invoice - $original;
		$cancellation = 'cancellation' === ( $docs[0]['document_type'] ?? null ) ? (int) ( $docs[0]['id'] ?? 0 ) : 0;
		$difference = null === $invoice || null === $finance['due'] || null === $fee ? null : $finance['due'] - $invoice - $fee;
		if ( null === $fee ) {
			$hints[] = 'Gebührenbeleg und Archivzuordnung prüfen.';
		} elseif ( 0 !== $difference && null !== $difference && $fee > 0 ) {
			$hints[] = 'Gebührenbeleg und zahlbaren Betrag prüfen.';
		} elseif ( $cancellation && 0 === $invoice && $difference > 0 ) {
			$actions[ count( $hints ) ] = 'fee';
			$hints[] = 'Gebührenbeleg erforderlich.';
		} elseif ( null !== $difference && 0 !== $difference ) {
			$latest = $docs[0];
			$actions[ count( $hints ) ] = 0 === $invoice
				? ( 'correction' === $latest['document_type'] ? 'followup' : 'chain' )
				: 'correction';
			$hints[] = $difference > 0 ? 'Rechnungserhöhung erforderlich.' : 'Rechnungskorrektur prüfen.';
		} elseif ( null === $finance['due'] ) {
			$hints[] = 'Zahlbaren Betrag klären.';
		}
		if ( $pending ) {
			$hints[] = 'Offene Erstattung prüfen.';
		} elseif ( $review || null === $finance['balance'] ) {
			$hints[] = 'Zahlungsstand und Zuordnung prüfen.';
		} elseif ( $finance['balance'] > 0 ) {
			$actions[ count( $hints ) ] = 'refund';
			$hints[] = 'Rückerstattung erforderlich.';
		} elseif ( $finance['balance'] < 0 ) {
			$actions[ count( $hints ) ] = 'payment';
			$hints[] = 'Nachzahlung erforderlich.';
		}
		$root = 1 === count( $roots ) ? $roots[0] : null;
		return compact( 'original', 'changes', 'invoice', 'fee', 'cancellation', 'difference', 'hints', 'actions', 'root' );
	}
}
