<?php
namespace Krone\Finance;

if ( 'cli' !== PHP_SAPI ) {
	exit;
}
defined( 'ABSPATH' ) || define( 'ABSPATH', dirname( __DIR__ ) );
require_once __DIR__ . '/../includes/Finance.php';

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
array_push( $c['history'], event( 'MW', 280 ), event( 'RF', 280, 50 ), event( 'MW', 160 ), event( 'RF', 160, 120 ) );
$c['refund'] = 170;
$c['totpaid'] = 160;
$c['total'] = 160;
check( 'C', $c, array( 'refund' => 17000, 'net' => 16000, 'balance' => 0 ) );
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
