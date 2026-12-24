<?php
namespace Krone\Finance;

if ( 'cli' !== PHP_SAPI || defined( 'ABSPATH' ) ) {
	exit;
}
define( 'ABSPATH', __DIR__ );
require_once __DIR__ . '/../includes/CancellationPolicy.php';
require_once __DIR__ . '/../includes/CancellationSnapshot.php';

function sanitize_text_field( $value ) { return trim( strip_tags( $value ) ); }
function get_option( $key, $default ) {
	if ( 'krone_finance_cancellation_11' === $key ) {
		return $GLOBALS['stored'] ?? $default;
	}
	return CancellationPolicy::OPTION === $key ? $GLOBALS['prior'] : $default;
}
function add_settings_error( $group, $code, $message ) { $GLOBALS['invalid'] = true; }

$prior = CancellationPolicy::sanitize( array(
	'late' => '80', 'no_show' => '75.5', 'base' => 'first_night',
	'free' => '1', 'relet' => '1', 'tax' => '<b>Test</b>',
) );
if ( '80' !== $prior['late'] || '75.5' !== $prior['no_show'] || ! $prior['free'] ||
	! $prior['relet'] || $prior['refund'] || $prior['extras'] || $prior['breakfast'] ||
	'Test' !== $prior['tax'] || 'first_night' !== $prior['base'] ||
	CancellationPolicy::sanitize( $prior ) !== $prior ) {
	throw new \RuntimeException( 'Regelkombination' );
}
foreach ( array( '-1', '101', 'abc' ) as $bad ) {
	$invalid = false;
	if ( CancellationPolicy::sanitize( array( 'late' => $bad ) ) !== $prior || ! $invalid ) {
		throw new \RuntimeException( 'Ungültige Eingabe' );
	}
}
$empty = CancellationPolicy::sanitize( array( 'late' => '0' ) );
if ( '0' !== $empty['late'] || '' !== $empty['no_show'] || $empty['free'] ) {
	throw new \RuntimeException( 'Nullwert und fehlender Wert' );
}
$rules = CancellationPolicy::sanitize( array(
	'late' => '80', 'no_show' => '75.5', 'base' => 'first_night', 'breakfast' => '1',
) );
$room = array( 'free_cancellation' => 1, 'last_free_date' => '2026-03-29', 'first_night_cents' => 8000 );
$snapshot = array( 'ota' => false, 'timezone' => 'Europe/Berlin', 'supplement' => $rules, 'rooms' => array( $room ) );
$before = new \DateTimeImmutable( '2026-03-29T21:59:59Z' );
$after = new \DateTimeImmutable( '2026-03-29T22:00:00Z' );
foreach ( array( '', 'damages', 'taxable' ) as $late ) {
	foreach ( array( '', 'damages', 'taxable' ) as $no_show ) {
		$case = $snapshot;
		$input = $rules;
		unset( $input['tax'] );
		$input['late_tax'] = $late;
		$input['no_show_tax'] = $no_show;
		$case['supplement'] = CancellationPolicy::sanitize( $input );
		if ( 'Test' !== $case['supplement']['tax'] ||
			( $late ?: null ) !== CancellationPolicy::tax_type( $case, 'CW' ) ||
			( $no_show ?: null ) !== CancellationPolicy::tax_type( $case, 'RZ' ) ||
			null !== CancellationPolicy::tax_type( $case, 'CA' ) ||
			6400 !== CancellationPolicy::fee_cents( $case, 'CW', $after, array() ) ||
			6040 !== CancellationPolicy::fee_cents( $case, 'RZ', $after, array() ) ) {
			throw new \RuntimeException( 'Steuerliche Einordnung und Gebührenhöhe' );
		}
	}
}
foreach ( array( 'late_tax', 'no_show_tax' ) as $field ) {
	$invalid = false;
	if ( CancellationPolicy::sanitize( array( $field => 'unknown' ) ) !== $prior || ! $invalid ) {
		throw new \RuntimeException( 'Ungültige steuerliche Einordnung' );
	}
}
foreach ( array(
	array( 'CW', $before, 0 ),
	array( 'CW', $after, 6400 ),
	array( 'CB', $after, 6400 ),
	array( 'AR', $after, 6400 ),
	array( 'RZ', $after, 6040 ),
	array( 'CA', $after, null ),
	array( 'CC', $after, null ),
) as [ $type, $time, $expected ] ) {
	if ( $expected !== CancellationPolicy::fee_cents( $snapshot, $type, $time, array() ) ) {
		throw new \RuntimeException( 'Frist oder Ereignis ' . $type );
	}
}
$room['first_night_cents'] = 8002;
$snapshot['rooms'] = array( $room, $room );
$details = CancellationPolicy::fee_details( $snapshot, 'CW', $after, array() );
if ( array( 6402, 6402 ) !== array_column( $details['lines'], 'fee' ) ||
	array( 1, 2 ) !== array_column( $details['lines'], 'room' ) || 12804 !== $details['total'] ) {
	throw new \RuntimeException( 'Gebührenpositionen und Summe' );
}
if ( 12804 !== CancellationPolicy::fee_cents( $snapshot, 'CW', $after, array() ) ) {
	throw new \RuntimeException( 'Rundung je Zimmer' );
}
unset( $snapshot['rooms'][1]['first_night_cents'] );
if ( null !== CancellationPolicy::fee_cents( $snapshot, 'CW', $after, array() ) ||
	0 !== CancellationPolicy::fee_cents( $snapshot, 'CW', $before, array() ) ) {
	throw new \RuntimeException( 'Fehlender Preis und kostenfreie Frist' );
}
$snapshot['rooms'] = array( $room );
$snapshot['supplement'] = null;
if ( null !== CancellationPolicy::fee_cents( $snapshot, 'CW', $after, array() ) ) {
	throw new \RuntimeException( 'Fehlende historische Regeln' );
}
$cw = array( 'type' => 'CW', 'dt' => '2026-01-01 10:00:00', 'idorder' => 11 );
$direct = array( 'id' => 11, 'channel' => '', 'idorderota' => '', 'history' => array( array( 'type' => 'NC' ), $cw ) );
if ( 0 !== CancellationPolicy::inferred_fee( $direct ) ) {
	throw new \RuntimeException( 'Eindeutige Selbststornierung' );
}
foreach ( array( 'CB', 'AR', 'CA', 'RZ', 'CC' ) as $type ) {
	$case = $direct;
	$case['history'][1]['type'] = $type;
	if ( null !== CancellationPolicy::inferred_fee( $case ) ) {
		throw new \RuntimeException( 'Fehlender Nachweis bei ' . $type );
	}
}
foreach ( array(
	array( 'channel' => 'OTA' ), array( 'idorderota' => '123' ), array( 'history' => array( $cw ) ),
	array( 'history' => array( array( 'type' => 'NO' ), $cw ) ),
	array( 'history' => array_merge( $direct['history'], array( $cw ) ) ),
	array( 'history' => array_merge( $direct['history'], array( array( 'type' => 'CB' ) + $cw ) ) ),
	array( 'id' => 12 ),
) as $override ) {
	if ( null !== CancellationPolicy::inferred_fee( $override + $direct ) ) {
		throw new \RuntimeException( 'Keine eindeutige Direktbuchung' );
	}
}
if ( null !== CancellationPolicy::booking_details( $direct ) ) {
	throw new \RuntimeException( 'Keine Belegdetails aus Altbestand ableiten' );
}
$stored = array( 'ota' => false, 'timezone' => 'Europe/Berlin', 'supplement' => $rules, 'rooms' => array( $room ) );
$stored['supplement']['late_tax'] = 'damages';
$stored['rooms'][0]['first_night_cents'] = 8000;
$stored['rooms'][0]['last_free_date'] = '2026-01-01';
$cancelled = array( 'status' => 'cancelled' ) + $direct;
foreach ( array( false, null, 'false', 1 ) as $flag ) {
	$stored['supplement']['refund'] = $flag;
	if ( null !== CancellationPolicy::automatic_fee( $cancelled ) ) {
		throw new \RuntimeException( 'Keine Automatik ohne gespeicherte Freigabe' );
	}
}
$stored['supplement']['refund'] = true;
if ( 0 !== CancellationPolicy::automatic_fee( $cancelled ) ||
	null !== CancellationPolicy::automatic_fee( array( 'status' => 'confirmed' ) + $direct ) ||
	null !== CancellationPolicy::automatic_fee( array( 'channel' => 'OTA' ) + $cancelled ) ) {
	throw new \RuntimeException( 'Automatik nur bei stornierter Direktbuchung' );
}
if ( 0 !== CancellationPolicy::booking_details( $direct )['total'] ) {
	throw new \RuntimeException( 'Kostenfreie Stornierung' );
}
$stored['rooms'][0]['last_free_date'] = '2025-12-31';
$details = CancellationPolicy::booking_details( $direct );
if ( 6400 !== CancellationPolicy::automatic_fee( $cancelled ) ) {
	throw new \RuntimeException( 'Historische Stornogebühr für Automatik' );
}
if ( 6400 !== $details['total'] || 11 !== $details['booking'] || 'damages' !== $details['tax'] ||
	null !== CancellationPolicy::booking_details( array( 'channel' => 'OTA' ) + $direct ) ) {
	throw new \RuntimeException( 'Historische Gebührenzuordnung' );
}
$direct['history'][] = $cw;
if ( null !== CancellationPolicy::booking_details( $direct ) ) {
	throw new \RuntimeException( 'Mehrdeutige Stornierung' );
}
echo "CancellationPolicy OK\n";
