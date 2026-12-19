<?php
namespace Krone\Finance;

defined( 'ABSPATH' ) || exit;

final class Journal {
	/** Link only an unambiguous historical invoice event. Never rewrite the journal. */
	public static function invoice_history( array $invoice ): ?int {
		$ids = array();
		foreach ( self::read( (int) $invoice['idorder'] ) as $entry ) {
			$info = json_decode( $entry['details'], true );
			if ( 'BI' === $entry['event_type'] && ( $info['invoice'] ?? null ) === $invoice['number'] ) {
				$ids[] = (int) $entry['history_id'];
			}
		}
		return 1 === count( $ids ) ? $ids[0] : null;
	}

	/** A unique index arbitrates concurrent deliveries. Never overwrite an event. */
	public static function save( array $entry ): bool {
		global $wpdb;
		$table = Database::table();
		$existing = $wpdb->prepare( "SELECT id FROM $table WHERE event_key = %s AND booking_id = %d AND history_id = %d", $entry['event_key'], $entry['booking_id'], $entry['history_id'] );
		if ( $wpdb->get_var( $existing ) ) {
			return false;
		}
		$suppressed = $wpdb->suppress_errors();
		try {
			if ( false !== $wpdb->insert( $table, $entry ) ) {
				return true;
			}
			if ( $wpdb->get_var( $existing ) ) {
				return false;
			}
			throw new \RuntimeException( 'Finanzereignis konnte nicht gespeichert werden.' );
		} finally {
			$wpdb->suppress_errors( $suppressed );
		}
	}

	public static function read( int $booking = 0, int $offset = 0 ): array {
		global $wpdb;
		$table = Database::table();
		$where = $booking ? $wpdb->prepare( 'WHERE j.booking_id = %d', $booking ) : '';
		$limit = $booking ? '' : $wpdb->prepare( 'LIMIT 26 OFFSET %d', $offset );
		// Different history IDs can represent the same payment. Keep both observations.
		$rows = $wpdb->get_results(
			"SELECT j.*, CASE WHEN j.event_type IN ('P0','PN') THEN
				(SELECT MIN(p.id) FROM $table p WHERE p.transaction_reference = j.transaction_reference
				 AND p.event_type IN ('P0','PN') AND p.id < j.id) END AS repeated_id
			FROM $table j $where ORDER BY j.occurred_at DESC, j.history_id DESC $limit",
			ARRAY_A
		);
		if ( $wpdb->last_error ) {
			throw new \RuntimeException( 'Finanzjournal nicht verfügbar.' );
		}
		return $rows;
	}
}
