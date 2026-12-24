<?php
namespace Krone\Finance;

if ( 'cli' !== PHP_SAPI || defined( 'ABSPATH' ) ) {
	exit;
}
define( 'ABSPATH', __DIR__ );
define( 'ARRAY_A', 'ARRAY_A' );
require_once __DIR__ . '/../includes/Reports.php';
require_once __DIR__ . '/../includes/Refunds.php';
require_once __DIR__ . '/../includes/FinancialStatus.php';
require_once __DIR__ . '/../includes/Corrections.php';
require_once __DIR__ . '/../includes/DocumentLines.php';
require_once __DIR__ . '/../includes/InvoiceSelection.php';

function report_check( bool $ok, string $test ): void {
	if ( ! $ok ) {
		throw new \RuntimeException( $test );
	}
	echo $test . " OK\n";
}

foreach ( array(
	'm2' => array( '2024-02-01', '2024-02-29' ),
	'q2' => array( '2024-04-01', '2024-06-30' ),
	'q4' => array( '2024-10-01', '2024-12-31' ),
	'year' => array( '2024-01-01', '2024-12-31' ),
	'custom' => array( '2023-12-31', '2024-01-01' ),
) as $period => $expected ) {
	$input = array( 'year' => '2024', 'period' => $period, 'from' => $expected[0], 'to' => $expected[1] );
	report_check( $expected === Reports::period( $input ), $period );
}
foreach ( array( array( 'period' => 'm13' ), array( 'period' => 'q0' ), array( 'from' => '2024-01-02' ), array( 'to' => '2024-02-30' ) ) as $bad ) {
	try {
		Reports::period( $bad + $input );
		throw new \RuntimeException( 'Invalid date accepted' );
	} catch ( \InvalidArgumentException $error ) {
		report_check( true, 'Invalid period rejected' );
	}
}

// Isolate storage, retaining the actual signed chain and line validation.
final class Database {
	public static function table() { return 'journal'; }
	public static function documents() { return 'docs'; }
	public static function lines() { return 'lines'; }
}
final class Journal {
	public static function read( $booking ) { return array_reverse( $GLOBALS['entries'] ); }
}
final class VikBooking {
	public static function bookings( $id, $offset ) {
		return $offset ? array() : array( array( 'id' => 1, 'currency' => 'EUR', 'finance' => $GLOBALS['finance'] ) );
	}
}
final class RefundOperations {
	public static function pending( $booking ) { return $GLOBALS['pending']; }
}
final class Documents {
	public static function find( $filter ) { return array_reverse( $GLOBALS['docs'] ); }
	public static function chain( $root ) {
		return array_filter( $GLOBALS['docs'], static fn( $doc ) => 'fee' !== $doc['document_type'] );
	}
}
final class Archive {
	public static function verified( $doc ) {
		if ( ! empty( $doc['broken'] ) ) {
			throw new \RuntimeException();
		}
	}
}
$wpdb = new class {
	public $last_error = '';
	public function get_col( $args ) { return array( 1 ); }
	public function prepare( $sql, ...$args ) { return $args; }
	public function get_results( $args, $format ) {
		if ( 1 === count( $args ) ) {
			return $GLOBALS['lines'][ $args[0] ];
		}
		return array_filter( $GLOBALS['docs'], static fn( $d ) => $d['issued_at'] >= $args[0] && $d['issued_at'] <= $args[1] );
	}
};

$base = array( 'currency' => 'EUR', 'booking_id' => 1 );
$docs = array(
	$base + array( 'id' => 1, 'issued_at' => '2024-12-31 23:59:59', 'document_type' => 'invoice', 'net_minor' => 2000, 'tax_minor' => 260, 'gross_minor' => 2260 ),
	$base + array( 'id' => 2, 'issued_at' => '2025-01-01 00:00:00', 'document_type' => 'correction', 'original_document_id' => 1, 'net_minor' => -1000, 'tax_minor' => -190, 'gross_minor' => -1190 ),
);
$line = array( 'room' => 1, 'currency' => 'EUR', 'verification_status' => 'verified', 'source' => 'original_pdf', 'original_line_id' => null );
$lines = array(
	1 => array(
		array( 'line_id' => 1, 'label' => 'Zimmer', 'rate' => 7000, 'net' => 1000, 'tax' => 70, 'gross' => 1070 ) + $line,
		array( 'line_id' => 2, 'label' => 'Getränk', 'rate' => 19000, 'net' => 1000, 'tax' => 190, 'gross' => 1190 ) + $line,
	),
	2 => array( array( 'line_id' => 3, 'original_line_id' => 2, 'label' => 'Getränk', 'rate' => 19000, 'net' => -1000, 'tax' => -190, 'gross' => -1190 ) + $line ),
);
$before = Reports::load( '2024-12-31', '2024-12-31' );
$after = Reports::load( '2025-01-01', '2025-01-01' );
$both = Reports::load( '2024-12-31', '2025-01-01' )['currencies']['EUR'];
report_check( 2260 === $before['currencies']['EUR']['total']['gross'], 'Historical invoice unchanged' );
report_check( -1190 === $after['currencies']['EUR']['total']['gross'], 'Only correction in January' );
report_check( array( 'net' => 1000, 'tax' => 70, 'gross' => 1070 ) === $both['total'], 'Signed totals' );
report_check( 0 === $both['rates'][19000]['tax'] && 70 === $both['rates'][7000]['tax'], 'Two tax rates' );
report_check( 0 === $both['services']['Getränk']['gross'], 'Service reversed' );
$docs[] = $base + array( 'id' => 3, 'document_type' => 'fee', 'issued_at' => '2025-01-01 12:00:00', 'gross_minor' => 8000, 'original_document_id' => 1 );
report_check( $after === Reports::load( '2025-01-01', '2025-01-01' ), 'Fee does not alter VAT or invoice report' );
array_pop( $docs );
report_check( ! Reports::load( '2023-01-01', '2023-12-31' )['rows'], 'Empty range' );
$docs[0]['broken'] = true;
report_check( 2 === count( Reports::load( '2024-12-31', '2025-01-01' )['excluded'] ), 'Broken archive flagged' );
$docs[0]['broken'] = false;
$lines[2][0]['tax']++;
report_check( ! Reports::load( '2025-01-01', '2025-01-01' )['rows'], 'Inconsistent tax excluded' );
$lines[2][0]['tax']--;
$payment = array(
	'id' => 1, 'booking_id' => 1, 'event_type' => 'P0', 'occurred_at' => '2024-12-31 23:59:59',
	'transaction_reference' => 'fixture', 'amount_minor' => 2260, 'currency' => 'EUR',
	'status' => 'recorded', 'provider' => 'test', 'parent_event_id' => null,
);
$refund = array( 'id' => 2, 'event_type' => 'RF', 'occurred_at' => '2025-01-01 00:00:00', 'parent_event_id' => 1, 'amount_minor' => 1190 ) + $payment;
$entries = array( $payment, $refund );
$pending = null;
$finance = array( 'total' => 1070, 'due' => 1070, 'paid' => 2260, 'refund' => 1190, 'net' => 1070, 'balance' => 0 );
$run = static fn() => Reports::load( '2025-01-01', '2025-01-01', true );
$january = $run();
report_check( array( 'P0' => 0, 'PN' => 0, 'RF' => 1190 ) === $january['payments']['totals']['EUR'], 'Refund linked across years' );
report_check( 1070 === $january['balances'][1]['invoice'] && ! $january['balances'][1]['hints'], 'Current invoice includes earlier original' );
$december = Reports::load( '2024-12-31', '2024-12-31', true );
report_check( 2260 === $december['payments']['totals']['EUR']['P0'] && 0 === $december['payments']['totals']['EUR']['RF'], 'Payment on last second of year' );
report_check( $january['balances'] === $december['balances'], 'Current balance independent of period' );
$finance['due'] = 1200;
$finance['balance'] = -130;
$outstanding = Reports::load( '2023-01-01', '2023-01-01', true );
report_check( ! $outstanding['payments']['entries'] && 130 === $outstanding['open']['EUR']['due'], 'Receivable without current period activity' );
report_check( 130 === $outstanding['balances'][1]['difference'], 'Invoice difference' );
$finance['due'] = 1000;
$finance['balance'] = 70;
report_check( 70 === $run()['open']['EUR']['refund'], 'Refund due' );
$pending = array( 'id' => 1 );
report_check( ! $run()['open'] && null === $run()['balances'][1]['open'], 'Pending refund not counted twice' );
$pending = null;
$entries[] = array( 'id' => 3, 'repeated_id' => 1, 'occurred_at' => $refund['occurred_at'] ) + $payment;
$entries[] = array( 'id' => 4, 'event_type' => 'PN', 'transaction_reference' => 'other', 'amount_minor' => 130, 'occurred_at' => $refund['occurred_at'] ) + $payment;
$entries[] = array( 'id' => 5, 'status' => 'review' ) + $refund;
$entries[] = array( 'id' => 6, 'event_type' => 'PU' ) + $refund;
$entries[] = array( 'id' => 7, 'parent_event_id' => 999 ) + $refund;
$entries[] = array( 'id' => 8, 'currency' => 'USD', 'transaction_reference' => 'usd', 'occurred_at' => $refund['occurred_at'] ) + $payment;
$result = $run();
report_check( array( 'P0' => 0, 'PN' => 130, 'RF' => 1190 ) === $result['payments']['totals']['EUR'], 'Duplicate, manual, unlinked and disputed amounts excluded' );
report_check( 2260 === $result['payments']['totals']['USD']['P0'], 'Currencies separated' );
report_check( 4 === count( array_filter( array_column( $result['payments']['entries'], 'reason' ) ) ), 'All exceptions visible' );
report_check( null === $result['balances'][1]['open'], 'Unresolved balance excluded' );

// Cancel the remaining room after the earlier partial correction.
$docs[] = $base + array( 'id' => 3, 'issued_at' => '2025-01-01 10:00:00', 'document_type' => 'cancellation',
	'original_document_id' => 1, 'net_minor' => -1000, 'tax_minor' => -70, 'gross_minor' => -1070 );
$lines[3] = array( array( 'line_id' => 4, 'original_line_id' => 1, 'label' => 'Zimmer', 'rate' => 7000,
	'net' => -1000, 'tax' => -70, 'gross' => -1070 ) + $line );
$entries = array( $payment, $refund );
$finance['due'] = 1070;
$finance['balance'] = 0;
$without = $run();
report_check( 1070 === $without['balances'][1]['difference'] && $without['balances'][1]['hints'], 'Fee missing after cancellation' );
$docs[] = $base + array( 'id' => 4, 'issued_at' => '2025-01-02 12:00:00', 'document_type' => 'fee',
	'original_document_id' => 1, 'previous_document_id' => 3, 'gross_minor' => 1070, 'status' => 'archived',
	'details' => '{"fee":{"booking":1,"tax":"damages","total":1070}}' );
$with = $run();
$balance = $with['balances'][1];
report_check( 0 === $balance['invoice'] && 1070 === $balance['fee'] && 0 === $balance['difference'] &&
	0 === $balance['open'] && ! $balance['hints'], 'Later fee settles current balance' );
report_check( $with['currencies'] === $without['currencies'] && $with['payments'] === $without['payments'], 'Fee leaves taxes and payments unchanged' );
$docs[3]['broken'] = true;
$balance = $run()['balances'][1];
report_check( null === $balance['fee'] && null === $balance['difference'] && $balance['hints'], 'Damaged fee requires review' );
