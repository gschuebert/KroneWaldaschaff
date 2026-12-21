<?php
namespace Krone\Finance;

if ( 'cli' !== PHP_SAPI ) {
	exit;
}
defined( 'ABSPATH' ) || define( 'ABSPATH', dirname( __DIR__ ) );
require_once __DIR__ . '/../includes/DocumentLines.php';
require_once __DIR__ . '/../includes/Corrections.php';
require_once dirname( __DIR__, 2 ) . '/steuer2027/Split.php';

function correction_check( bool $ok, string $test ): void {
	if ( ! $ok ) {
		throw new \RuntimeException( $test );
	}
	echo $test . " OK\n";
}

$original = array(
	array( 'line_id' => 11, 'room' => 1, 'label' => 'Zimmer', 'rate' => 7000, 'net' => 16822, 'tax' => 1178, 'gross' => 18000 ),
	array( 'line_id' => 12, 'room' => 1, 'label' => 'Speisen', 'rate' => 7000, 'net' => 3178, 'tax' => 222, 'gross' => 3400 ),
	array( 'line_id' => 13, 'room' => 1, 'label' => 'Getränke', 'rate' => 19000, 'net' => 504, 'tax' => 96, 'gross' => 600 ),
);
$booking = array( 'total' => 18000, 'cancelled' => false, 'lines' => array( $original[0] ) );
$preview = static fn( $mode, $ids = array() ) => Corrections::preview( $original, $booking, $mode, $ids );
$cancel = $preview( 'cancel' );
correction_check( -22000 === $cancel['correction'] && 0 === $cancel['remaining'], 'Full reversal' );
$partial = $preview( 'partial', array( 12, 13 ) );
correction_check( -4000 === $partial['correction'] && 18000 === $partial['remaining'], 'Breakfast' );
correction_check( -600 === $preview( 'partial', array( 13 ) )['correction'], 'Drinks' );
correction_check( -3400 === $preview( 'partial', array( 12 ) )['correction'], 'Food' );
correction_check( $partial === $preview( 'partial', array( 12, 13, 12 ) ), 'Deduplicate' );
correction_check( $partial === $preview( 'changes' ), 'Detected removals' );
$groups = \Steuer2027\Split::totals( $partial['rows'] );
correction_check( -222 === $groups[7000]['tax'] && -96 === $groups[19000]['tax'], 'Historic taxes' );
$replace = $preview( 'replace' );
correction_check( $replace['rows'] === $cancel['rows'] && $replace['replacement'] === $booking['lines'] && 18000 === $replace['remaining'], 'Replacement' );
$same = array( 'total' => 22000, 'cancelled' => false, 'lines' => $original );
correction_check( array() === Corrections::compare( $original, $same )['changes'], 'Unchanged' );
$increased = $same;
$increased['lines'][0]['net'] += 100;
$increased['lines'][0]['tax'] += 7;
$increased['lines'][0]['gross'] += 107;
$increased['total'] += 107;
correction_check( 107 === Corrections::preview( $original, $increased, 'changes' )['correction'], 'Price increase' );
$ambiguous = $same;
$ambiguous['lines'][1]['label'] = $original[0]['label'];
correction_check( ! isset( Corrections::compare( $original, $ambiguous )['changes'] ), 'Ambiguous service' );
$change = $same;
$change['lines'][0]['net'] -= 1;
$change['lines'][0]['gross'] -= 1;
--$change['total'];
correction_check( -1 === Corrections::preview( $original, $change, 'changes' )['correction'], 'Cent reduction' );
$change['lines'][1]['net'] += 1;
$change['lines'][1]['gross'] += 1;
++$change['total'];
correction_check( 2 === count( Corrections::compare( $original, $change )['changes'] ), 'Same total, changed positions' );
$change['lines'][0]['rate'] = 19000;
correction_check( ! isset( Corrections::compare( $original, $change )['changes'] ), 'Rate conflict' );
$missing = $booking;
$missing['lines'] = array();
correction_check( ! isset( Corrections::compare( $original, $missing )['changes'] ), 'No estimated amounts' );
foreach ( array( 'changes', 'replace' ) as $mode ) {
	try {
		Corrections::preview( $original, $missing, $mode );
		correction_check( false, 'Unsupported booking accepted' );
	} catch ( \DomainException $error ) {
		correction_check( true, 'Missing data rejected for ' . $mode );
	}
}
$missing['cancelled'] = true;
correction_check( ! isset( Corrections::compare( $original, $missing )['changes'] ), 'Cancellation fee needs review' );
foreach ( array( array(), array( 99 ) ) as $invalid ) {
	try {
		$preview( 'partial', $invalid );
		correction_check( false, 'Invalid selection accepted' );
	} catch ( \DomainException $error ) {
		correction_check( true, 'Invalid selection rejected' );
	}
}
$current = array( 'total' => 22000, 'cancelled' => false, 'lines' => $original );
$followup = Corrections::preview( array(), $current, 'followup' );
correction_check( ! $followup['rows'] && 0 === $followup['correction'] && 22000 === $followup['remaining'], 'Standalone replacement' );
correction_check( $original === $followup['replacement'] && 1496 === array_sum( array_column( $followup['replacement'], 'tax' ) ), 'Preserve both tax rates' );
foreach ( array( array( $original, $current ), array( array(), array() ), array( array(), array( 'cancelled' => true ) + $current ),
	array( array(), array( 'total' => 23000 ) + $current ) ) as $index => $case ) {
	try {
		Corrections::preview( $case[0], $case[1], 'followup' );
		correction_check( false, 'Invalid replacement' );
	} catch ( \DomainException $error ) {
		correction_check( true, "Blocked replacement $index" );
	}
}
