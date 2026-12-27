<?php
namespace Krone\Finance;

defined( 'ABSPATH' ) || exit;

final class Finance {
	// Reject ambiguous precision instead of rounding a historical amount.
	public static function cents( $value ): ?int {
		if ( ! preg_match( '/^(-?)(\d{1,12})(?:\.(\d{1,2})0*)?$/D', (string) $value, $parts ) ) {
			return null;
		}
		return ( '-' === $parts[1] ? -1 : 1 ) * ( 100 * (int) $parts[2] + (int) str_pad( $parts[3] ?? '', 2, '0' ) );
	}

	public static function due_cents( array $row ): ?int {
		if ( ! CancellationPolicy::closed( $row ) ) {
			return self::cents( $row['total'] );
		}
		if ( isset( $row['canc_fee'] ) ) {
			return self::cents( $row['canc_fee'] );
		}
		return CancellationPolicy::inferred_fee( $row );
	}

	public static function analyse( array $row ): array {
		$issues   = array();
		$seen     = array();
		$paid     = 0;
		$refund   = 0;
		$original = null;
		$changed_value = null;
		$timeline = array();
		$recorded = self::cents( $row['totpaid'] ?? 0 );
		$returned = self::cents( $row['refund'] ?? 0 );
		$total    = self::cents( $row['total'] );
		$due      = self::due_cents( $row );
		if ( ! in_array( $row['status'], array( 'confirmed', 'cancelled' ), true ) || null === $due || $due < 0 || null === $total ) {
			$issues[] = 'Zahlbarer Betrag oder Stornoentgelt ungeklärt';
		}
		if ( ! empty( $row['idorderota'] ) || ! empty( $row['channel'] ) ) {
			$issues[] = 'Zahlungszuständigkeit des Kanals prüfen';
		}
		if ( 0 !== self::cents( $row['tot_damage_dep'] ?? 0 ) || 0 !== self::cents( $row['payable'] ?? 0 ) ) {
			$issues[] = 'Kaution oder abweichender Zahlungsbetrag';
		}
		foreach ( $row['history'] as $event ) {
			$type = $event['type'];
			$data = json_decode( (string) $event['data'], true );
			$amount = self::cents( $data['amount_paid'] ?? null );
			$value = self::cents( $event['total'] );
			if ( in_array( $type, array( 'MW', 'MB', 'MC', 'UE' ), true ) ) {
				$changed_value = $value;
			}
			if ( in_array( $type, array( 'NC', 'NP', 'NB', 'NO' ), true ) && null === $original ) {
				$original = $value;
			}
			if ( in_array( $type, array( 'P0', 'PN', 'RF', 'RU', 'PU', 'MW', 'MB', 'MC', 'UE', 'CW', 'CC', 'CB', 'BI', 'NC', 'NP', 'NB', 'NO' ), true ) ) {
				$timeline[] = array( $event['dt'], $type, $amount, $value );
			}
			if ( in_array( $type, array( 'PU', 'RU' ), true ) ) {
				$issues[] = 'Manuelle Betragsänderung prüfen';
			}
			if ( ! in_array( $type, array( 'P0', 'PN', 'RF' ), true ) ) {
				continue;
			}
			// A reported attempt is not evidence of a completed transfer.
			if ( isset( $data['status'] ) && 'succeeded' !== $data['status'] ) {
				$issues[] = 'Transaktionsstatus prüfen';
				continue;
			}
			$reference = $data['payment_intent'] ?? '';
			if ( ! empty( $data['future_usage'] ) || ! empty( $data['damage_deposit'] ) || ( is_string( $reference ) && str_starts_with( $reference, 'seti_' ) ) ) {
				$issues[] = 'Autorisierung oder Kaution getrennt prüfen';
				continue;
			}
			if ( null === $amount || $amount <= 0 ) {
				$issues[] = 'Transaktionsbetrag unklar';
				continue;
			}
			if ( 'RF' === $type ) {
				$refund += $amount;
				continue;
			}
			if ( ! is_string( $reference ) || '' === $reference ) {
				$issues[] = 'Zahlungsreferenz fehlt';
				continue;
			}
			if ( isset( $seen[ $reference ] ) ) {
				if ( $seen[ $reference ] !== $amount ) {
					$issues[] = 'Widersprüchliche Zahlungsreferenz';
				}
				continue;
			}
			$seen[ $reference ] = $amount;
			$paid += $amount;
		}
		$net = $paid - $refund;
		if ( null === $original ) {
			$issues[] = 'Erstanlage nicht nachweisbar';
		}
		if ( $net !== $recorded || $refund !== $returned || $net < 0 ) {
			$issues[] = 'Historie und gespeicherte Beträge abgleichen';
		}
		if ( $refund && 'confirmed' === $row['status'] && ! CancellationPolicy::is_no_show( $row ) ) {
			// A gateway refund may reduce both native totals. Require a matching independent value.
			if ( null === $changed_value || $changed_value !== $total ) {
				$issues[] = 'Buchungswert nach Erstattung prüfen';
			}
		}
		if ( ! $row['currency'] ) {
			$issues[] = 'Währung fehlt';
		}
		$issues = array_unique( $issues );
		$balance = $issues ? null : $net - $due;
		if ( ! $row['history'] ) {
			$paid = $refund = $net = null;
		}
		$status = 'Prüfung erforderlich';
		if ( null !== $balance ) {
			$status = $balance > 0 ? 'Überzahlung' : ( $balance < 0 ? 'Offene Forderung' : 'Ausgeglichen' );
		}
		// The booking status is reported separately from the financial status label.
		$booking_status = (string) ( $row['status'] ?? '' );
		$no_show = CancellationPolicy::is_no_show( $row );
		return compact( 'original', 'total', 'due', 'paid', 'refund', 'recorded', 'returned', 'net', 'balance', 'status', 'booking_status', 'no_show', 'issues', 'timeline' );
	}
}
