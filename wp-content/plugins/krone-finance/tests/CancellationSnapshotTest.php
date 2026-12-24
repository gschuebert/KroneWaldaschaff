<?php
namespace Krone\Finance;

if ( 'cli' !== PHP_SAPI || defined( 'ABSPATH' ) ) {
	exit;
}
define( 'ABSPATH', __DIR__ );
define( 'ARRAY_A', 'ARRAY_A' );
require_once __DIR__ . '/../includes/Finance.php';
require_once __DIR__ . '/../includes/CancellationPolicy.php';
require_once __DIR__ . '/../includes/CancellationSnapshot.php';

final class TestMeals {
	public static function getInstance() { return new self(); }
	public function ratePlanMealIncluded( $room, $meal ) {
		return ! empty( $room['breakfast_included'] ) || str_contains( (string) $room['meal_plans'], $meal );
	}
}
class_alias( TestMeals::class, 'VBOMealplanManager' );
function wp_timezone() { return new \DateTimeZone( 'Europe/Berlin' ); }
function get_option( $key, $default = false ) { return $GLOBALS['options'][ $key ] ?? $default; }
function add_option( $key, $value, $unused, $autoload ) {
	if ( false !== $autoload || isset( $GLOBALS['options'][ $key ] ) ) {
		throw new \RuntimeException( 'Mehrfachspeicherung oder Autoload' );
	}
	$GLOBALS['options'][ $key ] = $value;
	return true;
}
$wpdb = new class {
	public $prefix = 'test_';
	public $text = 'Original';
	public function prepare( $query, $id ) { return sprintf( $query, $id ); }
	public function get_var( $query ) { return '0'; }
	public function get_row( $query, $mode ) {
		return array( 'days' => 3, 'roomsnum' => 2, 'channel' => '', 'checkin' => strtotime( '2026-03-29T22:30:00Z' ) );
	}
	public function get_results( $query, $mode ) {
		return array(
			array( 'free_cancellation' => 1, 'canc_deadline' => 1, 'canc_policy' => $this->text,
				'idroom' => 7, 'idtar' => 11, 'room_cost' => '300.00', 'adults' => 2, 'children' => 0,
				'breakfast_included' => 0, 'meal_plans' => '["breakfast"]' ),
			array( 'free_cancellation' => 0, 'canc_deadline' => 0,
				'idroom' => 8, 'idtar' => 12, 'room_cost' => '240.00', 'adults' => 1, 'children' => 0,
				'breakfast_included' => 0, 'meal_plans' => null ),
		);
	}
};
$options = array( CancellationPolicy::OPTION => array(
	'refund' => true,
	'late_tax' => 'damages', 'no_show_tax' => 'taxable',
	'late' => '80', 'no_show' => '80', 'base' => 'first_night', 'breakfast' => false, 'extras' => false,
) );
$event = (object) array( 'idorder' => 1, 'id' => 1, 'type' => 'NP' );
$rates = array(
	1 => array( array( 'idroom' => 7, 'id' => 11, 'days' => 3, 'cost' => 300, 'origdailycost' => 100,
		'affdayslist' => array( '1-30-3' => 90, '2-31-3' => 110 ) ) ),
	2 => array( array( 'idroom' => 8, 'id' => 12, 'days' => 3, 'cost' => 240 ) ),
);
CancellationSnapshot::capture( $event, $rates );
$wpdb->text = 'Geändert';
$options[ CancellationPolicy::OPTION ]['late'] = '40';
$options[ CancellationPolicy::OPTION ]['refund'] = false;
$options[ CancellationPolicy::OPTION ]['late_tax'] = 'taxable';
$options[ CancellationPolicy::OPTION ]['no_show_tax'] = 'damages';
$event->type = 'NC';
CancellationSnapshot::capture( $event );
$first = get_option( 'krone_finance_cancellation_1' );
if ( array( 9000, 8000 ) !== array_column( $first['rooms'], 'first_night_cents' ) ||
	array( 2, 1 ) !== array_column( $first['rooms'], 'adults' ) ||
	array( '["breakfast"]', null ) !== array_column( $first['rooms'], 'meal_plans' ) ) {
	throw new \RuntimeException( 'Erste Nacht, Belegung und Mahlzeiten' );
}
if ( 'Original' !== $first['rooms'][0]['canc_policy'] || '80' !== $first['supplement']['late'] ||
	'2026-03-29' !== $first['rooms'][0]['last_free_date'] || isset( $first['rooms'][1]['last_free_date'] ) ) {
	throw new \RuntimeException( 'Tarifbestand und Kalendertag' );
}
$event->idorder = 2;
$event->type = 'NO';
CancellationSnapshot::capture( $event, $rates );
$ota = get_option( 'krone_finance_cancellation_2' );
if ( ! $ota['ota'] || null !== $ota['supplement'] || isset( $ota['rooms'][0]['canc_policy'] ) || isset( $ota['rooms'][0]['first_night_cents'] ) ) {
	throw new \RuntimeException( 'OTA-Trennung' );
}
$event->type = 'NC';
$event->idorder = 7;
CancellationSnapshot::capture( $event, $rates );
$rates[1][0]['affdayslist']['1-30-3'] = 120;
$rates[2][0]['id'] = 99;
foreach ( array( 3 => $rates, 4 => array() ) as $id => $invalid ) {
	$event->idorder = $id;
	CancellationSnapshot::capture( $event, $invalid );
	if ( array( null, null ) !== array_column( get_option( 'krone_finance_cancellation_' . $id )['rooms'], 'first_night_cents' ) ) {
		throw new \RuntimeException( 'Unklare Preise' );
	}
}
$storno = (object) array( 'type' => 'CB', 'idorder' => 1, 'dt' => '2026-03-29 22:00:00' );
if ( null !== CancellationSnapshot::fee_for_event( $storno ) ) {
	throw new \RuntimeException( 'Frühstückspreise fehlen' );
}
$options['steuer2027_prices_1'] = array( array( 'id' => 1, 'cost' => 850 ), array( 'id' => 2, 'cost' => 150 ) );
$no_show = clone $storno;
$no_show->type = 'RZ';
if ( 'damages' !== CancellationSnapshot::tax_for_event( $storno ) || 'taxable' !== CancellationSnapshot::tax_for_event( $no_show ) ) {
	throw new \RuntimeException( 'Historische Steuerzuordnung' );
}
$legacy = clone $storno;
$legacy->idorder = 6;
$options['steuer2027_prices_6'] = $options['steuer2027_prices_1'];
$options['krone_finance_cancellation_6'] = $first;
$old = &$options['krone_finance_cancellation_6']['supplement'];
unset( $old['late_tax'], $old['no_show_tax'] );
$old['tax'] = 'taxable';
if ( 12000 !== CancellationSnapshot::fee_for_event( $legacy ) || null !== CancellationSnapshot::tax_for_event( $legacy ) ) {
	throw new \RuntimeException( 'Altbestand ohne Zuordnung' );
}
$old['late_tax'] = 'taxable';
$old['free'] = true;
if ( null !== CancellationSnapshot::tax_for_event( $legacy ) ) {
	throw new \RuntimeException( 'Kostenfreies Storno' );
}
// The first room includes two breakfasts. The second has no meal plan.
if ( 12000 !== CancellationSnapshot::fee_for_event( $storno ) ) {
	throw new \RuntimeException( 'Historischer Prozentsatz und Frühstück je Zimmer' );
}
$options['steuer2027_prices_2'] = array( array( 'id' => 1, 'cost' => 950 ), array( 'id' => 2, 'cost' => 250 ) );
$storno->idorder = 2;
if ( null !== CancellationSnapshot::fee_for_event( $storno ) ) {
	throw new \RuntimeException( 'OTA-Gebühr' );
}
$options['krone_finance_cancellation_5'] = $first;
$options['steuer2027_prices_5'] = $options['steuer2027_prices_2'];
$storno->idorder = 5;
if ( 11680 !== CancellationSnapshot::fee_for_event( $storno ) ) {
	throw new \RuntimeException( 'Geänderte Frühstückspreise für neue Buchung' );
}
$storno->idorder = 1;
if ( 12000 !== CancellationSnapshot::fee_for_event( $storno ) ) {
	throw new \RuntimeException( 'Preisänderung bei Altbuchung' );
}
$example = &$options['krone_finance_cancellation_5']['rooms'];
$example[0]['first_night_cents'] = 12000;
$example[1]['breakfast_included'] = 1;
$options['steuer2027_prices_5'] = $options['steuer2027_prices_1'];
$storno->idorder = 5;
$details = CancellationSnapshot::details_for_event( $storno );
$options['steuer2027_prices_7'] = $options['steuer2027_prices_1'];
$new_booking = clone $storno;
$new_booking->idorder = 7;
if ( null === CancellationSnapshot::fee_for_event( $new_booking ) || null !== CancellationSnapshot::automatic_fee_for_event( $new_booking ) ) {
	throw new \RuntimeException( 'Deaktivierte Automatik für neue Buchung' );
}
$historical = clone $storno;
$historical->idorder = 1;
if ( 12000 !== CancellationSnapshot::automatic_fee_for_event( $historical ) ) {
	throw new \RuntimeException( 'Historische Automatik überschrieben' );
}
unset( $options['krone_finance_cancellation_5']['supplement']['refund'] );
if ( null !== CancellationSnapshot::automatic_fee_for_event( $storno ) ) {
	throw new \RuntimeException( 'Fehlende historische Automatik' );
}
if ( '2026-03-30' !== $details['date'] || 'damages' !== $details['tax'] || '80' !== $details['percent'] ||
	5 !== $details['booking'] || array( 12000, 8000 ) !== array_column( $details['lines'], 'night' ) ||
	array( 2000, 1000 ) !== array_column( $details['lines'], 'breakfast' ) ||
	array( 10000, 7000 ) !== array_column( $details['lines'], 'base' ) ||
	array( 8000, 5600 ) !== array_column( $details['lines'], 'fee' ) ) {
	throw new \RuntimeException( 'Historische Belegpositionen' );
}
if ( 13600 !== CancellationSnapshot::fee_for_event( $storno ) ) {
	throw new \RuntimeException( 'Einzel- und Doppelzimmer mit Frühstück' );
}
$example[0]['children'] = 1;
if ( null !== CancellationSnapshot::fee_for_event( $storno ) ) {
	throw new \RuntimeException( 'Ungeklärter Kinderanteil' );
}
echo "CancellationSnapshot OK\n";
