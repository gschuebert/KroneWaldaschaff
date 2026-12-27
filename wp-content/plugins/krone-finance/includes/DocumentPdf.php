<?php
namespace Krone\Finance;

defined( 'ABSPATH' ) || exit;

final class DocumentPdf {
	public static function period_text( array $period ): string {
		return implode( ' bis ', array_map( static fn( $day ) => implode( '.', array_reverse( explode( '-', $day ) ) ), $period ) );
	}

	/** Compare calendar boundaries, never infer individual service dates from amounts. */
	private static function periods( array $chain, array $booking, string $mode ): array {
		$original = array( $chain[0]['service_from'], $chain[0]['service_to'] );
		$last = end( $chain );
		// Old corrections repeated the original dates even after a change. Their actual stay is unknown.
		$prior = 'correction' === $last['document_type']
			? ( json_decode( $last['details'], true )['periods']['stay'] ?? null )
			: array( $last['service_from'], $last['service_to'] );
		$stay = 'changes' === $mode ? ( $booking['period'] ?? null ) : $prior;
		$periods = compact( 'original', 'prior', 'stay' );
		if ( ! $prior || ! $stay || $prior === $stay || $prior[0] >= $prior[1] || $stay[0] >= $stay[1] ) {
			return $periods;
		}
		if ( $prior[0] === $stay[0] ) {
			$periods[ $stay[1] > $prior[1] ? 'added' : 'removed' ] = array( min( $prior[1], $stay[1] ), max( $prior[1], $stay[1] ) );
		} elseif ( $prior[1] === $stay[1] ) {
			$periods[ $stay[0] < $prior[0] ? 'added' : 'removed' ] = array( min( $prior[0], $stay[0] ), max( $prior[0], $stay[0] ) );
		}
		return $periods;
	}

	/** Identical labels for preview, PDF and archived details. */
	public static function stay_labels( array $periods ): array {
		$labels = array();
		$stay = $periods['stay'];
		$prior = $periods['prior'];
		if ( $periods['original'] !== $stay || $prior !== $stay ) {
			$labels['Originalaufenthalt'] = self::period_text( $periods['original'] );
		}
		if ( $prior && $prior !== $periods['original'] && $prior !== $stay ) {
			$labels['Vorher'] = self::period_text( $prior );
		}
		if ( $stay ) {
			$labels[ $stay === $prior ? 'Aufenthalt' : 'Neuer Aufenthalt' ] = self::period_text( $stay );
		} elseif ( $prior ) {
			$labels['Neuer Aufenthalt'] = 'Nicht eindeutig belegt';
		}
		if ( ! $prior ) {
			$labels['Vorher'] = 'Nicht eindeutig belegt';
		}
		foreach ( array( 'added' => 'Zusätzlich', 'removed' => 'Entfallen' ) as $key => $label ) {
			if ( isset( $periods[ $key ] ) ) {
				$labels[ $label ] = self::period_text( $periods[ $key ] );
			}
		}
		return $labels;
	}

	/** Build the selectable drafts from one server-side calculation. */
	public static function preview_data( array $doc, array $booking, array $preview, string $mode, string $reason, string $recipient ): array {
		if ( ! $doc['issued_at'] || ! $doc['service_from'] || ! $doc['service_to'] ) {
			throw new \DomainException( 'Rechnungsdatum oder ursprünglicher Aufenthalt fehlt.' );
		}
		$calendar = static fn( $value ) => gmdate( 'd.m.Y', strtotime( substr( $value, 0, 10 ) . ' UTC' ) );
		$type = in_array( $mode, array( 'replace', 'cancel' ), true ) ? 'cancellation' : 'correction';
		$base = array(
			'date'           => wp_date( 'd.m.Y' ),
			'recipient'      => $recipient,
			'original'       => $doc['invoice_number'],
			'original_date'  => $calendar( $doc['issued_at'] ),
			'original_gross' => (int) $doc['gross_minor'],
			'reason'         => '' === $reason ? 'Kein Grund angegeben' : $reason,
		);
		$reference = ( 'correction' === $type ? 'Entwurf K' : 'Entwurf S' ) . ' · Archiv #' . $doc['id'];
		$chain = Documents::chain( $doc );
		if ( 'followup' === $mode || 'replace' === $mode ) {
			$last = end( $chain );
			$followup = 'followup' === $mode;
			if ( $followup && ( 'correction' !== $last['document_type'] || Corrections::remaining( $chain ) ) ) {
				throw new \DomainException( 'Der letzte Beleg muss die Rechnung vollständig ausgeglichen haben.' );
			}
			$replacement = $base + array(
				'type' => 'replacement', 'reference' => 'Entwurf E · Archiv #' . $doc['id'],
				'previous' => $followup ? $last['invoice_number'] : $reference, 'stay' => $booking['stay'], 'before' => 0,
			);
			if ( $followup ) {
				$replacement['followup'] = true;
				return array( 'replacement' => array( $replacement, $preview['replacement'] ) );
			}
		}
		$periods = self::periods( $chain, $booking, $mode );
		$data = $base + array(
			'type'      => $type,
			'reference' => $reference,
			'periods'   => $periods,
			'stay'      => self::period_text( $periods['stay'] ?? $periods['original'] ),
			'before'    => $preview['remaining'] - $preview['correction'] - array_sum( array_column( $preview['replacement'], 'gross' ) ),
		);
		if ( count( $chain ) > 1 ) {
			$data['previous'] = end( $chain )['invoice_number'];
		}
		$drafts = array( $type => array( $data, $preview['rows'] ) );
		if ( 'replace' === $mode ) {
			$drafts['replacement'] = array( $replacement, $preview['replacement'] );
		}
		return $drafts;
	}

	/** Render a draft in memory. All document and address data are supplied explicitly. */
	public static function draft( array $data, array $lines ): string {
		return self::render( $data, $lines, null )['pdf'];
	}

	/** Preview only. Paid is the remaining payment balance in EUR cents. */
	public static function fee_draft( array $data, array $details ): string {
		return self::fee_pdf( $data, $details, null )['pdf'];
	}

	private static function fee_pdf( array $data, array $details, ?array $reservation ): array {
		// The tax treatment is confirmed at issue time. The historical snapshot value is only the basis.
		$tax = $data['decision']['type'] ?? ( $details['tax'] ?? null );
		if ( 'damages' !== $tax ) {
			throw new \DomainException( 'Kein bestätigter Schadensersatz. Steuerliche Zuordnung prüfen.' );
		}
		// An invoice reference is only required when the fee follows a cancellation document.
		foreach ( array( 'date', 'recipient', 'stay' ) as $field ) {
			if ( ! is_string( $data[ $field ] ?? null ) || '' === trim( $data[ $field ] ) ) {
				throw new \DomainException( 'Belegangaben unvollständig.' );
			}
		}
		$channel = 'channel' === ( $details['source'] ?? '' );
		$lines = $details['lines'] ?? array();
		if ( empty( $details['booking'] ) || empty( $details['date'] ) || ! isset( $details['no_show'] ) ||
			! is_int( $data['paid'] ?? null ) || $data['paid'] < 0 || 'EUR' !== ( $data['currency'] ?? null ) ||
			! is_int( $details['total'] ?? null ) || $details['total'] <= 0 ) {
			throw new \DomainException( 'Gebühr oder Zahlungsbetrag ungeklärt.' );
		}
		if ( $channel ) {
			// A channel reported the amount: nothing was calculated, so no room position is shown.
			if ( ! is_string( $details['origin'] ?? null ) || '' === trim( $details['origin'] ) ) {
				throw new \DomainException( 'Herkunft der Kanalgebühr fehlt.' );
			}
			$lines = array( array( 'label' => 'Stornogebühr laut Kanal ' . $details['origin'], 'fee' => $details['total'] ) );
		} elseif ( ! $lines || ! is_numeric( $details['percent'] ?? null ) ||
			array_sum( array_column( $lines, 'fee' ) ) !== $details['total'] ) {
			throw new \DomainException( 'Gebühr oder Zahlungsbetrag ungeklärt.' );
		}
		if ( ! $channel ) {
			foreach ( $lines as $item ) {
				foreach ( array( 'room', 'night', 'breakfast', 'base', 'fee' ) as $key ) {
					if ( ! is_int( $item[ $key ] ?? null ) || $item[ $key ] < 0 ) {
						throw new \DomainException( 'Ungültige Gebührenposition.' );
					}
				}
				if ( $item['night'] - $item['breakfast'] !== $item['base'] ) {
					throw new \DomainException( 'Widersprüchliche Berechnungsgrundlage.' );
				}
			}
		}
		$data['type'] = 'fee';
		$data['reference'] = 'Buchung ' . $details['booking'];
		$data['reason'] = $details['no_show'] ? 'Nichtanreise (No-Show)' : 'Verspätete Stornierung';
		$data['reason'] .= ' am ' . implode( '.', array_reverse( explode( '-', $details['date'] ) ) );
		$data['reason'] .= $channel
			? ' · Stornogebühr laut Kanal ' . $details['origin'] . ' übernommen, nicht berechnet'
			: ' · ' . str_replace( '.', ',', (string) $details['percent'] ) . ' % der Berechnungsgrundlage je Zimmer';
		if ( $channel ) {
			$data['fee_layout'] = 'channel';
		}
		$data['fee'] = $details['total'];
		$title = $details['no_show'] ? 'No-Show-Gebühr' : 'Stornierungsgebühr';
		return self::output( $data, $lines, $reservation, $title );
	}

	/** The caller supplies the same approved operation and issue date on retries. No archive writes. */
	public static function issue( array $data, array $lines, string $operation, int $original, int $previous, \DateTimeImmutable $issued ): array {
		$data['date'] = $issued->setTimezone( wp_timezone() )->format( 'd.m.Y' );
		if ( 'fee' === ( $data['type'] ?? null ) ) {
			// 0/0 marks a fee root without an invoice chain, so there is no predecessor to resolve.
			if ( 0 !== $original && ( $previous === $original ||
				( $data['previous'] ?? null ) !== DocumentNumbers::predecessor( $original, $previous, 'fee' ) ) ) {
				throw new \DomainException( 'Stornorechnung nicht eindeutig zugeordnet.' );
			}
			return self::fee_pdf( $data, $lines, compact( 'operation', 'original', 'previous', 'issued' ) );
		}
		unset( $data['previous'], $data['reference'] );
		if ( $previous !== $original ) {
			$data['previous'] = DocumentNumbers::predecessor( $original, $previous, $data['type'] ?? '', ! empty( $data['followup'] ) );
		}
		return self::render( $data, $lines, compact( 'operation', 'original', 'previous', 'issued' ) );
	}

	private static function render( array $data, array $lines, ?array $reservation ): array {
		$draft = null === $reservation;
		$type = $data['type'] ?? '';
		if ( ! in_array( $type, array( 'correction', 'cancellation', 'replacement' ), true ) || ! $lines ) {
			throw new \DomainException( 'Dokumentart oder Leistungspositionen fehlen.' );
		}
		$fields = array( 'date', 'recipient', 'original', 'original_date', 'stay', 'reason' );
		if ( $draft ) {
			$fields[] = 'reference';
		}
		foreach ( $fields as $field ) {
			if ( ! is_string( $data[ $field ] ?? null ) || '' === trim( $data[ $field ] ) ) {
				throw new \DomainException( 'Belegangaben unvollständig.' );
			}
		}
		if ( ! is_int( $data['before'] ?? null ) || ! is_int( $data['original_gross'] ?? null ) ) {
			throw new \DomainException( 'Historische Rechnungsbeträge fehlen.' );
		}
		$sum = array( 'net' => 0, 'tax' => 0, 'gross' => 0 );
		foreach ( $lines as $item ) {
			foreach ( array( 'room', 'rate', 'net', 'tax', 'gross' ) as $key ) {
				if ( ! is_int( $item[ $key ] ?? null ) ) {
					throw new \DomainException( 'Unvollständige Position.' );
				}
			}
			if ( $item['net'] + $item['tax'] !== $item['gross'] || $item['rate'] < 0 || $item['rate'] > 100000 ||
				empty( $item['label'] ) || ( $item['currency'] ?? 'EUR' ) !== 'EUR' ) {
				throw new \DomainException( 'Widersprüchliche Position oder Währung.' );
			}
			foreach ( $sum as $key => $value ) {
				$sum[ $key ] += $item[ $key ];
			}
		}
		$remaining = $data['before'] + $sum['gross'];
		if ( $remaining < 0 || ( 'cancellation' === $type && 0 !== $remaining ) ||
			( 'replacement' === $type && ( 0 !== $data['before'] || empty( $data['previous'] ) ) ) ) {
			throw new \DomainException( 'Beleg passt nicht zum bisherigen Rechnungswert.' );
		}
		if ( ! is_callable( array( \Steuer2027\Split::class, 'totals' ) ) ) {
			throw new \RuntimeException( 'Steuerübersicht nicht verfügbar.' );
		}
		$groups = \Steuer2027\Split::totals( $lines );
		$title = Documents::TYPES[ $type ];
		return self::output( $data, $lines, $reservation, $title, $groups, $sum, $remaining );
	}

	private static function output( array $data, array $lines, ?array $reservation, string $title, array $groups = array(), array $sum = array(), int $remaining = 0 ): array {
		$draft = null === $reservation;
		$type = $data['type'] ?? '';
		$is_fee = 'fee' === $type;
		$resources = VikBooking::pdf_resources();
		$pdf = new \TCPDF( 'P', 'mm', 'A4', true, 'UTF-8', false );
		if ( ! $draft ) {
			if ( $is_fee ) {
				$data['booking_reference'] = $data['reference'];
			}
			$data['reference'] = DocumentNumbers::reserve( $type, ...$reservation );
		}
		$pdf->SetTitle( ( $draft ? 'Entwurf · ' : '' ) . $title . ' · ' . $data['reference'] );
		$pdf->setPrintHeader( false );
		$pdf->setPrintFooter( false );
		$pdf->SetMargins( 18, 15, 18 );
		$pdf->SetAutoPageBreak( false );
		$pdf->setCellPaddings( 0, 0, 0, 0 );
		require dirname( __DIR__ ) . '/templates/document.php';
		return array( 'reference' => $data['reference'], 'pdf' => $pdf->Output( '', 'S' ) );
	}
}
