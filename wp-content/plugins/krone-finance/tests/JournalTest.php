<?php
namespace Krone\Finance;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type() ) {
	exit;
}

global $wpdb;
function verify( bool $condition, string $test ): void {
	if ( ! $condition ) {
		throw new \RuntimeException( $test );
	}
	echo $test . " OK\n";
}

// A connection-local temporary table shadows the real journal for this test.
$table = Database::table();
$temporary = static function ( $sql ) use ( $table ) {
	return str_replace( "CREATE TABLE IF NOT EXISTS $table (", "CREATE TEMPORARY TABLE $table (", $sql );
};
add_filter( 'query', $temporary );
try {
	Database::install();
} finally {
	remove_filter( 'query', $temporary );
}
try {
	verify( ! Journal::read(), 'Empty temporary journal' );
	$row = array(
		'id' => 100, 'idorder' => 1, 'type' => 'P0', 'dt' => '2026-01-01 10:00:00',
		'total' => '330.00', 'totpaid' => '330.00', 'previous_total' => '330.00',
		'previous_paid' => '0.00', 'previous_id' => 99, 'chcurrency' => 'EUR',
		'data' => '{"amount_paid":330,"payment_intent":"pi_test","driver":"stripe.php","excluded":"private"}',
	);
	$entry = Events::entry( $row, true );
	verify( 33000 === $entry['amount_minor'] && null === $entry['user_id'] && ! str_contains( $entry['details'], 'private' ), 'Historical payment' );
	verify( Journal::save( $entry ) && ! Journal::save( $entry ), 'Replay' );
	$row['id']++;
	$row['type'] = 'PN';
	Journal::save( Events::entry( $row, false ) );
	$events = Journal::read( 1 );
	verify( 2 === count( $events ) && $events[0]['repeated_id'] === $events[1]['id'], 'Repeated payment reference' );
	$row['type'] = 'RF';
	$row['data'] = '{"amount_paid":170}';
	$refund = Events::entry( $row, true );
	verify( 'review' === $refund['status'] && null === $refund['parent_event_id'], 'Unassigned refund' );
	$row['type'] = 'RU';
	verify( 'review' === Events::entry( $row, true )['status'], 'Manual adjustment' );
	$row['type'] = 'P0';
	$row['data'] = '{"amount_paid":330,"payment_intent":"seti_test"}';
	verify( null === Events::entry( $row, true )['amount_minor'], 'SetupIntent' );
	$row['data'] = '{"amount_paid":330,"status":"failed"}';
	verify( null === Events::entry( $row, true )['amount_minor'], 'Failed payment' );
	$row['type'] = 'MW';
	$row['previous_id'] = $row['previous_total'] = $row['previous_paid'] = null;
	verify( 'review' === Events::entry( $row, true )['status'], 'Missing predecessor' );
	$live = Events::entry( $row, false, array( 'id' => 1, 'total' => '350.00' ) );
	verify( 35000 === $live['previous_total'], 'Previous booking' );
	verify( ! Journal::read( 2 ), 'Booking isolation' );
} finally {
	$wpdb->query( "DROP TEMPORARY TABLE $table" );
}
