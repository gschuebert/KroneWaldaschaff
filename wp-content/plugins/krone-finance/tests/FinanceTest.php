<?php
namespace Krone\Finance;

if ( 'cli' !== PHP_SAPI ) {
	exit;
}
defined( 'ABSPATH' ) || define( 'ABSPATH', dirname( __DIR__ ) );
require_once __DIR__ . '/../includes/Finance.php';
require_once __DIR__ . '/../includes/CancellationPolicy.php';
require_once __DIR__ . '/../includes/CancellationSnapshot.php';

function get_option( $key, $default = false ) {
	return $GLOBALS['finance_options'][ $key ] ?? $default;
}

function event( $type, $total, $amount = null, $ref = null ): array {
	return array(
		'type'  => $type,
		'dt'    => '2026-01-01 12:00:00',
		'total' => $total,
		'data'  => json_encode( array( 'amount_paid' => $amount, 'payment_intent' => $ref ) ),
	);
}

function check( string $name, array $row, array $expected ): void {
	$result = Finance::analyse( $row );
	foreach ( $expected as $key => $value ) {
		if ( $result[ $key ] !== $value ) {
			throw new \RuntimeException( $name . ' / ' . $key );
		}
	}
	echo $name . " OK\n";
}

$base = array(
	'status'   => 'confirmed',
	'currency' => 'EUR',
	'total'    => '330.00',
	'totpaid'  => 330,
	'history'  => array( event( 'NC', 330 ), event( 'P0', 330, 330, 'pi_a' ) ),
);
check( 'Paid', $base, array( 'balance' => 0 ) );
$unpaid = array( 'totpaid' => 0, 'history' => array( event( 'NC', 330 ) ) ) + $base;
check( 'N01', $unpaid, array( 'net' => 0, 'balance' => -33000, 'status' => 'Offene Forderung' ) );
$manual = $unpaid;
$manual['history'][0] = event( 'NB', 330 );
check( 'N12', $manual, array( 'original' => 33000, 'balance' => -33000 ) );
$manual['totpaid'] = 330;
$manual['history'][] = event( 'PU', 330, 330 );
check( 'Z11', $manual, array( 'paid' => 0, 'balance' => null ) );
$instalments = $unpaid;
foreach ( array( '100.05', '129.95', '100.00' ) as $index => $amount ) {
	$instalments['history'][] = event( $index ? 'PN' : 'P0', 330, $amount, 'pi_part_' . $index );
	$instalments['totpaid'] = array( '100.05', 230, 330 )[ $index ];
	check( 'N04 part ' . ( $index + 1 ), $instalments, array( 'balance' => array( -22995, -10000, 0 )[ $index ] ) );
}
foreach ( array( 'P0', 'PN', 'RF' ) as $type ) {
	foreach ( array( 'failed', 'pending', 'unknown' ) as $state ) {
		$attempt = 'P0' === $type ? $unpaid : $base;
		$attempt['history'][] = array(
			'data' => json_encode( array( 'amount_paid' => 50, 'payment_intent' => 'pi_attempt', 'status' => $state ) ),
		) + event( $type, 330 );
		check( "$type $state", $attempt, array(
			'net' => 'P0' === $type ? 0 : 33000, 'refund' => 0, 'balance' => null, 'status' => 'Prüfung erforderlich',
		) );
	}
}
$conflict = $base;
$conflict['history'][] = event( 'PN', 330, 50, 'pi_a' );
check( 'Conflicting reference', $conflict, array( 'paid' => 33000, 'balance' => null ) );
check( 'External refund mismatch', array( 'refund' => 50, 'totpaid' => 280 ) + $base, array( 'refund' => 0, 'balance' => null ) );
check( 'Z16', array( 'history' => array( event( 'NC', 330 ), event( 'P0', 330, 330 ) ) ) + $base, array( 'paid' => 0, 'balance' => null ) );
check( 'Damage deposit', array( 'tot_damage_dep' => 50 ) + $base, array( 'balance' => null ) );
check( 'Missing currency', array( 'currency' => '' ) + $base, array( 'balance' => null ) );
check( 'Excess precision', array( 'total' => '330.001' ) + $base, array( 'due' => null, 'balance' => null ) );

// Only the confirmed change and its financial effect are simulated here.
foreach ( array(
	// New total in euros and expected signed balance in cents.
	'M01' => array( 330, 0 ), 'M04' => array( 410, -8000 ), 'M05' => array( 250, 8000 ),
	'M06' => array( 330, 0 ), 'M07' => array( 370, -4000 ), 'M08' => array( 360, -3000 ),
	'M09' => array( 495, -16500 ), 'M10' => array( 165, 16500 ), 'M11' => array( 355, -2500 ),
	'M12' => array( 305, 2500 ), 'M13' => array( 350, -2000 ), 'M14' => array( 297, 3300 ),
	'M15' => array( 330, 0 ), 'M16' => array( 330, 0 ), 'S03' => array( 220, 11000 ), 'S15' => array( 250, 8000 ),
) as $case => [ $total, $balance ] ) {
	$change = $base;
	$change['total'] = $total;
	$change['history'][] = event( in_array( $case, array( 'M11', 'M13' ), true ) ? 'UE' : 'MB', $total );
	check( $case, $change, array( 'original' => 33000, 'due' => $total * 100, 'net' => 33000, 'balance' => $balance ) );
}
$channel = $base;
$channel['channel'] = 'Booking.com';
$channel['history'][] = event( 'MC', 160 );
$channel['total'] = 160;
check( 'M20', $channel, array( 'balance' => null ) );
$channel['status'] = 'cancelled';
$channel['canc_fee'] = 0;
$channel['history'][] = event( 'CC', 160 );
check( 'S11', $channel, array( 'balance' => null ) );
check( 'S05', array( 'status' => 'cancelled', 'canc_fee' => 0 ) + $unpaid, array( 'net' => 0, 'balance' => 0 ) );
check( 'S04', array( 'status' => 'cancelled', 'canc_fee' => null ) + $base, array( 'net' => 33000, 'due' => null, 'balance' => null ) );
check( 'S08', array( 'status' => 'cancelled', 'canc_fee' => 330 ) + $base, array( 'net' => 33000, 'balance' => 0 ) );
$a = $base;
$a['total'] = 160;
$a['history'][] = event( 'MW', 160 );
check( 'A before', $a, array( 'balance' => 17000 ) );
$a['history'][] = event( 'RF', 160, 170 );
$a['refund'] = 170;
$a['totpaid'] = 160;
check( 'A after', $a, array( 'balance' => 0, 'net' => 16000, 'total' => 16000 ) );
$a['total'] = -10;
check( 'Double reduction', $a, array( 'balance' => null ) );
$b = $base;
$b['history'] = array( event( 'NC', 160 ), event( 'P0', 160, 160, 'pi_b' ), event( 'MB', 240 ) );
$b['total'] = 240;
$b['totpaid'] = 160;
check( 'B before', $b, array( 'balance' => -8000 ) );
$b['history'][] = event( 'PN', 240, 80, 'pi_c' );
$b['totpaid'] = 240;
check( 'B after', $b, array( 'balance' => 0, 'net' => 24000 ) );
$c = $base;
$c['total'] = 280;
$c['history'][] = event( 'MW', 280 );
check( 'C first due', $c, array( 'balance' => 5000 ) );
$c['history'][] = event( 'RF', 280, 50 );
$c['refund'] = 50;
$c['totpaid'] = 280;
check( 'C first settled', $c, array( 'balance' => 0, 'net' => 28000, 'total' => 28000 ) );
$c['total'] = 160;
$c['history'][] = event( 'MW', 160 );
check( 'C second due', $c, array( 'balance' => 12000, 'refund' => 5000, 'net' => 28000 ) );
$c['history'][] = event( 'RF', 160, 120 );
$c['refund'] = 170;
$c['totpaid'] = 160;
check( 'C', $c, array( 'refund' => 17000, 'net' => 16000, 'balance' => 0, 'total' => 16000 ) );
foreach ( array( 'D' => 0, 'E' => 80 ) as $label => $fee ) {
	$d = $base;
	$d['status'] = 'cancelled';
	$d['canc_fee'] = $fee;
	check( $label . ' before', $d, array( 'balance' => ( 330 - $fee ) * 100 ) );
	$d['history'][] = event( 'RF', $fee, 330 - $fee );
	$d['totpaid'] = $fee;
	$d['refund'] = 330 - $fee;
	check( $label . ' after', $d, array( 'balance' => 0, 'net' => $fee * 100 ) );
}
$d['canc_fee'] = null;
check( 'Unknown fee', $d, array( 'balance' => null ) );
$legacy = array(
	'id' => 17, 'status' => 'cancelled', 'canc_fee' => null, 'total' => 140, 'totpaid' => 140, 'refund' => 70,
	'channel' => '', 'idorderota' => '', 'currency' => 'EUR',
	'history' => array(
		event( 'NP', 140 ), event( 'P0', 140, 140, 'pi_first' ), event( 'MW', 210 ),
		event( 'PN', 210, 70, 'pi_second' ), event( 'BI', 210 ), event( 'MB', 140 ),
		event( 'RF', 140, 70 ), array( 'idorder' => 17 ) + event( 'CW', 140 ), event( 'CT', 140 ),
	),
);
check( 'Legacy self-cancellation', $legacy, array(
	'due' => 0, 'paid' => 21000, 'refund' => 7000, 'net' => 14000, 'balance' => 14000, 'issues' => array(),
) );
$finance_options['krone_finance_cancellation_17'] = array(
	'ota' => false, 'timezone' => 'Europe/Berlin',
	'rooms' => array( array( 'free_cancellation' => 1, 'last_free_date' => '2025-12-31', 'first_night_cents' => 7000 ) ),
	'supplement' => array( 'late' => '80', 'base' => 'first_night', 'breakfast' => true, 'extras' => false ),
);
check( 'Historical charge', $legacy, array( 'due' => 5600, 'balance' => 8400 ) );
check( 'Explicit zero', array( 'canc_fee' => '0.00' ) + $legacy, array( 'due' => 0, 'balance' => 14000 ) );
check( 'Explicit charge', array( 'canc_fee' => '80.00' ) + $legacy, array( 'due' => 8000, 'balance' => 6000 ) );
$finance_options['krone_finance_cancellation_17']['rooms'][0]['last_free_date'] = '2026-01-01';
check( 'Historical free day', $legacy, array( 'due' => 0 ) );
$finance_options['krone_finance_cancellation_17'] = array();
check( 'Incomplete snapshot', $legacy, array( 'due' => null, 'balance' => null ) );
$partial = $base;
$partial['totpaid'] = '100.05';
$partial['history'][1] = event( 'P0', 330, '100.05', 'pi_d' );
check( 'Deposit', $partial, array( 'balance' => -22995 ) );
$partial['history'][] = $partial['history'][1];
check( 'Duplicate', $partial, array( 'paid' => 10005 ) );
$partial['history'][] = event( 'RU', 300, 30 );
check( 'Manual', $partial, array( 'refund' => 0, 'balance' => null ) );
check( 'OTA', array( 'idorderota' => 'test' ) + $base, array( 'balance' => null ) );
check( 'Missing', array( 'history' => array() ) + $base, array( 'balance' => null ) );
$failed = $base;
$failed['history'][] = array( 'data' => '{"amount_paid":10,"status":"failed"}' ) + event( 'RF', 330 );
check( 'Failed refund', $failed, array( 'refund' => 0, 'net' => 33000, 'balance' => null ) );
$base['history'][] = event( 'RF', 330, 10 );
check( 'Unconfirmed refund', $base, array( 'balance' => null ) );
$base['history'][1] = event( 'P0', 330, 330, 'seti_test' );
check( 'Setup', $base, array( 'paid' => 0, 'balance' => null ) );
