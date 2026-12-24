<?php
namespace Krone\Finance;

defined( 'ABSPATH' ) || exit;

final class ReportExport {
	public const FORMATS = array(
		'csv' => 'text/csv; charset=UTF-8',
		'json' => 'application/json; charset=UTF-8',
		'pdf' => 'application/pdf',
		'zip' => 'application/zip',
	);

	public static function build( string $format, array $report, string $from, string $to ): string {
		if ( 'zip' === $format ) {
			return self::zip( $report['rows'] );
		}
		// Only export accounting fields, never storage paths or raw document metadata.
		$fields = array_flip( array( 'id', 'booking_id', 'invoice_number', 'issued_at', 'document_type', 'currency', 'net_minor', 'tax_minor', 'gross_minor', 'reason' ) );
		foreach ( array( 'rows', 'excluded', 'undated' ) as $section ) {
			foreach ( $report[ $section ] as $i => $row ) {
				$report[ $section ][ $i ] = array_intersect_key( $row, $fields );
				foreach ( array( 'net_minor', 'tax_minor', 'gross_minor' ) as $key ) {
					if ( isset( $row[ $key ] ) ) {
						$report[ $section ][ $i ][ $key ] = (int) $row[ $key ];
					}
				}
			}
		}
		foreach ( $report['payments']['totals'] as $currency => $amounts ) {
			$report['payments']['totals'][ $currency ]['net'] = $amounts['P0'] + $amounts['PN'] - $amounts['RF'];
		}
		return match ( $format ) {
			'csv' => self::csv( $report, $from, $to ),
			'pdf' => self::pdf( $report, $from, $to ),
			'json' => json_encode( array(
				'from' => $from, 'to' => $to, 'generated_at' => wp_date( DATE_ATOM ),
				'amount_unit' => 'minor', 'rate_unit' => '0.001%', 'balances_and_open' => 'current_all_periods',
			) + $report, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR ),
			default => throw new \InvalidArgumentException(),
		};
	}

	private static function csv( array $report, string $from, string $to ): string {
		$file = fopen( 'php://memory', 'w+b' );
		if ( ! $file ) {
			throw new \RuntimeException();
		}
		$write = static function ( array $cells ) use ( $file ): void {
			foreach ( $cells as &$cell ) {
				if ( is_int( $cell ) ) {
					$cell = number_format( $cell / 100, 2, ',', '' );
				} elseif ( is_string( $cell ) && preg_match( '/^\s*[=+@-]/u', $cell ) ) {
					$cell = "'" . $cell;
				}
			}
			if ( false === fputcsv( $file, $cells, ';', '"', '', "\r\n" ) ) {
				throw new \RuntimeException();
			}
		};
		try {
			$write( array( 'Von', 'Bis', 'Bereich', 'Zeitpunkt', 'Buchung', 'ID', 'Art', 'Belegnummer', 'Währung', 'Netto', 'Steuer', 'Brutto', 'Zahlung', 'Erstattung', 'Hinweis', 'Ausgeschlossener Betrag' ) );
			foreach ( array( 'rows' => 'Beleg', 'excluded' => 'Ausgeschlossen', 'undated' => 'Ohne Datum (Gesamtarchiv)' ) as $key => $title ) {
				foreach ( $report[ $key ] as $row ) {
					$amounts = 'rows' === $key;
					$write( array(
						'undated' === $key ? '' : $from, 'undated' === $key ? '' : $to, $title,
						$row['issued_at'] ?? '', (string) ( $row['booking_id'] ?? '' ), (string) $row['id'],
						Documents::TYPES[ $row['document_type'] ?? '' ] ?? '', $row['invoice_number'] ?? '', $row['currency'] ?? '',
						$amounts ? (int) $row['net_minor'] : '', $amounts ? (int) $row['tax_minor'] : '',
						$amounts ? (int) $row['gross_minor'] : '', '', '', $row['reason'] ?? '',
						! $amounts && isset( $row['gross_minor'] ) ? (int) $row['gross_minor'] : '',
					) );
				}
			}
			foreach ( $report['payments']['entries'] as $entry ) {
				$refund = 'RF' === $entry['event_type'];
				$amount = '' === $entry['reason'] ? (int) $entry['amount_minor'] : '';
				$write( array(
					$from, $to, '' === $amount ? 'Ausgeschlossen' : 'Journal', $entry['occurred_at'], (string) $entry['booking_id'],
					(string) $entry['id'], Events::TYPES[ $entry['event_type'] ], '', $entry['currency'], '', '', '',
					$refund ? '' : $amount, $refund ? $amount : '', $entry['reason'],
					'' === $amount && isset( $entry['amount_minor'] ) ? (int) $entry['amount_minor'] : '',
				) );
			}
			rewind( $file );
			$bytes = stream_get_contents( $file );
			if ( false === $bytes ) {
				throw new \RuntimeException();
			}
			return "\xef\xbb\xbf" . $bytes;
		} finally {
			fclose( $file );
		}
	}

	private static function zip( array $docs ): string {
		if ( ! $docs || ! class_exists( \ZipArchive::class ) ) {
			throw new \RuntimeException();
		}
		$path = tempnam( sys_get_temp_dir(), 'kf-' );
		if ( false === $path ) {
			throw new \RuntimeException();
		}
		try {
			$zip = new \ZipArchive();
			if ( true !== $zip->open( $path, \ZipArchive::OVERWRITE ) ) {
				throw new \RuntimeException();
			}
			try {
				foreach ( $docs as $doc ) {
					$name = (int) $doc['id'] . '-' . sanitize_file_name( str_replace( '/', '-', $doc['invoice_number'] ) ) . '.pdf';
					if ( ! $zip->addFromString( $name, Archive::verified( $doc ) ) ) {
						throw new \RuntimeException();
					}
				}
			} finally {
				$closed = $zip->close();
			}
			if ( ! $closed || ! is_file( $path ) || ! ( $bytes = file_get_contents( $path ) ) ) {
				throw new \RuntimeException();
			}
			return $bytes;
		} finally {
			if ( is_file( $path ) ) {
				unlink( $path );
			}
		}
	}

	private static function pdf( array $report, string $from, string $to ): string {
		$resources = VikBooking::pdf_resources();
		$pdf = new \TCPDF( 'P', 'mm', 'A4', true, 'UTF-8', false );
		$pdf->setPrintHeader( false );
		$pdf->setPrintFooter( false );
		$pdf->SetTitle( 'Finanzbericht ' . $from . ' bis ' . $to );
		$pdf->SetMargins( 16, 15, 16 );
		$pdf->SetAutoPageBreak( true, 16 );
		$pdf->AddPage();
		$text = static function ( string $value, int $size = 9, bool $bold = false ) use ( $pdf ): void {
			$pdf->SetFont( 'helvetica', $bold ? 'B' : '', $size );
			$pdf->MultiCell( 0, 5, $value, 0, 'L' );
		};
		$text( trim( $resources['company'] . "\n" . $resources['issuer'] ), 8 );
		$pdf->Ln( 4 );
		$pdf->SetTextColor( 29, 65, 81 );
		$text( 'Finanzbericht', 18, true );
		$text( implode( ' bis ', array_map( static fn( $day ) => ( new \DateTimeImmutable( $day ) )->format( 'd.m.Y' ), array( $from, $to ) ) ), 11 );
		$text( 'Erstellt am ' . wp_date( 'd.m.Y H:i' ) . ' · Lokaler Datenstand', 8 );
		$pdf->Ln( 3 );
		$text( sprintf( '%d Belege berücksichtigt · %d ausgeschlossen · %d ohne Datum im Gesamtarchiv',
			count( $report['rows'] ), count( $report['excluded'] ), count( $report['undated'] ) ) );
		$money = static fn( int $value ) => number_format( $value / 100, 2, ',', '.' );
		foreach ( $report['currencies'] as $currency => $group ) {
			$line = static function ( string $label, array $values, bool $bold = false ) use ( $pdf, $money ): void {
				$pdf->SetFont( 'helvetica', $bold ? 'B' : '', 9 );
				$pdf->SetFillColor( 229, 239, 243 );
				$pdf->Cell( 76, 7, $label, 0, 0, 'L', $bold, '', 1 );
				foreach ( $values as $amount ) {
					$pdf->Cell( 34, 7, is_int( $amount ) ? $money( $amount ) : $amount, 0, 0, 'R', $bold, '', 1 );
				}
				$pdf->Ln( 7 );
			};
			ksort( $group['rates'], SORT_NUMERIC );
			foreach ( array( 'types' => 'Belege', 'rates' => 'Steuersätze', 'services' => 'Leistungsarten' ) as $key => $title ) {
				$pdf->Ln( 3 );
				$line( $title . ' · ' . $currency, array( 'Netto', 'Steuer', 'Brutto' ), true );
				foreach ( $group[ $key ] as $label => $values ) {
					if ( 'types' === $key ) {
						$label = Documents::TYPES[ $label ];
					} elseif ( 'rates' === $key ) {
						$label = rtrim( rtrim( number_format( $label / 1000, 3, ',', '' ), '0' ), ',' ) . ' %';
					}
					$line( (string) $label, $values );
				}
				$line( 'Gesamt', $group['total'], true );
			}
		}
		$pdf->Ln( 4 );
		$text( 'Zahlungen im Zeitraum', 11, true );
		foreach ( $report['payments']['totals'] as $currency => $sums ) {
			$text( sprintf( '%s · Eingänge %s · Erstattungen %s · Saldo %s', $currency, $money( $sums['P0'] + $sums['PN'] ), $money( $sums['RF'] ), $money( $sums['net'] ) ) );
		}
		$text( 'Ausgeschlossene Journalvorgänge: ' . count( array_filter( array_column( $report['payments']['entries'], 'reason' ) ) ) );
		$pdf->Ln( 3 );
		$text( 'Offene Beträge zum Erstellungszeitpunkt · alle Zeiträume', 11, true );
		foreach ( $report['open'] as $currency => $open ) {
			$text( sprintf( '%s · Forderungen %s · Erstattungen %s', $currency, $money( $open['due'] ), $money( $open['refund'] ) ) );
		}
		$text( 'Ungeklärte Zahlungsdifferenzen und laufende Erstattungen sind ausgenommen.', 8 );
		foreach ( $report['balances'] as $id => $balance ) {
			if ( $balance['hints'] ) {
				$text( 'Buchung #' . $id . ' · ' . implode( ' ', $balance['hints'] ), 8 );
			}
		}
		return $pdf->Output( '', 'S' );
	}
}
