<?php
namespace Krone\Finance;

if ( 'cli' !== PHP_SAPI || ! defined( 'ABSPATH' ) || 'local' !== wp_get_environment_type() || ! get_current_user_id() ) {
	exit( 1 );
}
global $wpdb;
$table = Database::invoice_selections();
$temporary = 'kf_test_' . bin2hex( random_bytes( 6 ) ) . '_selections';
$isolate = static function ( $sql ) use ( $table, $temporary ) {
	return str_replace( $table, $temporary, $sql );
};
$check = static function ( bool $ok, string $test ) {
	if ( ! $ok ) {
		throw new \RuntimeException( $test );
	}
	echo $test . " OK\n";
};
$reject = static function ( callable $call, string $test ) use ( $check ) {
	try {
		$call();
	} catch ( \RuntimeException $error ) {
		$check( true, $test );
		return;
	}
	throw new \RuntimeException( $test );
};
add_filter( 'query', $isolate, 9999 );
try {
	Database::install_invoice_selections( true );
	$first = array(
		'id' => 1, 'booking_id' => 7, 'document_type' => 'invoice', 'native_invoice_id' => 10,
		'invoice_number' => 'A', 'file_hash' => hash( 'sha256', 'first' ),
	);
	$second = array( 'id' => 2, 'file_hash' => hash( 'sha256', 'second' ), 'invoice_number' => 'B' ) + $first;
	$docs = array( $first, $second );
	$native = array( array( 'id' => 10, 'number' => 'B' ) );
	$context = InvoiceSelection::context( $docs, $native, array() );
	$check( ! $context['selected'] && array( 1, 2 ) === $context['choices'], 'No automatic selection' );
	$check( array( 1, 2 ) === InvoiceSelection::context( array( $first, array( 'id' => 2 ) + $first ), $native, array() )['choices'], 'Identical versions' );
	$distinct = array( $first, array( 'native_invoice_id' => 11 ) + $second );
	$check( ! InvoiceSelection::context( $distinct, $native, array() )['choices'], 'Different invoice IDs' );
	$reject( fn() => InvoiceSelection::save( 7, 9, 'test', $context ), 'Invalid document' );
	$reject( fn() => InvoiceSelection::save( 8, 2, 'test', $context ), 'Wrong booking' );
	$reject( fn() => InvoiceSelection::save( 7, 2, ' ', $context ), 'Empty reason' );
	InvoiceSelection::save( 7, 2, 'Test B', $context );
	$reject( fn() => InvoiceSelection::save( 7, 1, 'test', $context ), 'Stale submission' );
	$history = InvoiceSelection::history( 7 );
	$check( 1 === count( $history ) && 'Test B' === $history[0]['reason'] &&
		(int) $history[0]['user_id'] === get_current_user_id() && ! empty( $history[0]['created_at'] ), 'Audit fields' );
	$current = InvoiceSelection::context( array_reverse( $docs ), $native, $history );
	$check( 2 === $current['selected'], 'Decision applies regardless of order' );
	$reject( fn() => InvoiceSelection::save( 7, 2, 'test', $current ), 'Duplicate decision' );
	$check( ! InvoiceSelection::context( $docs, array(), $history )['selected'], 'Native change' );
	$more = array_merge( $docs, array( array( 'id' => 3 ) + $second ) );
	$check( ! InvoiceSelection::context( $more, $native, $history )['selected'], 'Additional version' );
	$docs[] = array( 'document_type' => 'correction', 'original_document_id' => 1 );
	$check( ! InvoiceSelection::context( $docs, $native, $history )['selected'], 'Foreign correction' );
	InvoiceSelection::save( 7, 1, 'Test A', $current );
	$history = InvoiceSelection::history( 7 );
	$check( 2 === count( $history ) && $history[0]['previous_id'] === $history[1]['id'] &&
		1 === InvoiceSelection::context( $docs, $native, $history )['selected'], 'Change preserves original decision' );
} finally {
	remove_filter( 'query', $isolate, 9999 );
}
