<?php
namespace Krone\Finance;

defined( 'ABSPATH' ) || exit;

final class Corrections {
	private const AMOUNTS = array( 'net', 'tax', 'gross' );

	/** Apply signed documents in chain order. Replacements start with their own line IDs. */
	public static function remaining( array $chain ): array {
		$balance = array();
		$cancelled = false;
		$fully_corrected = false;
		foreach ( $chain as $doc ) {
			$type = $doc['document_type'];
			$lines = DocumentLines::read( (int) $doc['id'] );
			if ( ! $lines || ( 'replacement' === $type ? ! $cancelled && ! $fully_corrected : $cancelled ) ) {
				throw new \DomainException( 'Dokumentenfolge oder Positionen unvollständig.' );
			}
			foreach ( self::AMOUNTS as $field ) {
				if ( (string) array_sum( array_column( $lines, $field ) ) !== (string) $doc[ $field . '_minor' ] ) {
					throw new \DomainException( 'Dokumentensummen widersprüchlich.' );
				}
			}
			$seen = array();
			foreach ( $lines as $line ) {
				if ( 'verified' !== $line['verification_status'] || $doc['currency'] !== $line['currency'] ||
					$line['net'] + $line['tax'] !== $line['gross'] ) {
					throw new \DomainException( 'Position nicht bestätigt.' );
				}
				$id = $line['original_line_id'];
				if ( 'invoice' === $type || 'replacement' === $type || ( 'correction' === $type && null === $id && $line['gross'] > 0 ) ) {
					DocumentLines::totals( array( $line ) );
					$balance[ $line['line_id'] ] = $line;
					continue;
				}
				if ( ! isset( $balance[ $id ] ) || isset( $seen[ $id ] ) || $balance[ $id ]['rate'] !== $line['rate'] ) {
					throw new \DomainException( 'Originalposition nicht eindeutig oder bereits zurückgenommen.' );
				}
				$seen[ $id ] = true;
				foreach ( self::AMOUNTS as $field ) {
					$balance[ $id ][ $field ] += $line[ $field ];
					if ( $balance[ $id ][ $field ] < 0 ) {
						throw new \DomainException( 'Korrektur überschreitet den Restbetrag.' );
					}
				}
				if ( 0 === $balance[ $id ]['gross'] ) {
					unset( $balance[ $id ] );
				}
			}
			$cancelled = 'cancellation' === $type;
			$fully_corrected = 'correction' === $type && ! $balance;
			if ( $cancelled && $balance ) {
				throw new \DomainException( 'Storno gleicht den Restbetrag nicht aus.' );
			}
		}
		return array_values( $balance );
	}

	/** Compare only unambiguous rows. Room numbers are positions within the booking. */
	private static function index( array $lines ): ?array {
		$index = array();
		foreach ( $lines as $line ) {
			$key = $line['room'] . ':' . $line['label'];
			if ( isset( $index[ $key ] ) ) {
				return null;
			}
			$index[ $key ] = $line;
		}
		return $index;
	}

	/** Subtract recorded cents, including the original rounding, without recalculating tax. */
	private static function difference( array $old, array $new = array() ): array {
		foreach ( self::AMOUNTS as $field ) {
			$old[ $field ] = ( $new[ $field ] ?? 0 ) - $old[ $field ];
		}
		return $old;
	}

	public static function compare( array $original, array $booking ): array {
		$gross = DocumentLines::totals( $original )['gross'];
		if ( ! $booking ) {
			return array( 'notice' => 'Buchungsstand oder Währung unklar. Manuell prüfen.' );
		}
		$delta = $booking['total'] - $gross;
		$notice = $delta > 0 ? 'Buchungswert erhöht. Ergänzende Abrechnung prüfen.' :
			( $delta < 0 ? 'Buchungswert reduziert. Korrektur prüfen.' : '' );
		$result = compact( 'delta', 'notice' );
		if ( $booking['cancelled'] ) {
			$result['notice'] = 'Buchung storniert. Stornoentgelt und Abrechnung prüfen.';
			return $result;
		}
		$current = $booking['lines'];
		if ( ! $current || DocumentLines::totals( $current )['gross'] !== $booking['total'] ) {
			$result['notice'] .= ' Aktuelle Leistungspositionen fehlen oder sind widersprüchlich. Manuell prüfen.';
			return $result;
		}
		$before = self::index( $original );
		$after = self::index( $current );
		if ( null === $before || null === $after ) {
			$result['notice'] .= ' Positionszuordnung mehrdeutig. Manuell prüfen.';
			return $result;
		}
		$changes = array();
		foreach ( $before as $key => $line ) {
			if ( isset( $after[ $key ] ) && $line['rate'] !== $after[ $key ]['rate'] ) {
				$result['notice'] .= ' Steuersatz geändert. Historische Zuordnung prüfen.';
				return $result;
			}
			$diff = self::difference( $line, $after[ $key ] ?? array() );
			unset( $after[ $key ] );
			if ( $diff['net'] || $diff['tax'] || $diff['gross'] ) {
				$changes[] = $diff;
			}
		}
		$changes = array_merge( $changes, array_values( $after ) );
		if ( ! $notice ) {
			$result['notice'] = $changes ? 'Leistungspositionen bei gleichem Gesamtbetrag verändert.' : 'Keine Betrags- oder Positionsabweichung festgestellt.';
		}
		$result['changes'] = $changes;
		return $result;
	}

	public static function preview( array $original, array $booking, string $mode, array $selected = array() ): array {
		if ( 'followup' === $mode ) {
			if ( $original || ! $booking || $booking['cancelled'] || $booking['total'] <= 0 ||
				! $booking['lines'] || DocumentLines::totals( $booking['lines'] )['gross'] !== $booking['total'] ) {
				throw new \DomainException( 'Ersatzrechnung erfordert eine vollständig korrigierte Rechnung und eindeutige aktuelle Leistungen.' );
			}
			return array( 'rows' => array(), 'correction' => 0, 'replacement' => $booking['lines'], 'remaining' => $booking['total'] );
		}
		$gross = DocumentLines::totals( $original )['gross'];
		$rows = array();
		$replacement = array();
		if ( 'changes' === $mode || 'replace' === $mode ) {
			$comparison = self::compare( $original, $booking );
			if ( empty( $comparison['changes'] ) ) {
				throw new \DomainException( $comparison['notice'] );
			}
		}
		if ( 'changes' === $mode ) {
			$rows = $comparison['changes'];
		} elseif ( in_array( $mode, array( 'partial', 'cancel', 'replace' ), true ) ) {
			$by_id = array_column( $original, null, 'line_id' );
			$ids = 'partial' === $mode ? array_unique( $selected ) : array_keys( $by_id );
			if ( ! $ids || count( $by_id ) !== count( $original ) ) {
				throw new \DomainException( 'Bitte eindeutige Originalpositionen auswählen.' );
			}
			foreach ( $ids as $id ) {
				if ( ! isset( $by_id[ $id ] ) ) {
					throw new \DomainException( 'Position gehört nicht zu dieser Rechnung.' );
				}
				$rows[] = self::difference( $by_id[ $id ] );
			}
			if ( 'replace' === $mode ) {
				$replacement = $booking['lines'];
			}
		} else {
			throw new \DomainException( 'Unbekanntes Korrekturverfahren.' );
		}
		$correction = array_sum( array_column( $rows, 'gross' ) );
		$remaining = $gross + $correction + array_sum( array_column( $replacement, 'gross' ) );
		return compact( 'rows', 'replacement', 'correction', 'remaining' );
	}
}
