<?php
namespace Krone\Finance;

if ( 'cli' !== PHP_SAPI || ! defined( 'ABSPATH' ) || 'local' !== wp_get_environment_type() ) {
	exit;
}

function balance_check( bool $ok, string $test ): void {
	if ( ! $ok ) {
		throw new \RuntimeException( $test );
	}
	echo $test . " OK\n";
}

// No order is saved. Use the installed booking registry and an existing payment method ID only.
global $wpdb;
$payment_id = $wpdb->get_var( "SELECT id FROM {$wpdb->prefix}vikbooking_gpayments WHERE published = 1 ORDER BY id LIMIT 1" );
balance_check( (int) $payment_id > 0, 'Published payment method available' );
$rooms = array( array( 'idroom' => 1, 'optionals' => '', 'adults' => 1, 'children' => 0 ) );
$order = array(
	'id' => 999999999, 'sid' => 'kfsynthetic', 'ts' => 1797000000, 'idpayment' => $payment_id . '=Test',
	'status' => 'confirmed', 'currency' => 'EUR', 'total' => '240.00', 'totpaid' => '160.00',
	'paymcount' => 1, 'payable' => 0, 'tot_damage_dep' => 0, 'idorderota' => null, 'channel' => '',
	'checkin' => time() + 10 * DAY_IN_SECONDS, 'checkout' => time() + 11 * DAY_IN_SECONDS, 'days' => 1,
);
$event = static function ( string $type, int $total, int $paid = 0 ): array {
	return array(
		'type' => $type, 'dt' => '2026-01-01 10:00:00', 'total' => $total,
		'data' => wp_json_encode( array( 'amount_paid' => $paid, 'payment_intent' => 'pi_test_' . $type, 'status' => 'succeeded' ) ),
	);
};
$order['history'] = array( $event( 'NC', 160 ), $event( 'P0', 160, 160 ), $event( 'MB', 240 ) );
$finance = Finance::analyse( $order );
$balance = VikBooking::payment_balance( $finance, $order, $rooms );
balance_check( 8000 === $balance['amount'], 'B outstanding amount' );
$days = (int) \VBOFactory::getConfig()->get( 'depbalancedays' );
if ( ! \VikBooking::multiplePayments() ) {
	balance_check( '' === $balance['url'] && str_contains( $balance['notice'], 'deaktiviert' ), 'Multiple payments disabled' );
} elseif ( $days > 0 && strtotime( "-$days days", $order['checkin'] ) > time() ) {
	balance_check( '' === $balance['url'] && str_contains( $balance['notice'], 'möglich ab' ), 'Before payment window' );
} else {
	$link = \VBOBookingRegistry::getInstance( $order, $rooms )->getBookingLink();
	balance_check( '' !== $link && $link === $balance['url'] && '' === $balance['notice'], 'Native booking link' );
	$cents = array( 'total' => '330.00', 'totpaid' => '100.05' ) + $order;
	$cents['history'] = array( $event( 'NC', 330 ), $event( 'P0', 330 ) );
	$cents['history'][1]['data'] = '{"amount_paid":"100.05","payment_intent":"pi_test_deposit"}';
	$deposit = VikBooking::payment_balance( Finance::analyse( $cents ), $cents, $rooms );
	balance_check( 22995 === $deposit['amount'] && $link === $deposit['url'], 'N03 deposit in cents' );
	$small = array( 'total' => '160.01' ) + $order;
	$small['history'][2]['total'] = '160.01';
	$cent = VikBooking::payment_balance( Finance::analyse( $small ), $small, $rooms );
	balance_check( 1 === $cent['amount'] && $link === $cent['url'], 'One cent native balance' );
	foreach ( array( 'idpayment' => '', 'paymcount' => 0, 'sid' => '', 'ts' => 0 ) as $key => $value ) {
		$missing = VikBooking::payment_balance( $finance, array( $key => $value ) + $order, $rooms );
		balance_check( '' === $missing['url'] && '' !== $missing['notice'], 'Missing ' . $key );
	}
}
$changed = VikBooking::payment_balance( $finance, array( 'total' => '240.01' ) + $order, $rooms );
balance_check( '' === $changed['url'] && str_contains( $changed['notice'], 'abzugleichen' ), 'Mismatched balance' );
foreach ( array(
	'OTA' => array( 'channel' => 'Booking.com', 'idorderota' => 'test' ),
	'Cancelled' => array( 'status' => 'cancelled', 'canc_fee' => 200 ),
	'Damage deposit' => array( 'tot_damage_dep' => 40 ),
	'Custom payable' => array( 'payable' => 25 ),
	'Overpaid' => array( 'total' => 120 ),
	'Unclear history' => array( 'history' => array() ),
) as $label => $change ) {
	$case = $change + $order;
	balance_check( null === VikBooking::payment_balance( Finance::analyse( $case ), $case, $rooms ), $label );
}
$order['history'][] = $event( 'PN', 240, 80 );
$order['totpaid'] = 240;
$order['paymcount']++;
$settled = Finance::analyse( $order );
balance_check( 0 === $settled['balance'] && null === VikBooking::payment_balance( $settled, $order, $rooms ), 'B settled' );
