<?php
namespace Krone\Finance;

defined( 'ABSPATH' ) || exit;

final class Documents {
	public const TYPES = array(
		'invoice'      => 'Originalrechnung',
		'correction'   => 'Rechnungskorrektur',
		'cancellation' => 'Stornorechnung',
		'replacement'  => 'Ersatzrechnung',
		'fee'          => 'Gebührenbeleg',
	);

	public static function fee_for( int $cancellation ): ?array {
		global $wpdb;
		$table = Database::documents();
		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT id, invoice_number FROM $table WHERE document_type = 'fee' AND previous_document_id = %d", $cancellation
		), ARRAY_A );
		if ( $wpdb->last_error ) {
			throw new \RuntimeException( 'Gebührenbeleg nicht prüfbar.' );
		}
		return $row;
	}

	/** One fee document per booking when no invoice exists. */
	public static function fee_for_booking( int $booking ): ?array {
		global $wpdb;
		$table = Database::documents();
		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT id, invoice_number FROM $table WHERE document_type = 'fee' AND booking_id = %d AND original_document_id IS NULL",
			$booking
		), ARRAY_A );
		if ( $wpdb->last_error ) {
			throw new \RuntimeException( 'Gebührenbeleg nicht prüfbar.' );
		}
		return $row;
	}

	/** Only explicit correction links belong here. A prior PDF version is not a correction. */
	public static function chain( array $doc ): array {
		global $wpdb;
		$root = (int) ( $doc['original_document_id'] ?? $doc['id'] );
		$table = Database::documents();
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM $table WHERE id = %d OR (original_document_id = %d AND document_type IN ('correction','cancellation','replacement')) ORDER BY id",
			$root, $root
		), ARRAY_A );
		if ( $wpdb->last_error || ! $rows || 'invoice' !== $rows[0]['document_type'] || (int) $rows[0]['id'] !== $root ) {
			throw new \DomainException( 'Ursprungsrechnung nicht eindeutig.' );
		}
		$previous = $root;
		foreach ( $rows as $index => $row ) {
			if ( $row['booking_id'] !== $doc['booking_id'] || $row['currency'] !== $doc['currency'] ||
				( $index && (int) $row['previous_document_id'] !== $previous ) ) {
				throw new \DomainException( 'Dokumentenbezüge widersprüchlich.' );
			}
			$previous = (int) $row['id'];
		}
		return $rows;
	}

	/** File already verified. Insert together with positions, number and operation progress. */
	public static function store_issued( array $original, array $op, array $data, array $lines, array $file, string $key ): int {
		global $wpdb;
		$fee = 'fee' === $data['type'];
		// A fee root has no invoice: both chain references stay empty.
		$root = $fee && empty( $original['id'] );
		$details = array( 'operation' => (int) $op['id'] );
		if ( $fee ) {
			$details['fee'] = $lines;
			$details['paid'] = $data['paid'];
			$details['decision'] = array(
				'type'     => (string) ( $data['decision']['type'] ?? ( $lines['tax'] ?? '' ) ),
				'reason'   => (string) ( $data['decision']['reason'] ?? '' ),
				'snapshot' => $lines['tax'] ?? null,
				'source'   => (string) ( $lines['source'] ?? 'snapshot' ),
				'origin'   => isset( $lines['origin'] ) ? (string) $lines['origin'] : null,
				'reported' => isset( $lines['reported'] ) ? (string) $lines['reported'] : null,
				'by'       => (int) $op['approved_by'],
				'at'       => $op['approved_at'],
			);
		} else {
			$details['reason'] = $data['reason'];
		}
		if ( isset( $data['periods'] ) ) {
			$details['periods'] = $data['periods'];
			$dates = $data['periods']['stay'];
		} else {
			// Replacement invoices and previously approved drafts carry a formatted stay.
			$dates = array_map( static fn( $day ) => \DateTimeImmutable::createFromFormat( '!d.m.Y', $day )->format( 'Y-m-d' ), explode( ' bis ', $data['stay'] ) );
		}
		$row = array(
			'document_key' => hash( 'sha256', $key ), 'document_type' => $data['type'],
			'invoice_number' => $file['reference'], 'original_document_id' => $root ? null : $original['id'],
			'previous_document_id' => $root ? null : $op['previous_id'], 'booking_id' => $original['booking_id'],
			'customer_id' => $original['customer_id'], 'booking_source' => $original['booking_source'],
			'issued_at' => $op['approved_at'], 'service_from' => $dates[0] ?? null, 'service_to' => $dates[1] ?? null,
			'currency' => $original['currency'], 'storage_reference' => $file['storage_reference'],
			'file_hash' => $file['file_hash'], 'file_size' => $file['file_size'], 'status' => 'archived',
			'archived_at' => gmdate( 'Y-m-d H:i:s' ), 'created_by' => $op['approved_by'],
			'details' => wp_json_encode( $details ),
		);
		if ( $fee ) {
			// Non-taxable damages have no VAT breakdown.
			$row['gross_minor'] = $lines['total'];
		} else {
			foreach ( array( 'net', 'tax', 'gross' ) as $field ) {
				$row[ $field . '_minor' ] = array_sum( array_column( $lines, $field ) );
			}
		}
		if ( 1 !== $wpdb->insert( Database::documents(), $row ) ) {
			throw new \RuntimeException( 'Archivbeleg konnte nicht gespeichert werden.' );
		}
		$id = (int) $wpdb->insert_id;
		if ( ! $fee ) {
			DocumentLines::save_issued( $id, $lines );
		}
		DocumentNumbers::link( $key, $file['reference'], $id );
		if ( ! $root ) {
			Corrections::remaining( self::chain( $original ) );
		}
		return $id;
	}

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
			$previous = $invoice ? $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $table WHERE native_invoice_id = %d AND booking_id = %d AND document_type = 'invoice' ORDER BY id DESC LIMIT 1", $invoice['id'], $invoice['idorder'] ) ) : null;
			if ( $wpdb->last_error ) {
				throw new \RuntimeException( 'Dokumentenzuordnung nicht verfügbar.' );
			}
			$document = array(
				'document_key'      => $key,
				'booking_id'        => $invoice['idorder'] ?? null,
				'customer_id'       => $invoice['idcustomer'] ?? null,
				'native_invoice_id' => $invoice['id'] ?? null,
				'previous_document_id' => $previous,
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
			if ( $invoice && ! $lines ) {
				$document += PdfVerification::verify( $document, array() )[2] ?? array();
			}
			if ( ! $wpdb->insert( $table, $document ) ) {
				error_log( 'Krone Finance: Archivkopie ohne Datenbankeintrag ' . $document['storage_reference'] );
				throw new \RuntimeException( 'Dokument konnte nicht registriert werden.' );
			}
			$document['id'] = (int) $wpdb->insert_id;
			if ( $lines && DocumentLines::save( $document, $lines ) ) {
				self::verify_positions( $document );
			}
			return $document['id'];
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	/** Keep the archive and pending positions even when confirmation fails. */
	private static function verify_positions( array $doc ): void {
		global $wpdb;
		$lines = DocumentLines::read( $doc['id'] );
		$result = PdfVerification::verify( $doc, $lines );
		list( $status, $reason ) = $result;
		$info = json_decode( $doc['details'], true, 512, JSON_THROW_ON_ERROR );
		$info['pdf_check'] = array(
			'method' => 'smalot/pdfparser', 'checked_at' => gmdate( 'Y-m-d H:i:s' ),
			'status' => $status, 'reason' => $reason,
		);
		$fields = array( 'details' => wp_json_encode( $info ) );
		if ( 'mismatch' !== $status ) {
			$fields += $result[2] ?? array();
		}
		if ( 'verified' === $status ) {
			$fields['currency'] = 'EUR';
			foreach ( DocumentLines::totals( $lines ) as $key => $value ) {
				$fields[ $key . '_minor' ] = $value;
			}
		}
		$where = array(
			'id' => $doc['id'], 'details' => $doc['details'], 'file_hash' => $doc['file_hash'],
			'net_minor' => null, 'tax_minor' => null, 'gross_minor' => null, 'currency' => null,
		);
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			throw new \RuntimeException( 'Transaktion nicht verfügbar.' );
		}
		try {
			if ( 1 !== $wpdb->update( Database::documents(), $fields, $where ) ) {
				throw new \RuntimeException( 'Prüfnachweis konnte nicht gespeichert werden.' );
			}
			if ( 'pending' !== $status ) {
				DocumentLines::update_pending( $doc['id'], $lines, $status );
			}
			if ( false === $wpdb->query( 'COMMIT' ) ) {
				throw new \RuntimeException( 'Bestätigung fehlgeschlagen.' );
			}
		} catch ( \Throwable $error ) {
			$wpdb->query( 'ROLLBACK' );
			throw $error;
		}
	}

	public static function next_version( array $doc ): ?int {
		global $wpdb;
		if ( 'invoice' !== $doc['document_type'] || empty( $doc['native_invoice_id'] ) ) {
			return null;
		}
		$table = Database::documents();
		$id = $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM $table WHERE previous_document_id = %d AND native_invoice_id = %d AND booking_id = %d AND document_type = 'invoice' ORDER BY id LIMIT 1",
			$doc['id'], $doc['native_invoice_id'], $doc['booking_id']
		) );
		return $wpdb->last_error ? null : (int) $id;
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
