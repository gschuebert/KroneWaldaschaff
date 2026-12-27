<?php
namespace Krone\Finance;

if ( 'cli' !== PHP_SAPI || defined( 'ABSPATH' ) ) {
	exit;
}
define( 'ABSPATH', __DIR__ );
require_once __DIR__ . '/../includes/CancellationPolicy.php';
require_once __DIR__ . '/../includes/CancellationSnapshot.php';
require_once __DIR__ . '/../includes/Finance.php';
require_once __DIR__ . '/../includes/FinancialStatus.php';
require_once __DIR__ . '/../includes/NoShow.php';

function sanitize_text_field( $value ) { return trim( strip_tags( $value ) ); }
function add_settings_error( $group, $code, $message ) { $GLOBALS['invalid'] = true; }
function wp_date( $format, $timestamp = null, $timezone = null ) { return gmdate( $format, $timestamp ?? time() ); }
function get_option( $key, $default = false ) {
	if ( CancellationPolicy::OPTION === $key ) {
		return $GLOBALS['stored'] ?? $default;
	}
	return $GLOBALS['options'][ $key ] ?? $default;
}
final class MealFixture {
	public static function getInstance() { return new self(); }
	public function ratePlanMealIncluded( $room, $meal ) { return 'breakfast' === $meal && ! empty( $room['breakfast_included'] ); }
}
class_alias( MealFixture::class, 'VBOMealplanManager' );

function check_noshow( $ok, string $label ): void {
	if ( ! $ok ) {
		throw new \RuntimeException( $label );
	}
	echo $label . " OK\n";
}
function ev( string $type, $total, $amount = null, $ref = null, int $idorder = 0 ): array {
	$event = array(
		'type' => $type, 'dt' => '2026-01-01 12:00:00', 'total' => $total,
		'data' => json_encode( array( 'amount_paid' => $amount, 'payment_intent' => $ref ) ),
	);
	if ( $idorder ) {
		$event['idorder'] = $idorder;
	}
	return $event;
}

$stored = null;
$options = array();
$prior = CancellationPolicy::sanitize( array(
	'late' => '80', 'no_show' => '80', 'base' => 'first_night', 'refund' => '1',
	'no_show_tax' => 'damages', 'no_show_hours' => '12', 'no_show_reason' => '<b>Schadensersatz</b> laut AGB',
) );
check_noshow( '12' === $prior['no_show_hours'] && 'Schadensersatz laut AGB' === $prior['no_show_reason'] &&
	true === $prior['refund'] && 'damages' === $prior['no_show_tax'] && CancellationPolicy::sanitize( $prior ) === $prior,
	'Settings for waiting period and reason' );
check_noshow( (string) CancellationPolicy::NO_SHOW_HOURS_DEFAULT ===
	CancellationPolicy::sanitize( array( 'late' => '80' ) )['no_show_hours'], 'Waiting period defaults to 24 hours' );
$stored = $prior;
foreach ( array( '721', '-1', '1.5', 'abc' ) as $bad ) {
	$invalid = false;
	$result = CancellationPolicy::sanitize( array( 'no_show_hours' => $bad ) );
	check_noshow( $result === $prior && $invalid, 'Reject waiting period ' . $bad );
}
$stored = null;
$rules = $prior;
$options['krone_finance_cancellation_44'] = array(
	'ota' => false, 'arrival' => '2026-01-01', 'timezone' => 'Europe/Berlin', 'supplement' => $rules,
	'rooms' => array( array(
		'free_cancellation' => 1, 'last_free_date' => '2025-12-31', 'first_night_cents' => 11000,
		'breakfast_included' => false, 'meal_plans' => null,
	) ),
);
$row = array(
	'id' => 44, 'status' => 'confirmed', 'checked' => '-1', 'total' => '220.00', 'totpaid' => '220.00',
	'refund' => '0.00', 'canc_fee' => null, 'channel' => '', 'idorderota' => '', 'currency' => 'EUR',
	'history' => array( ev( 'NC', 220 ), ev( 'P0', 220, 220, 'pi_first' ), ev( 'RZ', 220, null, null, 44 ) ),
);
check_noshow( true === CancellationPolicy::is_no_show( $row ) && true === CancellationPolicy::closed( $row ), 'No-show state' );
foreach ( array(
	array( 'checked' => '0' ), array( 'checked' => '1' ), array( 'status' => 'cancelled' ),
	array( 'status' => 'standby' ),
) as $other ) {
	$case = $row;
	$case['status'] = $other['status'] ?? 'confirmed';
	$case['checked'] = $other['checked'] ?? '0';
	check_noshow( false === CancellationPolicy::is_no_show( $case ) &&
		( 'cancelled' === $case['status'] ) === CancellationPolicy::closed( $case ), 'Regular state ' . json_encode( $other ) );
}
check_noshow( null === Finance::due_cents( array( 'history' => array( ev( 'NC', 220 ) ) ) + $row ), 'Fee requires the RZ entry' );

$finance = Finance::analyse( $row );
check_noshow( 8800 === $finance['due'] && 22000 === $finance['net'] && 13200 === $finance['balance'] &&
	true === $finance['no_show'] && array() === $finance['issues'] && 'Überzahlung' === $finance['status'],
	'No-show fee of 80 % of the first night' );
$refunded = $row;
$refunded['history'][] = ev( 'RF', 220, 132, 'pi_first' );
$refunded['totpaid'] = '88.00';
$refunded['refund'] = '132.00';
$finance = Finance::analyse( $refunded );
check_noshow( 0 === $finance['balance'] && array() === $finance['issues'] && 'Ausgeglichen' === $finance['status'] &&
	8800 === $finance['net'], 'Refund remainder stays confirmed' );

$summary = FinancialStatus::summary( $finance, array(), null, false, false, 0 );
check_noshow( in_array( 'fee', $summary['actions'], true ) &&
	in_array( 'Gebührenbeleg erforderlich.', $summary['hints'], true ) && array() === $summary['notices'] &&
	0 === $summary['original'], 'Fee document without invoice' );
$docs = array( array( 'id' => 7, 'document_type' => 'invoice', 'gross_minor' => 22000, 'currency' => 'EUR' ) );
$summary = FinancialStatus::summary( $finance, $docs, 22000, false, false, 0 );
check_noshow( -13200 === $summary['difference'] && in_array( 'correction', $summary['actions'], true ) &&
	in_array( 'Rechnungskorrektur prüfen.', $summary['hints'], true ), 'Correction of an existing invoice' );

$ota = array(
	'id' => 45, 'status' => 'confirmed', 'checked' => '-1', 'channel' => 'Booking.com', 'idorderota' => 'TST-1',
	'canc_fee' => '72.00',
	'history' => array( ev( 'NO', 220, null, null, 45 ), ev( 'RZ', 220, null, null, 45 ) ),
);
$channel = CancellationPolicy::channel_fee( $ota );
check_noshow( 7200 === ( $channel['total'] ?? null ) && true === $channel['no_show'] &&
	'channel' === $channel['source'] && 'Booking.com' === $channel['origin'] &&
	null === CancellationPolicy::channel_fee( array( 'canc_fee' => null ) + $ota ) &&
	null === CancellationPolicy::channel_fee( array( 'checked' => '0' ) + $ota ), 'Channel reported fee only' );
check_noshow( 8800 === CancellationPolicy::automatic_fee( $row ) &&
	null === CancellationPolicy::automatic_fee( array( 'checked' => '0' ) + $row ), 'Automatic refund opt-in' );
$options['krone_finance_cancellation_44']['supplement']['refund'] = false;
check_noshow( null === CancellationPolicy::automatic_fee( $row ), 'No automatic refund without opt-in' );

$open = array( 'status' => 'confirmed', 'checked' => '0', 'closure' => '0', 'total' => '220.00', 'checkin' => 1000000 );
check_noshow( true === NoShow::open( $open ) && false === NoShow::open( array( 'checked' => '-1' ) + $open ) &&
	false === NoShow::open( array( 'closure' => '1' ) + $open ) &&
	false === NoShow::open( array( 'total' => '0.00' ) + $open ), 'Only open bookings' );
$due_at = new \DateTimeImmutable( '@' . ( 1000000 + 3600 * 24 ) );
check_noshow( false === NoShow::allowed( $open, $due_at->modify( '-1 second' ) ) &&
	true === NoShow::allowed( $open, $due_at ) && false === NoShow::allowed( $open, $due_at, true ) &&
	false === NoShow::allowed( array( 'checked' => '-1' ) + $open, $due_at ) &&
	false === NoShow::allowed( array( 'checkin' => 0 ) + $open, $due_at ), 'Waiting period after arrival' );
echo "NoShow OK\n";
