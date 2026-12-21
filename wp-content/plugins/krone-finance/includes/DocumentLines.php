<?php
namespace Krone\Finance;

defined( 'ABSPATH' ) || exit;

final class DocumentLines {
	/** Capture only supported EUR data at the BI event. Never reconstruct old invoices here. */
	public static function snapshot( int $booking, $total ): array {
		try {
			$lines = \Steuer2027\Booking::read( $booking );
			$sum   = self::totals( $lines );
			return $sum['gross'] === Finance::cents( $total ) ? $lines : array();
		} catch ( \Throwable $error ) {
			return array();
		}
	}

	/** Validate recorded cents, without recalculating tax from the gross amount. */
	public static function totals( array $lines ): array {
		$sum = array( 'net' => 0, 'tax' => 0, 'gross' => 0 );
		if ( ! $lines ) {
			throw new \DomainException( 'Positionen fehlen.' );
		}
		foreach ( $lines as $line ) {
			foreach ( array( 'room', 'rate', 'net', 'tax', 'gross' ) as $key ) {
				if ( ! is_int( $line[ $key ] ?? null ) || $line[ $key ] < 0 ) {
					throw new \DomainException( 'Ungültige Positionsdaten.' );
				}
			}
			if ( ! $line['room'] || $line['rate'] > 100000 || ! is_string( $line['label'] ?? null ) ||
				'' === trim( $line['label'] ) || $line['net'] + $line['tax'] !== $line['gross'] ) {
				throw new \DomainException( 'Position widersprüchlich.' );
			}
			foreach ( $sum as $key => $value ) {
				$sum[ $key ] += $line[ $key ];
			}
		}
		return $sum;
	}

	public static function read( int $id ): array {
		global $wpdb;
		$table = Database::lines();
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT id AS line_id, original_line_id, room_number AS room, description AS label, tax_rate AS rate, net_minor AS net,
			tax_minor AS tax, gross_minor AS gross, currency, verification_status, source
			FROM $table WHERE document_id = %d ORDER BY line_number", $id
		), ARRAY_A );
		if ( $wpdb->last_error ) {
			throw new \RuntimeException( 'Positionen nicht verfügbar.' );
		}
		foreach ( $rows as &$row ) {
			if ( null !== $row['original_line_id'] ) {
				$row['original_line_id'] = (int) $row['original_line_id'];
			}
			foreach ( array( 'line_id', 'room', 'rate', 'net', 'tax', 'gross' ) as $field ) {
				$row[ $field ] = (int) $row[ $field ];
			}
		}
		return $rows;
	}

	/** Signed rows from the confirmed calculation. Called inside the archive transaction. */
	public static function save_issued( int $id, array $lines ): void {
		global $wpdb;
		foreach ( array_values( $lines ) as $index => $line ) {
			$row = array(
				'document_id' => $id, 'line_number' => $index + 1, 'original_line_id' => $line['line_id'] ?? null,
				'room_number' => $line['room'], 'description' => $line['label'], 'tax_rate' => $line['rate'],
				'net_minor' => $line['net'], 'tax_minor' => $line['tax'], 'gross_minor' => $line['gross'],
				'currency' => 'EUR', 'source' => 'krone_finance', 'verification_status' => 'verified',
				'created_at' => gmdate( 'Y-m-d H:i:s' ),
			);
			if ( 1 !== $wpdb->insert( Database::lines(), $row ) ) {
				throw new \RuntimeException( 'Belegposition konnte nicht archiviert werden.' );
			}
		}
	}

	/** One atomic insert per document. The original import additionally runs in a transaction. */
	public static function save( array $doc, array $lines, bool $verified = false ): bool {
		global $wpdb;
		if ( 'invoice' !== $doc['document_type'] || empty( $doc['booking_id'] ) ) {
			throw new \DomainException( 'Keine zugeordnete Buchungsrechnung.' );
		}
		$id = (int) $doc['id'];
		$sum = self::totals( $lines );
		Archive::verified( $doc );
		$old = self::read( $id );
		if ( $old ) {
			$existing = array_map( static fn( $line ) => array_intersect_key( $line, array_flip( array( 'room', 'label', 'rate', 'net', 'tax', 'gross' ) ) ), $old );
			if ( $existing != $lines ) {
				throw new \DomainException( 'Abweichende Positionen bereits vorhanden.' );
			}
			return false;
		}
		$values = array();
		$now = gmdate( 'Y-m-d H:i:s' );
		foreach ( array_values( $lines ) as $index => $line ) {
			$values[] = $wpdb->prepare(
				'(%d,%d,%d,%s,%d,%d,%d,%d,%s,%s,%s,%s)',
				$id, $index + 1, $line['room'], $line['label'], $line['net'], $line['rate'], $line['tax'], $line['gross'],
				'EUR', $verified ? 'original_pdf' : 'steuer2027', $verified ? 'verified' : 'pending', $now
			);
		}
		$table = Database::lines();
		if ( count( $lines ) !== $wpdb->query(
			"INSERT INTO $table (document_id,line_number,room_number,description,net_minor,tax_rate,tax_minor,gross_minor,currency,source,verification_status,created_at) VALUES " . implode( ',', $values )
		) ) {
			throw new \RuntimeException( 'Positionen nicht vollständig gespeichert.' );
		}
		if ( $verified ) {
			Documents::original_totals( $doc, $sum );
		}
		return true;
	}

	/** Called inside the transaction that records the corresponding PDF check. */
	public static function update_pending( int $id, array $lines, string $status ): void {
		global $wpdb;
		$pending = array( 'document_id' => $id, 'verification_status' => 'pending', 'source' => 'steuer2027', 'currency' => 'EUR' );
		if ( ! $lines || ! in_array( $status, array( 'verified', 'mismatch' ), true ) ||
			count( $lines ) !== $wpdb->update( Database::lines(), array( 'verification_status' => $status ), $pending ) ) {
			throw new \RuntimeException( 'Positionsstatus nicht vollständig gespeichert.' );
		}
	}

	public static function status( array $doc, array $lines ): string {
		if ( ! $lines ) {
			return 'Keine Positionsdaten';
		}
		try {
			$sum = self::totals( $lines );
		} catch ( \DomainException $error ) {
			return 'Abweichung';
		}
		$check = json_decode( $doc['details'] ?? '{}', true )['pdf_check'] ?? array();
		if ( 'mismatch' === ( $check['status'] ?? '' ) || in_array( 'mismatch', array_column( $lines, 'verification_status' ), true ) ) {
			return 'Abweichung';
		}
		foreach ( $lines as $line ) {
			$confirmed = 'steuer2027' === $line['source'] && 'verified' === ( $check['status'] ?? '' );
			if ( 'verified' !== $line['verification_status'] || ( 'original_pdf' !== $line['source'] && ! $confirmed ) ) {
				return 'Prüfung ausstehend';
			}
			if ( $line['currency'] !== $doc['currency'] ) {
				return 'Abweichung';
			}
		}
		foreach ( $sum as $key => $amount ) {
			if ( (string) $amount !== (string) $doc[ $key . '_minor' ] ) {
				return 'Abweichung';
			}
		}
		return 'Original geprüft';
	}
}
