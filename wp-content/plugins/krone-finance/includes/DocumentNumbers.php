<?php
namespace Krone\Finance;

defined( 'ABSPATH' ) || exit;

final class DocumentNumbers {
	public static function link( string $operation, string $number, int $id ): void {
		global $wpdb;
		$where = array( 'operation_key' => $operation, 'document_number' => $number, 'status' => 'reserved', 'document_id' => null );
		if ( 1 !== $wpdb->update( Database::numbers(), array( 'document_id' => $id, 'status' => 'issued' ), $where ) ) {
			throw new \RuntimeException( 'Belegnummer konnte nicht verknüpft werden.' );
		}
	}

	private const PREFIX = array( 'correction' => 'K', 'cancellation' => 'S', 'replacement' => 'E', 'fee' => 'G' );

	/** Resolve the linked predecessor, never a placeholder from the preview. */
	public static function predecessor( int $original, int $previous, string $type, bool $followup = false ): string {
		global $wpdb;
		$table = Database::numbers();
		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT document_type, document_number FROM $table WHERE original_document_id = %d AND document_id = %d",
			$original, $previous
		), ARRAY_A );
		if ( $followup && 'replacement' === $type ) {
			if ( ! $row || 'correction' !== $row['document_type'] ) {
				throw new \DomainException( 'Zugehörige Rechnungskorrektur fehlt.' );
			}
			$root = Documents::find( array( 'id' => $original ) )[0] ?? null;
			if ( ! $root ) {
				throw new \DomainException( 'Originalrechnung fehlt.' );
			}
			$chain = Documents::chain( $root );
			$last = end( $chain );
			if ( (int) $last['id'] !== $previous || 'correction' !== $last['document_type'] ||
				$last['invoice_number'] !== $row['document_number'] || Corrections::remaining( $chain ) ) {
				throw new \DomainException( 'Keine vollständige Rechnungskorrektur als Vorbeleg.' );
			}
			return $row['document_number'];
		}
		if ( ! $row || ( in_array( $type, array( 'replacement', 'fee' ), true ) && 'cancellation' !== $row['document_type'] ) ) {
			throw new \DomainException( 'Zugehöriger Vorbeleg fehlt.' );
		}
		return $row['document_number'];
	}

	/**
	 * One stable operation key per approved document, including on retries.
	 * Commit before rendering. An interrupted operation keeps its reservation.
	 */
	public static function reserve( string $type, string $operation, int $original, int $previous, \DateTimeImmutable $issued ): string {
		global $wpdb;
		// A fee document without an invoice is its own root and has no predecessor.
		$root = 'fee' === $type && 0 === $original && 0 === $previous;
		if ( ! isset( self::PREFIX[ $type ] ) || '' === trim( $operation ) || strlen( $operation ) > 191 ||
			( ! $root && ( $original < 1 || $previous < 1 ) ) ) {
			throw new \DomainException( 'Ungültige Nummernanforderung.' );
		}
		$table = Database::numbers();
		$lock = 'kf_numbers_' . md5( DB_NAME . ':' . $table );
		if ( '0' !== (string) $wpdb->get_var( 'SELECT @@in_transaction' ) ) {
			throw new \RuntimeException( 'Nummernvergabe benötigt eine eigene Transaktion.' );
		}
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) ) ) {
			throw new \RuntimeException( 'Nummernvergabe belegt.' );
		}
		try {
			$existing = $wpdb->get_row( $wpdb->prepare(
				"SELECT * FROM $table WHERE operation_key = %s", $operation
			), ARRAY_A );
			if ( $wpdb->last_error ) {
				throw new \RuntimeException( 'Nummernreservierung nicht lesbar.' );
			}
			if ( $existing ) {
				if ( $type !== $existing['document_type'] || $original !== (int) $existing['original_document_id'] ||
					$previous !== (int) $existing['previous_document_id'] ) {
					throw new \DomainException( 'Vorgangsreferenz bereits anderweitig verwendet.' );
				}
				return $existing['document_number'];
			}
			$year = (int) $issued->setTimezone( wp_timezone() )->format( 'Y' );
			if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
				throw new \RuntimeException( 'Nummernvergabe nicht gestartet.' );
			}
			try {
				$last = $wpdb->get_var( $wpdb->prepare(
					"SELECT MAX(sequence_number) FROM $table WHERE document_type = %s AND issue_year = %d",
					$type, $year
				) );
				if ( $wpdb->last_error ) {
					throw new \RuntimeException( 'Nummernkreis nicht lesbar.' );
				}
				$sequence = (int) $last + 1;
				$number = sprintf( '%s-%04d-%04d', self::PREFIX[ $type ], $year, $sequence );
				$row = array(
					'document_type'        => $type,
					'issue_year'           => $year,
					'sequence_number'      => $sequence,
					'document_number'      => $number,
					'operation_key'        => $operation,
					'original_document_id' => $original,
					'previous_document_id' => $previous,
					'status'               => 'reserved',
					'created_at'           => gmdate( 'Y-m-d H:i:s' ),
					'created_by'           => get_current_user_id() ?: null,
				);
				if ( 1 !== $wpdb->insert( $table, $row ) || false === $wpdb->query( 'COMMIT' ) ) {
					throw new \RuntimeException( 'Reservierung mit derselben Vorgangsreferenz prüfen.' );
				}
				return $number;
			} catch ( \Throwable $error ) {
				$wpdb->query( 'ROLLBACK' );
				throw $error;
			}
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}
}
