<?php
namespace Krone\Finance;

if ( 'cli' !== PHP_SAPI || ! defined( 'ABSPATH' ) || 'local' !== wp_get_environment_type() ) {
	exit;
}

require_once __DIR__ . '/../vendor/autoload.php';

function issue_check( bool $ok, string $test ): void {
	if ( ! $ok ) {
		throw new \RuntimeException( $test );
	}
	echo $test . " OK\n";
}

global $wpdb;
$chain = array(
	array( 'id' => 1, 'details' => '{}', 'document_type' => 'invoice' ),
	array( 'id' => 2, 'details' => '{"operation":1}', 'document_type' => 'correction' ),
	array( 'id' => 3, 'details' => '{"operation":2}', 'document_type' => 'correction' ),
	array( 'id' => 4, 'details' => '{"operation":2}', 'document_type' => 'replacement' ),
);
issue_check( array( 3, 4 ) === DocumentIssue::mail_ids( $chain, 4 ), 'Resumed pair excludes older correction' );
issue_check( array( 2 ) === DocumentIssue::mail_ids( $chain, 2 ), 'Only confirmed operation' );
issue_check( array() === DocumentIssue::mail_ids( $chain, 1 ), 'No original invoice mail' );
$chain[2]['document_type'] = 'cancellation';
issue_check( array( 4 ) === DocumentIssue::mail_ids( $chain, 4 ), 'No cancellation mail' );
issue_check( array( 3 ) === DocumentIssue::mail_ids( array_slice( $chain, 0, 3 ), 3 ), 'Standalone cancellation mail' );
unset( $chain );
$prefix = $wpdb->prefix;
$source = Database::numbers();
$parser = new \Smalot\PdfParser\Parser();
$issued = new \DateTimeImmutable( '2026-12-20 12:00', wp_timezone() );
$base = array(
	'date' => '01.01.2000', 'reference' => 'Entwurf K', 'previous' => 'Entwurf S',
	'recipient' => 'Erika Beispiel', 'original' => 'TEST-057/WEB', 'original_date' => '18.12.2026',
	'stay' => '14.12.2026 bis 18.12.2026', 'reason' => 'Isolierter Test', 'original_gross' => 11300,
);
$room = array( 'room' => 1, 'label' => 'Übernachtung', 'rate' => 7000, 'net' => 10000, 'tax' => 700, 'gross' => 10700 );
$credit = array( 'room' => 1, 'label' => 'Getränke', 'rate' => 19000, 'net' => -504, 'tax' => -96, 'gross' => -600 );
$reversal = array( 'net' => -10000, 'tax' => -700, 'gross' => -10700 ) + $room;
$reject = static function ( callable $call, string $label ) {
	try {
		$call();
		issue_check( false, $label );
	} catch ( \DomainException $error ) {
		issue_check( true, $label );
	}
};
try {
	$wpdb->prefix = 'kf_issue_' . bin2hex( random_bytes( 5 ) ) . '_';
	$table = Database::numbers();
	issue_check( false !== $wpdb->query( "CREATE TEMPORARY TABLE $table LIKE $source" ), 'Temporary number series' );
	$replacement = array( 'type' => 'replacement', 'before' => 0 ) + $base;
	$reject( static fn() => DocumentPdf::issue( $replacement, array( $room ), 'e', 1, 1, $issued ), 'Missing cancellation' );
	$cases = array(
		'correction'   => array( 'K', 11300, 1, array( $credit ), '-6,00' ),
		'cancellation' => array( 'S', 10700, 2, array( $reversal ), '-107,00' ),
		'replacement'  => array( 'E', 0, 3, array( $room ), '107,00' ),
	);
	foreach ( $cases as $type => [ $series, $before, $previous, $lines, $amount ] ) {
		$data = compact( 'type', 'before' ) + $base;
		$args = array( $data, $lines, $series, 1, $previous, $issued );
		if ( 'K' === $series ) {
			$reject( static fn() => DocumentPdf::issue( $data, array( array( 'tax' => 0 ) + $credit ), 'bad', 1, 1, $issued ), 'Invalid cents before reservation' );
			DocumentNumbers::reserve( $type, $series, 1, 1, $issued );
		}
		$result = DocumentPdf::issue( ...$args );
		$number = "$series-2026-0001";
		issue_check( $result['reference'] === $number && DocumentPdf::issue( ...$args )['reference'] === $number, "$type repeat" );
		$parsed = $parser->parseContent( $result['pdf'] );
		$text = $parsed->getText();
		issue_check( ! str_contains( strtolower( $text ), 'entwurf' ) && ! str_contains( $text, 'Kein gültiger Rechnungsbeleg' ), "$type final" );
		foreach ( array( $number, 'TEST-057/WEB', '20.12.2026', $amount, Documents::TYPES[ $type ] ) as $value ) {
			issue_check( str_contains( $text, $value ), "$type $value" );
		}
		if ( $previous > 1 ) {
			issue_check( str_contains( $text, $prior_number ), "$type predecessor" );
		}
		// Simulate the future archive link only in the connection-local table.
		DocumentNumbers::link( $series, $number, $previous + 1 );
		issue_check( $number === DocumentNumbers::predecessor( 1, $previous + 1, 'correction' ), 'Linked number' );
		$prior_number = $number;
		if ( 'K' === $series ) {
			$reject( static fn() => DocumentPdf::issue( $replacement, array( $room ), 'e', 1, 2, $issued ), 'Wrong predecessor type' );
		}
	}
	$reject( static fn() => DocumentPdf::issue( $replacement, array( $room ), 'e', 9, 3, $issued ), 'Wrong original' );
	issue_check( 3 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table" ), 'Exactly three reservations' );
	$fee_data = array( 'type' => 'fee', 'previous' => 'S-2026-0001', 'paid' => 33000, 'currency' => 'EUR' ) + $base;
	$details = array(
		'booking' => 12345, 'date' => '2026-12-14', 'no_show' => false, 'tax' => 'damages', 'percent' => '80',
		'lines' => array( array( 'room' => 1, 'night' => 11000, 'breakfast' => 1000, 'base' => 10000, 'fee' => 8000 ) ),
		'total' => 8000,
	);
	$reject( static fn() => DocumentPdf::issue( $fee_data, $details, 'G', 1, 2, $issued ), 'Fee requires cancellation' );
	$reject( static fn() => DocumentPdf::issue( $fee_data, array( 'tax' => null ) + $details, 'G', 1, 3, $issued ), 'No unclassified fee' );
	issue_check( 3 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table" ), 'No fee number for invalid data' );
	$args = array( $fee_data, $details, 'G', 1, 3, $issued );
	$result = DocumentPdf::issue( ...$args );
	$text = $parser->parseContent( $result['pdf'] )->getText();
	foreach ( array( 'G-2026-0001', 'Buchung 12345', 'TEST-057/WEB', 'S-2026-0001', '80,00', '250,00', 'nicht umsatzsteuerbar' ) as $value ) {
		issue_check( str_contains( $text, $value ), "Fee $value" );
	}
	issue_check( ! preg_match( '/ENTWURF|Entwurf|USt\.|Umsatzsteuer 0 %/', $text ), 'Final non-taxable fee' );
	issue_check( 'G-2026-0001' === DocumentPdf::issue( ...$args )['reference'] &&
		4 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table" ), 'One fee reservation after retry' );
} finally {
	$wpdb->prefix = $prefix;
}
