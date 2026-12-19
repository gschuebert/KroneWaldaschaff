<?php
namespace Krone\Finance;

defined( 'ABSPATH' ) || exit;

final class Documents {
	public static function original_totals( array $doc, array $sum ): void {
		global $wpdb;
		$info = json_decode( $doc['details'], true, 512, JSON_THROW_ON_ERROR );
		$info['positions'] = array( 'source' => 'original_pdf', 'verified_at' => gmdate( 'Y-m-d H:i:s' ) );
		$empty = array( 'net_minor' => null, 'tax_minor' => null, 'gross_minor' => null, 'currency' => null );
		$fields = array(
			'net_minor' => $sum['net'], 'tax_minor' => $sum['tax'], 'gross_minor' => $sum['gross'],
			'currency' => 'EUR', 'details' => wp_json_encode( $info ),
		);
		$where = array( 'id' => $doc['id'], 'file_hash' => $doc['file_hash'], 'details' => $doc['details'], 'document_type' => 'invoice' );
		if ( 1 !== $wpdb->update( Database::documents(), $fields, $where + $empty ) ) {
			throw new \RuntimeException( 'Dokumentensummen wurden nicht übernommen.' );
		}
	}

	public static function store( string $file, ?array $invoice, ?int $history = null, array $lines = array() ): int {
		global $wpdb;
		$bytes = Archive::pdf( $file );
		$hash  = hash( 'sha256', $bytes );
		$table = Database::documents();
		$key   = hash( 'sha256', ( $invoice['id'] ?? 'legacy' ) . ':' . $hash );
		$lock  = 'kf_' . substr( $key, 0, 60 );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) ) ) {
			throw new \RuntimeException( 'Archivierung belegt.' );
		}
		try {
			$found = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE document_key = %s", $key ), ARRAY_A );
			if ( $wpdb->last_error ) {
				throw new \RuntimeException( 'Archiv nicht lesbar.' );
			}
			if ( $found ) {
				Archive::verified( $found );
				if ( $invoice && ( $found['invoice_number'] !== $invoice['number'] || (int) $found['booking_id'] !== (int) $invoice['idorder'] ) ) {
					throw new \RuntimeException( 'Widersprüchliche Rechnungsreferenz.' );
				}
				return (int) $found['id'];
			}
			$previous = $invoice ? $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $table WHERE native_invoice_id = %d ORDER BY id DESC LIMIT 1", $invoice['id'] ) ) : null;
			if ( $wpdb->last_error ) {
				throw new \RuntimeException( 'Dokumentenzuordnung nicht verfügbar.' );
			}
			$document = array(
				'document_key'      => $key,
				'booking_id'        => $invoice['idorder'] ?? null,
				'customer_id'       => $invoice['idcustomer'] ?? null,
				'native_invoice_id' => $invoice['id'] ?? null,
				'document_type'     => $invoice ? 'invoice' : 'legacy',
				'invoice_number'    => $invoice['number'] ?? null,
				'booking_source'    => $invoice['channel'] ?? null,
				'storage_reference' => ( $invoice ? 'assigned/' : 'unassigned/' ) . gmdate( 'Y/m/' ) . wp_generate_uuid4() . '/original.pdf',
				'file_hash'         => $hash,
				'file_size'         => strlen( $bytes ),
				'archived_at'       => gmdate( 'Y-m-d H:i:s' ),
				'created_by'        => get_current_user_id() ?: null,
				'status'            => ! $invoice ? 'unassigned' : ( $previous ? 'review' : 'archived' ),
				'details'           => wp_json_encode( array(
					'history_id' => $history,
					'native_date' => $invoice['for_date'] ?? null,
					'native_created' => $invoice['created_on'] ?? null,
					'source_file' => hash( 'sha256', basename( $file ) ),
					'prior_copy' => $previous,
				) ),
			);
			Archive::write( $document, $bytes );
			if ( ! $wpdb->insert( $table, $document ) ) {
				error_log( 'Krone Finance: Archivkopie ohne Datenbankeintrag ' . $document['storage_reference'] );
				throw new \RuntimeException( 'Dokument konnte nicht registriert werden.' );
			}
			$document['id'] = (int) $wpdb->insert_id;
			if ( $lines ) {
				DocumentLines::save( $document, $lines );
			}
			return $document['id'];
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	public static function find( array $filters, int $offset = 0 ): array {
		global $wpdb;
		$table = Database::documents();
		$where = array( '1=1' );
		foreach ( array( 'id', 'booking_id', 'customer_id', 'document_type', 'booking_source', 'invoice_number' ) as $column ) {
			if ( isset( $filters[ $column ] ) && '' !== $filters[ $column ] ) {
				$where[] = $wpdb->prepare( "$column = %s", $filters[ $column ] );
			}
		}
		foreach ( array( 'from' => '>=', 'to' => '<=' ) as $field => $operator ) {
			if ( ! empty( $filters[ $field ] ) ) {
				$where[] = $wpdb->prepare( "DATE(archived_at) $operator %s", $filters[ $field ] );
			}
		}
		$sql = "SELECT * FROM $table WHERE " . implode( ' AND ', $where ) . ' ORDER BY id DESC';
		if ( empty( $filters['booking_id'] ) || $offset ) {
			$sql .= $wpdb->prepare( ' LIMIT 26 OFFSET %d', $offset );
		}
		$rows = $wpdb->get_results( $sql, ARRAY_A );
		if ( $wpdb->last_error ) {
			throw new \RuntimeException( 'Archiv nicht verfügbar.' );
		}
		return $rows;
	}
}
