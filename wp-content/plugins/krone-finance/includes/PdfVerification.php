<?php
namespace Krone\Finance;

defined( 'ABSPATH' ) || exit;

final class PdfVerification {
	public static function verify( array $doc, array $lines ): array {
		$loader = dirname( __DIR__ ) . '/vendor/autoload.php';
		if ( ! is_readable( $loader ) ) {
			return array( 'pending', 'PDF-Bibliothek nicht verfügbar.' );
		}
		try {
			require_once $loader;
			$pdf = ( new \Smalot\PdfParser\Parser() )->parseContent( Archive::verified( $doc ) );
			$text = $pdf->getText();
			$result = self::compare( $text, $doc['invoice_number'], $lines );
			$result[] = 1 === preg_match_all( '/^\h*Rechnungsnummer\h+([^\r\n]*)/mu', $text, $numbers )
				&& str_replace( ' /', '/', trim( $numbers[1][0] ) ) === $doc['invoice_number']
				? self::dates( $text ) : array();
			return $result;
		} catch ( \Throwable $error ) {
			return array( 'pending', 'Archivdatei oder PDF-Inhalt nicht zuverlässig lesbar.' );
		}
	}

	/** Printed calendar dates only. The stay does not date individual services. */
	public static function dates( string $text ): array {
		$dates = array();
		$labels = array( 'issued_at' => 'Datum', 'service_from' => 'Check-in:', 'service_to' => 'Check-out:' );
		foreach ( $labels as $key => $label ) {
			if ( 1 !== preg_match_all( "/^\h*$label\h+([^\r\n]*)/mu", $text, $matches ) ) {
				continue;
			}
			$value = trim( $matches[1][0] );
			if ( ! preg_match( '/^\d{2}\.\d{2}\.\d{4}$/D', $value ) ) {
				continue;
			}
			$date = \DateTimeImmutable::createFromFormat( '!d.m.Y', $value );
			if ( $date && $value === $date->format( 'd.m.Y' ) && (int) $date->format( 'Y' ) >= 1000 ) {
				$dates[ $key ] = $date->format( 'Y-m-d' );
			}
		}
		if ( ! isset( $dates['service_from'], $dates['service_to'] ) || $dates['service_from'] > $dates['service_to'] ) {
			unset( $dates['service_from'], $dates['service_to'] );
		}
		return $dates;
	}

	private static function money( int $amount ): string {
		return sprintf( '%d,%02d', intdiv( $amount, 100 ), $amount % 100 );
	}

	private static function rate( int $rate ): string {
		return rtrim( rtrim( sprintf( '%d,%03d', intdiv( $rate, 1000 ), $rate % 1000 ), '0' ), ',' ) . ' %';
	}

	/** Only accept the complete German table layout. Never infer missing PDF values. */
	public static function compare( string $text, string $number, array $lines ): array {
		$unknown = array( 'pending', 'PDF-Layout nicht eindeutig auswertbar.' );
		$text = preg_replace( '/\h+/u', ' ', $text );
		$rows = array_values( array_filter( array_map( 'trim', preg_split( '/\R/u', $text ) ), 'strlen' ) );
		$items = array();
		$taxes = array();
		$totals = array();
		$numbers = array();
		$section = '';
		$amount = '([0-9]+,[0-9]{2}) (?:€|EUR)';
		$rate = '([0-9]+(?:,[0-9]{1,3})? %)';
		foreach ( $rows as $row ) {
			// VikBooking may omit zero cents on the grand total only.
			if ( preg_match( '/^Gesamtsumme ([0-9]+) (€|EUR)$/u', $row, $whole ) ) {
				$row = 'Gesamtsumme ' . $whole[1] . ',00 ' . $whole[2];
			}
			if ( preg_match( '/^Rechnungsnummer (.+)$/u', $row, $m ) ) {
				$numbers[] = str_replace( ' /', '/', $m[1] );
			} elseif ( 'Beschreibung Netto Steuern Preis' === $row && '' === $section ) {
				$section = 'items';
			} elseif ( 'Steuerübersicht Steuersatz Gesamt' === $row && 'items' === $section ) {
				$section = 'taxes';
			} elseif ( preg_match( "/^Zimmer ([0-9]+) · (.+) \($rate\) $amount $amount $amount$/u", $row, $m ) ) {
				if ( 'items' !== $section ) {
					return $unknown;
				}
				$items[] = array_slice( $m, 1 );
			} elseif ( 'items' === $section ) {
				return $unknown;
			} elseif ( preg_match( "/^USt\. $rate $amount$/u", $row, $m ) ) {
				if ( 'taxes' !== $section || isset( $taxes[ $m[1] ] ) ) {
					return $unknown;
				}
				$taxes[ $m[1] ] = $m[2];
			} elseif ( preg_match( "/^(Gesamt|Steuern|Gesamtsumme) $amount$/u", $row, $m ) ) {
				if ( ! $taxes || isset( $totals[ $m[1] ] ) ) {
					return $unknown;
				}
				$section = 'totals';
				$totals[ $m[1] ] = $m[2];
			} elseif ( preg_match( '/^(?:Zimmer |USt\.|Rechnungsnummer|Steuerübersicht|Beschreibung Netto|Gesamt|Steuern )/u', $row ) ) {
				return $unknown;
			}
		}
		if ( 1 !== count( $numbers ) || ! $items || 3 !== count( $totals ) || ! $lines ) {
			return $unknown;
		}
		if ( $numbers[0] !== $number ) {
			return array( 'mismatch', 'Rechnungsnummer weicht ab.' );
		}
		if ( count( $items ) !== count( $lines ) ) {
			return array( 'mismatch', 'Anzahl der Leistungspositionen weicht ab.' );
		}
		foreach ( $lines as $i => $line ) {
			$expected = array(
				'Zimmernummer' => (string) $line['room'],
				'Leistungsbezeichnung' => preg_replace( '/\h+/u', ' ', $line['label'] ),
				'Steuersatz' => self::rate( $line['rate'] ),
				'Nettobetrag' => self::money( $line['net'] ),
				'Steuerbetrag' => self::money( $line['tax'] ),
				'Bruttobetrag' => self::money( $line['gross'] ),
			);
			foreach ( $expected as $field => $value ) {
				if ( array_shift( $items[ $i ] ) !== $value ) {
					return array( 'mismatch', sprintf( '%s in Position %d weicht ab.', $field, $i + 1 ) );
				}
			}
		}
		$groups = \Steuer2027\Split::totals( $lines );
		foreach ( $groups as $key => $group ) {
			if ( ( $taxes[ self::rate( $key ) ] ?? null ) !== self::money( $group['tax'] ) ) {
				return array( 'mismatch', 'Steuerübersicht weicht ab.' );
			}
		}
		if ( count( $groups ) !== count( $taxes ) ) {
			return array( 'mismatch', 'Anzahl der Steuergruppen weicht ab.' );
		}
		$sum = DocumentLines::totals( $lines );
		foreach ( array( 'Gesamt' => 'net', 'Steuern' => 'tax', 'Gesamtsumme' => 'gross' ) as $label => $key ) {
			if ( $totals[ $label ] !== self::money( $sum[ $key ] ) ) {
				return array( 'mismatch', $label . ' weicht ab.' );
			}
		}
		return array( 'verified', '' );
	}
}
