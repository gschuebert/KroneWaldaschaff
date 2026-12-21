<?php
namespace Krone\Finance;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type() ) {
	exit;
}
require_once __DIR__ . '/../includes/Corrections.php';

function chain_check( bool $ok, string $test ): void {
	if ( ! $ok ) {
		throw new \RuntimeException( $test );
	}
	echo $test . " OK\n";
}

global $wpdb;
Database::install_documents( true );
Database::install_lines( true );
try {
	$add = static function ( int $id, string $type, ?int $previous, array $items, int $root = 2 ) use ( $wpdb ): void {
		$doc = array(
			'id' => $id, 'document_key' => hash( 'sha256', "test-$id" ), 'booking_id' => 1,
			'document_type' => $type, 'invoice_number' => "TEST-$id",
			'previous_document_id' => $previous, 'original_document_id' => 'invoice' === $type ? null : $root,
			'currency' => 'EUR', 'storage_reference' => 'test', 'file_hash' => str_repeat( '0', 64 ),
			'file_size' => 0, 'archived_at' => gmdate( 'Y-m-d H:i:s' ), 'status' => 'archived', 'details' => '{}',
			'net_minor' => array_sum( array_column( $items, 2 ) ), 'tax_minor' => array_sum( array_column( $items, 3 ) ),
		);
		$doc['gross_minor'] = $doc['net_minor'] + $doc['tax_minor'];
		if ( 1 !== $wpdb->insert( Database::documents(), $doc ) ) {
			throw new \RuntimeException( 'Fixture document' );
		}
		foreach ( $items as $index => [ $ref, $rate, $net, $tax ] ) {
			$row = array(
				'id' => 10 * $id + $index, 'document_id' => $id, 'line_number' => $index + 1,
				'original_line_id' => $ref, 'room_number' => 1, 'description' => "Item $index",
				'net_minor' => $net, 'tax_rate' => $rate, 'tax_minor' => $tax, 'gross_minor' => $net + $tax,
				'currency' => 'EUR', 'source' => 'original_pdf', 'verification_status' => 'verified',
				'created_at' => gmdate( 'Y-m-d H:i:s' ),
			);
			if ( 1 !== $wpdb->insert( Database::lines(), $row ) ) {
				throw new \RuntimeException( 'Fixture position' );
			}
		}
	};
	$chain = static fn( $id ) => Documents::chain( Documents::find( array( 'id' => $id ) )[0] );
	$balance = static fn() => Corrections::remaining( $chain( 2 ) );
	$items = array( array( null, 7000, 16822, 1178 ), array( null, 7000, 3178, 222 ), array( null, 19000, 504, 96 ) );
	$add( 10, 'invoice', null, $items );
	$add( 11, 'correction', 10, array( array( 100, 7000, -16822, -1178 ),
		array( 101, 7000, -3178, -222 ), array( 102, 19000, -504, -96 ) ), 10 );
	chain_check( array() === Corrections::remaining( $chain( 10 ) ), 'Correction clears all positions' );
	if ( defined( 'VBO_SITE_PATH' ) && class_exists( DocumentPdf::class ) ) {
		// Isolate the E series just like the archive and its lines. Render only in memory.
		$numbers = Database::numbers();
		$temporary = static fn( $sql ) => str_replace( "CREATE TABLE $numbers (", "CREATE TEMPORARY TABLE $numbers (", $sql );
		add_filter( 'query', $temporary );
		try {
			Database::install_numbers();
		} finally {
			remove_filter( 'query', $temporary );
		}
		$issued = new \DateTimeImmutable( '2026-12-20 12:00', wp_timezone() );
		$prior = DocumentNumbers::reserve( 'correction', 'test-k', 10, 10, $issued );
		DocumentNumbers::link( 'test-k', $prior, 11 );
		$wpdb->update( Database::documents(), array( 'invoice_number' => $prior ), array( 'id' => 11 ) );
		$root = $chain( 10 )[0];
		$root['issued_at'] = '2026-12-19';
		$root['service_from'] = '2026-12-20';
		$root['service_to'] = '2026-12-22';
		$booking = array( 'stay' => '20.12.2026 bis 22.12.2026', 'total' => 22000, 'cancelled' => false, 'lines' => DocumentLines::read( 10 ) );
		$preview = Corrections::preview( array(), $booking, 'followup' );
		$drafts = DocumentPdf::preview_data( $root, $booking, $preview, 'followup', 'Test', 'Testbetrieb' );
		chain_check( array( 'replacement' ) === array_keys( $drafts ) && $prior === $drafts['replacement'][0]['previous'], 'Only E refers to K' );
		$args = array_merge( $drafts['replacement'], array( 'test-e', 10, 11, $issued ) );
		$pdf = DocumentPdf::issue( ...$args );
		chain_check( 'E-2026-0001' === $pdf['reference'] && str_starts_with( $pdf['pdf'], '%PDF' ), 'Standalone E PDF' );
		chain_check( $pdf['reference'] === DocumentPdf::issue( ...$args )['reference'] &&
			2 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM $numbers" ), 'Replay without second E or S' );
		$wpdb->query( "DROP TEMPORARY TABLE $numbers" );
	}
	$add( 12, 'replacement', 11, $items, 10 );
	$restored = Corrections::remaining( $chain( 10 ) );
	chain_check( 22000 === DocumentLines::totals( $restored )['gross'] && 120 === $restored[0]['line_id'], 'Replacement after full correction' );
	$add( 13, 'replacement', 12, $items, 10 );
	try {
		Corrections::remaining( $chain( 10 ) );
		chain_check( false, 'Duplicate replacement accepted' );
	} catch ( \DomainException $error ) {
		chain_check( true, 'Duplicate replacement rejected' );
	}
	$add( 1, 'invoice', null, $items );
	$add( 2, 'invoice', 1, $items );
	$add( 3, 'correction', 2, array( array( 21, 7000, -3178, -222 ) ) );
	chain_check( 1 === count( $chain( 1 ) ) && 2 === count( $chain( 3 ) ), 'Prior PDF excluded' );
	chain_check( 18600 === DocumentLines::totals( $balance() )['gross'], 'First correction' );
	try {
		Corrections::preview( $balance(), array(), 'partial', array( 21 ) );
		chain_check( false, 'Repeated selection' );
	} catch ( \DomainException $error ) {
		chain_check( true, 'Removed position unavailable' );
	}
	$add( 4, 'correction', 3, array( array( 22, 19000, -504, -96 ) ) );
	chain_check( -18000 === Corrections::preview( $balance(), array(), 'cancel' )['correction'], 'Cancel remaining amount only' );
	$add( 5, 'cancellation', 4, array( array( 20, 7000, -16822, -1178 ) ) );
	chain_check( array() === $balance(), 'Cancelled balance' );
	$add( 6, 'replacement', 5, array( array( null, 7000, 10000, 700 ) ) );
	$add( 7, 'correction', 6, array( array( 60, 7000, -1000, -70 ) ) );
	chain_check( 9630 === DocumentLines::totals( $balance() )['gross'] && 6 === count( $chain( 7 ) ), 'Replacement and partial reduction' );
	$add( 8, 'correction', 7, array( array( 60, 7000, -10000, -700 ) ) );
	try {
		$balance();
		chain_check( false, 'Negative balance accepted' );
	} catch ( \DomainException $error ) {
		chain_check( true, 'Excess correction rejected' );
	}
	$add( 9, 'correction', 6, array( array( 60, 7000, -100, -7 ) ) );
	try {
		$chain( 2 );
		chain_check( false, 'Branch accepted' );
	} catch ( \DomainException $error ) {
		chain_check( true, 'Conflicting predecessor rejected' );
	}
} finally {
	$wpdb->query( 'DROP TEMPORARY TABLE ' . Database::lines() );
	$wpdb->query( 'DROP TEMPORARY TABLE ' . Database::documents() );
}
