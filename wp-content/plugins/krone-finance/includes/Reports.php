<?php
namespace Krone\Finance;

defined( 'ABSPATH' ) || exit;

final class Reports {
	private const ZERO = array( 'net' => 0, 'tax' => 0, 'gross' => 0 );

	public static function period( array $filters ): array {
		$period = $filters['period'];
		if ( 'custom' === $period ) {
			foreach ( array( $filters['from'], $filters['to'] ) as $date ) {
				if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts ) ||
					! checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) ) {
					throw new \InvalidArgumentException();
				}
			}
			if ( $filters['from'] > $filters['to'] ) {
				throw new \InvalidArgumentException();
			}
			return array( $filters['from'], $filters['to'] );
		}
		if ( ! preg_match( '/^[1-9]\d{3}$/D', $filters['year'] ) ||
			! preg_match( '/^(year|q[1-4]|m([1-9]|1[0-2]))$/D', $period ) ) {
			throw new \InvalidArgumentException();
		}
		$months = match ( $period[0] ) {
			'y' => 12,
			'q' => 3,
			'm' => 1,
		};
		$index = 'year' === $period ? 1 : (int) substr( $period, 1 );
		$start = sprintf( '%s-%02d-01', $filters['year'], 1 + ( $index - 1 ) * $months );
		$end = new \DateTimeImmutable( sprintf( '%s-%02d-01', $filters['year'], $index * $months ) );
		return array( $start, $end->format( 'Y-m-t' ) );
	}

	public static function load( string $from, string $to, bool $payments = false ): array {
		global $wpdb;
		$table = Database::documents();
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT id, booking_id, issued_at, invoice_number, document_type FROM $table
			WHERE issued_at IS NULL OR issued_at BETWEEN %s AND %s ORDER BY issued_at, id",
			$from . ' 00:00:00', $to . ' 23:59:59'
		), ARRAY_A );
		if ( $wpdb->last_error ) {
			throw new \RuntimeException();
		}
		$report = array( 'currencies' => array(), 'excluded' => array(), 'undated' => array(), 'rows' => array() );
		$bookings = array();
		foreach ( $rows as $row ) {
			if ( 'fee' === $row['document_type'] ) {
				continue;
			}
			if ( ! $row['issued_at'] ) {
				$report['undated'][] = $row;
			} elseif ( ! $row['booking_id'] ) {
				$report['excluded'][] = $row + array( 'reason' => 'Keine Buchungszuordnung' );
			} else {
				$bookings[ $row['booking_id'] ][ $row['id'] ] = $row;
			}
		}
		$current = array();
		if ( $payments ) {
			$report['payments'] = self::payments( $from, $to );
			$report['balances'] = array();
			$report['open'] = array();
			// A booking with an outstanding balance may have no movement in the period.
			$offset = 0;
			do {
				$page = VikBooking::bookings( 0, $offset );
				foreach ( $page as $row ) {
					$current[ $row['id'] ] = $row;
					$bookings[ $row['id'] ] ??= array();
				}
				$offset += count( $page );
			} while ( $page );
		}
		foreach ( $bookings as $booking => $in_period ) {
			// Resolve versions and references across dates, then sum only this period's movements.
			$archive = Documents::find( array( 'booking_id' => $booking ) );
			$docs = array();
			$checks = array();
			$lines = array();
			foreach ( $archive as $doc ) {
				$id = (int) $doc['id'];
				if ( 'fee' === $doc['document_type'] ) {
					if ( isset( $current[ $booking ] ) ) {
						try {
							Archive::verified( $doc );
							$checks[ $id ] = 'Gebührenbeleg archiviert';
						} catch ( \RuntimeException $error ) {
							$checks[ $id ] = 'Archivdatei prüfen';
						}
					}
					continue;
				}
				$docs[] = $doc;
				$lines[ $id ] = DocumentLines::read( $id );
				try {
					Archive::verified( $doc );
					$checks[ $id ] = 'invoice' === $doc['document_type']
						? DocumentLines::status( $doc, $lines[ $id ] )
						: 'Positionen archiviert';
				} catch ( \RuntimeException $error ) {
					$checks[ $id ] = 'Archivdatei prüfen';
				}
			}
			$selected = null;
			if ( count( InvoiceSelection::originals( $docs ) ) > 1 ) {
				$context = InvoiceSelection::context( $archive, VikBooking::invoices( $booking ), InvoiceSelection::history( $booking ) );
				$selected = $context['selected'];
			}
			$effective = FinancialStatus::effective( $docs, $checks, $selected );
			$currency = (string) ( $effective[0]['currency'] ?? '' );
			$invoice = '' !== $currency ? FinancialStatus::invoice( $effective, $checks, $currency ) : null;
			$valid = null !== $invoice;
			foreach ( $effective as $doc ) {
				if ( ! $doc['issued_at'] || $currency !== $doc['currency'] ) {
					$valid = false;
				}
			}
			if ( isset( $current[ $booking ] ) ) {
				$row = $current[ $booking ];
				$entries = Journal::read( $booking );
				$review = Refunds::overview( $row, $entries )['review'];
				$pending = null !== RefundOperations::pending( $booking );
				$fee = FinancialStatus::fee( $archive, $checks, $effective );
				$balance = self::balance( $row, $effective, $valid && $currency === $row['currency'] ? $invoice : null, $review, $pending, $fee );
				$report['balances'][ $booking ] = $balance;
				if ( null !== $balance['open'] ) {
					$unit = $row['currency'];
					$report['open'][ $unit ] ??= array( 'due' => 0, 'refund' => 0 );
					$report['open'][ $unit ]['due'] += max( 0, -$balance['open'] );
					$report['open'][ $unit ]['refund'] += max( 0, $balance['open'] );
				}
			}
			foreach ( $effective as $doc ) {
				$id = (int) $doc['id'];
				if ( ! isset( $in_period[ $id ] ) ) {
					continue;
				}
				unset( $in_period[ $id ] );
				if ( ! $valid ) {
					$report['excluded'][] = $doc + array( 'reason' => 'Zuordnung, Belegkette oder Positionen prüfen' );
					continue;
				}
				$report['rows'][] = $doc;
				$report['currencies'][ $currency ] ??= array( 'total' => self::ZERO, 'types' => array(), 'rates' => array(), 'services' => array() );
				self::add( $report['currencies'][ $currency ], $doc['document_type'], $lines[ $id ] );
			}
			foreach ( $in_period as $row ) {
				$report['excluded'][] = $row + array( 'reason' => $selected ? 'Andere Fassung gewählt (#' . $selected . ')' : 'Zuordnung prüfen' );
			}
		}
		usort( $report['rows'], static fn( $a, $b ) => array( $a['issued_at'], (int) $a['id'] ) <=> array( $b['issued_at'], (int) $b['id'] ) );
		if ( $payments ) {
			krsort( $report['balances'], SORT_NUMERIC );
		}
		return $report;
	}

	private static function balance( array $row, array $docs, ?int $invoice, bool $review, bool $pending, ?int $fee ): array {
		$finance = $row['finance'];
		$summary = FinancialStatus::summary( $finance, $docs, $invoice, $review, $pending, $fee );
		return array(
			'currency' => (string) $row['currency'],
			'total' => $finance['total'],
			'due' => $finance['due'],
			'invoice' => $summary['invoice'],
			'fee' => $summary['fee'],
			'net' => $finance['net'],
			'difference' => $summary['difference'],
			'open' => $review || $pending ? null : $finance['balance'],
			'hints' => $summary['hints'],
			'notices' => $summary['notices'],
		);
	}

	private static function payments( string $from, string $to ): array {
		global $wpdb;
		$table = Database::table();
		$ids = $wpdb->get_col( $wpdb->prepare(
			"SELECT DISTINCT booking_id FROM $table WHERE occurred_at BETWEEN %s AND %s
			AND event_type IN ('P0','PN','RF','PU','RU')", $from . ' 00:00:00', $to . ' 23:59:59'
		) );
		if ( $wpdb->last_error ) {
			throw new \RuntimeException();
		}
		$result = array( 'totals' => array(), 'entries' => array() );
		foreach ( $ids as $booking ) {
			// Include earlier payments when checking refunds and repeated references.
			self::movements( $result, Journal::read( (int) $booking ), $from, $to );
		}
		usort( $result['entries'], static fn( $a, $b ) => array( $b['occurred_at'], $b['id'] ) <=> array( $a['occurred_at'], $a['id'] ) );
		return $result;
	}

	private static function movements( array &$result, array $entries, string $from, string $to ): void {
		$parents = array();
		foreach ( array_reverse( $entries ) as $entry ) {
			$type = $entry['event_type'];
			$day = substr( $entry['occurred_at'], 0, 10 );
			if ( $day > $to || ! in_array( $type, array( 'P0', 'PN', 'RF', 'PU', 'RU' ), true ) ) {
				continue;
			}
			$unit = $entry['currency'];
			$amount = (int) $entry['amount_minor'];
			$reason = '';
			if ( in_array( $type, array( 'PU', 'RU' ), true ) ) {
				$reason = 'Manuelle Änderung';
			} elseif ( 'recorded' !== $entry['status'] || ! $unit || $amount <= 0 ) {
				$reason = 'Ungeklärt';
			} elseif ( 'RF' === $type ) {
				$id = $entry['parent_event_id'];
				$parent = $parents[ $id ] ?? null;
				if ( ! $parent || $unit !== $parent['currency'] || $amount > $parent['remaining'] ||
					$entry['booking_id'] !== $parent['booking_id'] ||
					( $entry['transaction_reference'] && $entry['transaction_reference'] !== $parent['transaction_reference'] ) ||
					( $entry['provider'] && $entry['provider'] !== $parent['provider'] ) ) {
					$reason = 'Erstattungszuordnung prüfen';
				} else {
					$parents[ $id ]['remaining'] -= $amount;
				}
			} elseif ( ! empty( $entry['repeated_id'] ) ) {
				$reason = 'Wiederholte Zahlungsreferenz';
			} elseif ( ! $entry['transaction_reference'] ) {
				$reason = 'Zahlungsreferenz fehlt';
			} else {
				$parents[ $entry['id'] ] = $entry + array( 'remaining' => $amount );
			}
			if ( $day < $from ) {
				continue;
			}
			$result['entries'][] = array_intersect_key( $entry, array_flip( array( 'id', 'booking_id', 'event_type', 'occurred_at', 'amount_minor', 'currency' ) ) ) + array( 'reason' => $reason );
			if ( '' === $reason ) {
				$result['totals'][ $unit ] ??= array( 'P0' => 0, 'PN' => 0, 'RF' => 0 );
				$result['totals'][ $unit ][ $type ] += $amount;
			}
		}
	}

	private static function add( array &$group, string $type, array $lines ): void {
		foreach ( $lines as $line ) {
			$keys = array( 'types' => $type, 'rates' => $line['rate'], 'services' => $line['label'] );
			foreach ( self::ZERO as $field => $zero ) {
				$group['total'][ $field ] += $line[ $field ];
				foreach ( $keys as $section => $key ) {
					$group[ $section ][ $key ] ??= self::ZERO;
					$group[ $section ][ $key ][ $field ] += $line[ $field ];
				}
			}
		}
	}
}
