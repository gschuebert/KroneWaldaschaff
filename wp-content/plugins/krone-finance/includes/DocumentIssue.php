<?php
namespace Krone\Finance;

defined( 'ABSPATH' ) || exit;

final class DocumentIssue {
	/** Include earlier steps of a resumed issue, never documents from another operation. */
	public static function mail_ids( array $chain, int $last ): array {
		$ids = array();
		$operation = 0;
		foreach ( array_reverse( $chain ) as $doc ) {
			$id = (int) $doc['id'];
			if ( ! $operation && $id !== $last ) {
				continue;
			}
			$current = (int) ( json_decode( $doc['details'], true )['operation'] ?? 0 );
			if ( ! $current || ( $operation && $current !== $operation ) ) {
				break;
			}
			$operation = $current;
			// A replacement carries its cancellation as a second attachment.
			if ( in_array( $doc['document_type'], array( 'correction', 'replacement' ), true ) ||
				( 'cancellation' === $doc['document_type'] && $id === $last ) ) {
				$ids[] = $id;
			}
		}
		return array_reverse( $ids );
	}

	public static function pending( int $root ): ?array {
		global $wpdb;
		$table = Database::operations();
		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM $table WHERE original_id = %d AND completed_at IS NULL", $root
		), ARRAY_A );
		if ( $wpdb->last_error ) {
			throw new \RuntimeException( 'Vorgang nicht lesbar.' );
		}
		return $row;
	}

	/** An open fee root of one booking. Roots keep original_id 0 and use the booking as start_id. */
	public static function pending_fee( int $booking ): ?array {
		global $wpdb;
		$table = Database::operations();
		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM $table WHERE original_id = 0 AND start_id = %d AND completed_at IS NULL", $booking
		), ARRAY_A );
		if ( $wpdb->last_error ) {
			throw new \RuntimeException( 'Vorgang nicht lesbar.' );
		}
		return $row;
	}

	/** Recalculate under the same lock as the chain update. Resume only by explicit operation ID. */
	public static function run( int $root, int $resume, callable $calculate, bool $fee = false, int $booking = 0 ): int {
		global $wpdb;
		$table = Database::operations();
		$lock = 'kf_issue_' . md5( DB_NAME . ':' . $table . ':' . ( $booking ? 'fee:' . $booking : $root ) );
		if ( '0' !== (string) $wpdb->get_var( 'SELECT @@in_transaction' ) ||
			'1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,5)', $lock ) ) ) {
			throw new \RuntimeException( 'Vorgang belegt.' );
		}
		try {
			// A fee root has no invoice chain: the booking identifies the operation instead.
			$op = $booking ? self::pending_fee( $booking ) : self::pending( $root );
			if ( $resume !== (int) ( $op['id'] ?? 0 ) ) {
				throw new \DomainException( 'Vorgangsstand geändert. Bitte die Rechnungsdetails erneut öffnen.' );
			}
			$original = null;
			$previous = 0;
			if ( $booking ) {
				if ( ! $fee ) {
					throw new \DomainException( 'Vorgangsart des offenen Belegs prüfen.' );
				}
			} else {
				$original = Documents::find( array( 'id' => $root ) )[0] ?? null;
				if ( ! $original || 'invoice' !== $original['document_type'] ) {
					throw new \DomainException( 'Originalrechnung fehlt.' );
				}
				$chain = Documents::chain( $original );
				foreach ( $chain as $member ) {
					Archive::verified( $member );
				}
				$previous = (int) end( $chain )['id'];
				if ( $fee && ( 'cancellation' !== end( $chain )['document_type'] || Corrections::remaining( $chain ) ||
					Documents::fee_for( $previous ) ) ) {
					throw new \DomainException( 'Stornorechnung prüfen. Ein Gebührenbeleg kann nur einmal ausgestellt werden.' );
				}
			}
			if ( ! $op ) {
				$payload = $calculate();
				if ( $fee ) {
					DocumentPdf::fee_draft( ...$payload['drafts']['fee'] );
				} else {
					foreach ( $payload['drafts'] as $args ) {
						DocumentPdf::draft( ...$args );
					}
				}
				if ( $booking && ( empty( $payload['original']['booking_id'] ) || empty( $payload['original']['customer_id'] ) ||
					empty( $payload['original']['currency'] ) || Documents::fee_for_booking( $booking ) ) ) {
					throw new \DomainException( 'Gebührenbeleg nicht eindeutig zuordenbar.' );
				}
				$op = array(
					'original_id' => $booking ? 0 : $root, 'start_id' => $booking ?: $previous, 'previous_id' => $previous,
					'approved_by' => get_current_user_id(), 'approved_at' => current_time( 'mysql' ),
					'pending' => json_encode( $payload, JSON_THROW_ON_ERROR ), 'staged' => null,
				);
				if ( 1 !== $wpdb->insert( $table, $op ) ) {
					throw new \RuntimeException( 'Vorgang nicht gespeichert.' );
				}
				$op['id'] = $wpdb->insert_id;
			} elseif ( (int) $op['previous_id'] !== $previous ) {
				throw new \DomainException( 'Belegkette hat sich geändert. Bitte manuell prüfen.' );
			}
			$payload = json_decode( $op['pending'], true, 512, JSON_THROW_ON_ERROR );
			if ( $fee !== isset( $payload['drafts']['fee'] ) ) {
				throw new \DomainException( 'Dokumentart des offenen Vorgangs prüfen.' );
			}
			if ( $booking ) {
				$original = $payload['original'] ?? null;
				if ( ! is_array( $original ) ) {
					throw new \DomainException( 'Buchungsdaten des Belegs fehlen.' );
				}
			}
			foreach ( $payload['drafts'] as $type => [ $data, $lines ] ) {
				$key = 'issue:' . $op['id'] . ':' . $type;
				$where = array( 'id' => $op['id'], 'previous_id' => $op['previous_id'], 'completed_at' => null );
				if ( null === $op['staged'] ) {
					$resources = VikBooking::pdf_resources();
					$company = $resources['company'] . ( '' === $resources['issuer'] ? '' : "\n" . $resources['issuer'] );
					if ( $payload['company'] !== $company ) {
						throw new \DomainException( 'Ausstellerdaten haben sich geändert. Bitte vor der Fortsetzung prüfen.' );
					}
					$issued = new \DateTimeImmutable( $op['approved_at'], wp_timezone() );
					$result = DocumentPdf::issue( $data, $lines, $key, $root, (int) $op['previous_id'], $issued );
					$file = array(
						'reference' => $result['reference'], 'file_hash' => hash( 'sha256', $result['pdf'] ),
						'file_size' => strlen( $result['pdf'] ), 'bytes' => base64_encode( $result['pdf'] ),
						'storage_reference' => 'assigned/' . gmdate( 'Y/m/' ) . wp_generate_uuid4() . '/original.pdf',
					);
					$op['staged'] = json_encode( $file, JSON_THROW_ON_ERROR );
					if ( 1 !== $wpdb->update( $table, array( 'staged' => $op['staged'] ), $where + array( 'staged' => null ) ) ) {
						throw new \RuntimeException( 'PDF-Zwischenstand nicht gespeichert.' );
					}
				}
				$file = json_decode( $op['staged'], true, 512, JSON_THROW_ON_ERROR );
				Archive::publish( $file, base64_decode( $file['bytes'], true ) );
				if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
					throw new \RuntimeException( 'Archivierung nicht gestartet.' );
				}
				try {
					$id = Documents::store_issued( $original, $op, $data, $lines, $file, $key );
					unset( $payload['drafts'][ $type ] );
					$more = ! empty( $payload['drafts'] );
					$progress = array(
						'previous_id' => $id, 'staged' => null,
						'pending' => $more ? json_encode( $payload, JSON_THROW_ON_ERROR ) : null,
						'completed_at' => $more ? null : gmdate( 'Y-m-d H:i:s' ),
					);
					if ( 1 !== $wpdb->update( $table, $progress, $where ) || false === $wpdb->query( 'COMMIT' ) ) {
						throw new \RuntimeException( 'Archivierung nicht bestätigt.' );
					}
					$op = $progress + $op;
				} catch ( \Throwable $error ) {
					$wpdb->query( 'ROLLBACK' );
					throw $error;
				}
			}
			return (int) $op['previous_id'];
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}
}
