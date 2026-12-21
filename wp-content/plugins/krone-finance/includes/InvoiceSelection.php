<?php
namespace Krone\Finance;

defined( 'ABSPATH' ) || exit;

final class InvoiceSelection {
	public static function originals( array $docs ): array {
		return array_column( array_filter( $docs, static fn( $doc ) => 'invoice' === $doc['document_type'] ), null, 'id' );
	}

	public static function history( int $booking ): array {
		global $wpdb;
		$table = Database::invoice_selections();
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE booking_id = %d ORDER BY id DESC", $booking ), ARRAY_A );
		if ( $wpdb->last_error ) {
			throw new \RuntimeException( 'Zuordnungen nicht verfügbar.' );
		}
		return $rows;
	}

	/** An additional original or a changed native invoice invalidates the previous choice. */
	public static function context( array $docs, array $native, array $history ): array {
		$roots = self::originals( $docs );
		ksort( $roots );
		$versions = array();
		foreach ( $roots as $id => $doc ) {
			$versions[ $id ] = array( $doc['booking_id'], $doc['native_invoice_id'], $doc['invoice_number'], $doc['file_hash'] );
		}
		$numbers = array_column( $native, 'number', 'id' );
		ksort( $numbers );
		$snapshot = hash( 'sha256', wp_json_encode( array( $versions, $numbers ) ) );
		$latest = $history[0] ?? null;
		$previous = (int) ( $latest['id'] ?? 0 );
		$selected = $latest && $snapshot === $latest['snapshot'] ? (int) $latest['document_id'] : null;
		$ids = array_unique( array_column( $roots, 'native_invoice_id' ) );
		$eligible = count( $roots ) > 1 && 1 === count( $ids ) && ! empty( $ids[0] ) &&
			1 === count( array_unique( array_column( $roots, 'booking_id' ) ) );
		$choices = $eligible ? array_keys( $roots ) : array();
		foreach ( $docs as $doc ) {
			if ( 'invoice' !== $doc['document_type'] ) {
				// Never hide corrections belonging to a different original.
				$choices = array_values( array_intersect( $choices, array( (int) $doc['original_document_id'] ) ) );
			}
		}
		if ( ! in_array( $selected, $choices, true ) ) {
			$selected = null;
		}
		return compact( 'roots', 'numbers', 'snapshot', 'previous', 'selected', 'choices' );
	}

	public static function comparison( int $booking ): array {
		$docs = Documents::find( array( 'booking_id' => $booking ) );
		$history = self::history( $booking );
		$context = self::context( $docs, VikBooking::invoices( $booking ), $history );
		$fields = array();
		$valid = array();
		foreach ( $context['roots'] as $id => $doc ) {
			$lines = DocumentLines::read( $id );
			try {
				Archive::verified( $doc );
				$valid[ $id ] = true;
			} catch ( \RuntimeException $error ) {
				$valid[ $id ] = false;
			}
			if ( ! $valid[ $id ] || 'Original geprüft' !== DocumentLines::status( $doc, $lines ) ) {
				$context['choices'] = array();
				$context['selected'] = null;
			}
			foreach ( array( 'invoice_number', 'native_invoice_id', 'issued_at', 'service_from', 'service_to', 'currency', 'net_minor', 'tax_minor', 'gross_minor' ) as $field ) {
				$fields[ $field ][ $id ] = 'issued_at' === $field && $doc[ $field ] ? substr( $doc[ $field ], 0, 10 ) : $doc[ $field ];
			}
			foreach ( $lines as $index => $line ) {
				$fields[ 'line_' . ( $index + 1 ) ][ $id ] = array_intersect_key( $line, array_flip( array( 'room', 'label', 'rate', 'net', 'tax', 'gross' ) ) );
			}
		}
		$differences = array();
		foreach ( $fields as $field => $values ) {
			$differences[ $field ] = count( $values ) !== count( $context['roots'] ) || count( array_unique( array_map( 'serialize', $values ) ) ) > 1;
		}
		return $context + compact( 'fields', 'differences', 'valid', 'history' );
	}

	public static function save( int $booking, int $document, string $reason, array $context ): void {
		global $wpdb;
		$user = get_current_user_id();
		if ( ! $user || ! trim( $reason ) || ! in_array( $document, $context['choices'], true ) ||
			(int) $context['roots'][ $document ]['booking_id'] !== $booking || $context['selected'] === $document ) {
			throw new \RuntimeException( 'Bitte eine andere gültige Fassung wählen und die Entscheidung begründen.' );
		}
		$old = $wpdb->suppress_errors();
		try {
			$result = $wpdb->insert( Database::invoice_selections(), array(
				'booking_id' => $booking, 'document_id' => $document, 'previous_id' => $context['previous'],
				'compared_ids' => wp_json_encode( array_keys( $context['roots'] ) ), 'snapshot' => $context['snapshot'],
				'reason' => trim( $reason ), 'user_id' => $user, 'created_at' => gmdate( 'Y-m-d H:i:s' ),
			) );
		} finally {
			$wpdb->suppress_errors( $old );
		}
		if ( 1 !== $result ) {
			throw new \RuntimeException( 'Zuordnung nicht gespeichert. Bitte den Vergleich erneut öffnen.' );
		}
	}
}
