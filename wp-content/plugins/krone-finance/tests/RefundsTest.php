<?php
namespace Krone\Finance;

if ( 'cli' !== PHP_SAPI || defined( 'ABSPATH' ) ) {
	exit;
}
define( 'ABSPATH', dirname( __DIR__ ) );
require_once __DIR__ . '/../includes/Finance.php';
require_once __DIR__ . '/../includes/Events.php';
require_once __DIR__ . '/../includes/Refunds.php';
require_once __DIR__ . '/../includes/StripeReadOnly.php';
require_once __DIR__ . '/../includes/CancellationPolicy.php';
require_once __DIR__ . '/../includes/CancellationSnapshot.php';

function get_option( $key, $default ) {
	return 'krone_finance_cancellation_1' === $key ? ( $GLOBALS['snapshot'] ?? $default ) : $default;
}

function wp_json_encode( $data ): string {
	return json_encode( $data, JSON_THROW_ON_ERROR );
}

function refund_check( bool $ok, string $test ): void {
	if ( ! $ok ) {
		throw new \RuntimeException( $test );
	}
	echo $test . " OK\n";
}

// Build both the native history and its local journal representation without a database.
function refund_case( array $events, int $total, int $paid, int $returned = 0, array $extra = array() ): array {
	$row = $extra + array(
		'id' => 1, 'currency' => 'EUR', 'status' => 'confirmed', 'total' => $total,
		'totpaid' => $paid, 'refund' => $returned, 'history' => array(),
	);
	$journal = array();
	foreach ( $events as $index => $event ) {
		[ $type, $value, $amount, $reference, $status ] = $event + array( 2 => null, 3 => null, 4 => 'succeeded' );
		$history = array(
			'id' => $index + 1, 'idorder' => 1, 'type' => $type, 'dt' => '2026-01-01 10:00:00',
			'total' => $value, 'totpaid' => $paid, 'previous_id' => $index, 'chcurrency' => 'EUR',
			'previous_total' => $events[ $index - 1 ][1] ?? null, 'previous_paid' => null,
			'data' => json_encode( array( 'amount_paid' => $amount, 'payment_intent' => $reference, 'status' => $status ) ),
		);
		$row['history'][] = $history;
		$journal[] = array( 'id' => $index + 1 ) + Events::entry( $history, true );
	}
	$row['finance'] = Finance::analyse( $row );
	return array( $row, array_reverse( $journal ) );
}

$initial = array( array( 'NC', 330 ), array( 'P0', 330, 330, 'pi_first' ) );
$reduced = array_merge( $initial, array( array( 'MW', 160 ) ) );
$single = Refunds::overview( ...refund_case( $reduced, 160, 330 ) );
refund_check( 17000 === $single['need'] && ! $single['review'] && 33000 === $single['payments'][2]['amount'], 'A single payment' );
foreach ( array( 0 => 33000, 80 => 25000 ) as $fee => $need ) {
	$cancel = Refunds::overview( ...refund_case( $initial, 330, 330, 0, array( 'status' => 'cancelled', 'canc_fee' => $fee ) ) );
	refund_check( $need === $cancel['need'] && ! $cancel['review'], "Cancellation fee $fee" );
}
$multiple = array(
	array( 'NC', 160 ), array( 'P0', 160, 160, 'pi_one' ),
	array( 'MW', 240 ), array( 'PN', 240, 80, 'pi_two' ),
	array( 'MW', 320 ), array( 'PN', 320, 80, 'pi_three' ),
);
$settled = Refunds::overview( ...refund_case( $multiple, 320, 320 ) );
refund_check( 0 === $settled['need'] && array( 16000, 8000, 8000 ) === array_column( $settled['payments'], 'amount' ), 'Separate equal payments' );
$multiple[] = array( 'MW', 160 );
$overpaid = Refunds::overview( ...refund_case( $multiple, 160, 320 ) );
refund_check( 16000 === $overpaid['need'] && 0 === array_sum( array_column( $overpaid['payments'], 'refund' ) ), 'No automatic allocation' );
$multiple[] = array( 'RF', 160, 80 );
[ $row, $entries ] = refund_case( $multiple, 160, 240, 80 );
$unknown = Refunds::overview( $row, $entries );
refund_check( 8000 === $unknown['need'] && 8000 === $unknown['unassigned'] && $unknown['review'] &&
	0 === array_sum( array_column( $unknown['payments'], 'refund' ) ), 'No matching by amount' );
$entries[0]['parent_event_id'] = 4;
$linked = Refunds::overview( $row, $entries );
refund_check( 8000 === $linked['payments'][4]['refund'] && 0 === $linked['payments'][6]['refund'], 'Explicit journal parent' );
$entries[0]['transaction_reference'] = 'pi_three';
refund_check( 8000 === Refunds::overview( $row, $entries )['unassigned'], 'Conflicting parent' );
$entries[0]['parent_event_id'] = null;
$entries[0]['amount_minor'] = 8100;
$excess = Refunds::overview( $row, $entries );
refund_check( $excess['review'] && 8100 === $excess['unassigned'] && 0 === $excess['payments'][6]['refund'], 'Refund exceeds original payment' );
$entries[0]['amount_minor'] = 8000;
$entries[0]['provider'] = 'other.php';
refund_check( 8000 === Refunds::overview( $row, $entries )['unassigned'], 'Conflicting payment provider' );
$native = array_merge( $reduced, array( array( 'RF', 160, 170 ) ) );
$unlinked = Refunds::overview( ...refund_case( $native, 160, 160, 170 ) );
refund_check( $unlinked['review'] && 17000 === $unlinked['unassigned'] && 0 === $unlinked['payments'][2]['refund'], 'Single payment without refund reference' );
$parts = array_merge( $initial, array(
	array( 'MW', 280 ), array( 'RF', 280, 50, 'pi_first' ),
	array( 'MW', 160 ), array( 'RF', 160, 120, 'pi_first' ),
) );
$split = Refunds::overview( ...refund_case( $parts, 160, 160, 170 ) );
refund_check( 0 === $split['need'] && 17000 === $split['payments'][2]['refund'] && $split['review'], 'C local references only' );
$duplicate = array_merge( $initial, array( array( 'PN', 330, 330, 'pi_first' ) ) );
$repeat = Refunds::overview( ...refund_case( $duplicate, 330, 330 ) );
refund_check( 1 === count( $repeat['payments'] ) && 0 === $repeat['need'], 'Duplicate payment reference' );
$duplicate[2][2] = 50;
$conflict = Refunds::overview( ...refund_case( $duplicate, 330, 330 ) );
refund_check( $conflict['review'] && null === $conflict['need'], 'Conflicting payment amount' );
foreach ( array( 'failed', 'pending', 'unknown' ) as $state ) {
	$attempt = array_merge( $reduced, array( array( 'RF', 160, 170, 'pi_first', $state ) ) );
	$result = Refunds::overview( ...refund_case( $attempt, 160, 330 ) );
	refund_check( $result['review'] && null === $result['need'] && 0 === $result['payments'][2]['refund'], $state );
}
$ota = Refunds::overview( ...refund_case( $reduced, 160, 330, 0, array( 'channel' => 'Booking.com' ) ) );
refund_check( null === $ota['need'] && $ota['review'], 'OTA responsibility' );
refund_check( Refunds::overview( $row, null )['review'], 'Missing journal' );
foreach ( array( 'booking_id' => 2, 'currency' => 'USD', 'repeated_id' => 777 ) as $key => $value ) {
	[ $row, $entries ] = refund_case( $initial, 330, 330 );
	$entries[0][ $key ] = $value;
	$invalid = Refunds::overview( $row, $entries );
	refund_check( ! $invalid['payments'] && $invalid['review'], "Check $key" );
}

$charge = (object) array(
	'livemode' => false, 'payment_intent' => 'pi_example', 'currency' => 'eur', 'status' => 'succeeded',
	'captured' => true, 'amount_captured' => 16000, 'amount_refunded' => 5000,
);
$list = (object) array( 'data' => array( $charge ), 'has_more' => false );
$stripe = StripeReadOnly::amounts( $list, 'pi_example', 'EUR' );
$comparison = Refunds::compare( array( 'amount' => 16000, 'refund' => 0 ), $stripe );
refund_check( 11000 === $comparison['remaining'] && $comparison['differs'], 'Stripe partial refund' );
refund_check( ! Refunds::compare( $stripe, $stripe )['differs'], 'Stripe matching journal' );
foreach ( array( 'livemode' => true, 'currency' => 'usd', 'payment_intent' => 'pi_other', 'status' => 'pending',
	'captured' => false, 'amount_refunded' => 17000, 'amount_captured' => null ) as $field => $value ) {
	$changed = clone $charge;
	$changed->$field = $value;
	$list->data = array( $changed );
	refund_check( null === StripeReadOnly::amounts( $list, 'pi_example', 'EUR' ), "Stripe $field" );
}
$list->data = array( $charge, $charge );
refund_check( null === StripeReadOnly::amounts( $list, 'pi_example', 'EUR' ), 'Stripe ambiguous' );
$list->data = array( $charge );
$list->has_more = true;
refund_check( null === StripeReadOnly::amounts( $list, 'pi_example', 'EUR' ), 'Stripe incomplete' );

$overview = array( 'need' => 1000, 'review' => false );
$results = array( 7 => array( 'remaining' => 33000, 'differs' => false ) );
$proposal = Refunds::preview( $overview, $results, null, null );
refund_check( 1000 === $proposal['amount'] && 32000 === $proposal['remaining'] && 0 === $proposal['need'], 'Single proposal' );
$partial = Refunds::preview( $overview, $results, '7', '4,25' );
refund_check( 425 === $partial['amount'] && 575 === $partial['need'] && 32575 === $partial['remaining'], 'Partial preview' );
foreach ( array( '0', '-1', '10.01', '1,234', '', 'abc' ) as $bad ) {
	$invalid = Refunds::preview( $overview, $results, '7', $bad );
	refund_check( isset( $invalid['error'] ) && ! isset( $invalid['amount'] ), "Reject amount [$bad]" );
}
$results[8] = Refunds::compare( $stripe, $stripe );
$overview['need'] = 16000;
refund_check( ! isset( Refunds::preview( $overview, $results, null, null )['selection'] ), 'Manual selection' );
refund_check( ! isset( Refunds::preview( $overview, $results, '99', '1' )['amount'] ), 'Unknown payment' );
$capped = Refunds::preview( $overview, $results, '8', null );
refund_check( 11000 === $capped['amount'] && 5000 === $capped['need'] && 0 === $capped['remaining'], 'Prior refund limit' );
refund_check( isset( Refunds::preview( $overview, $results, '8', '110.01' )['error'] ), 'Above payment limit' );
foreach ( array( null, $comparison ) as $unclear ) {
	$results[8] = $unclear;
	refund_check( ! isset( Refunds::preview( $overview, $results, '7', null )['amount'] ), 'Unclear Stripe data' );
}
unset( $results[8] );
$overview['review'] = true;
refund_check( ! isset( Refunds::preview( $overview, $results, '7', null )['amount'] ), 'Journal review' );
$overview = array( 'need' => 0, 'review' => false );
refund_check( ! isset( Refunds::preview( $overview, $results, null, null )['amount'] ), 'No overpayment' );

$source = array( 'amount' => 14000, 'refund' => 7000, 'reference' => 'pi_external' );
$remote = array( 'charge' => 'ch_test', 'amount' => 14000, 'refund' => 12000 );
$known = (object) array(
	'id' => 're_known', 'amount' => 7000, 'status' => 'succeeded', 'currency' => 'eur',
	'payment_intent' => 'pi_external', 'charge' => 'ch_test',
);
$missing = (object) ( array( 'id' => 're_external', 'amount' => 5000 ) + (array) $known );
$matched = array_replace( $remote, array( 'refund' => 7000 ) );
$pending = (object) ( array( 'status' => 'pending' ) + (array) $missing );
refund_check( array() === Refunds::verified_receipts( $source, 'EUR', $matched, array( $known ), array( 're_known' => 7000 ) ), 'Prior refund verified' );
refund_check( null === Refunds::verified_receipts( $source, 'EUR', $matched, array( $known, $pending ), array( 're_known' => 7000 ) ),
	'Pending native receipt blocks another payout even when totals match' );
$match = static fn( $items ) => Refunds::external( $source, 'EUR', $remote, $items, array( 're_known' => 7000 ) );
refund_check( array( 're_external' => 5000 ) === $match( array( $known, $missing ) ), 'External partial refund by ID' );
$intent_refund = (object) ( array( 'id' => 'pyr_1UqYDPFde7GKNHBafLEG7P1K' ) + (array) $missing );
refund_check( array( 'pyr_1UqYDPFde7GKNHBafLEG7P1K' => 5000 ) === $match( array( $known, $intent_refund ) ),
	'PaymentIntent refund prefix matched' );
refund_check( array( 'pyr_1UqYDPFde7GKNHBafLEG7P1K' => 5000 ) ===
	Refunds::verified_receipts( $source, 'EUR', $remote, array( $known, $intent_refund ), array( 're_known' => 7000 ) ),
	'PaymentIntent refund prefix verified' );
refund_check( null === Refunds::verified_receipts( $source, 'EUR', $remote,
	array( $known, (object) ( array( 'id' => 'pyr_bad-id' ) + (array) $missing ) ), array( 're_known' => 7000 ) ),
	'Invalid refund identifier rejected' );
$equal = (object) ( array( 'id' => 're_equal', 'amount' => 2500 ) + (array) $missing );
$other = (object) ( array( 'id' => 're_other' ) + (array) $equal );
refund_check( array( 're_equal' => 2500, 're_other' => 2500 ) === $match( array( $equal, $known, $other ) ),
	'Equal external amounts matched by distinct IDs' );
refund_check( ! $match( array( $known, $equal ) ), 'Missing second receipt blocks batch' );
refund_check( ! $match( array( $known, $equal, $equal ) ), 'Repeated receipt cannot fill missing amount' );
refund_check( ! $match( array( $missing ) ) && ! $match( array( $known, $missing, $missing ) ), 'Incomplete or duplicate receipts' );
foreach ( array(
	array( 'status' => 'pending' ), array( 'status' => 'failed' ), array( 'currency' => 'usd' ),
	array( 'amount' => 4999 ), array( 'payment_intent' => 'pi_other' ), array( 'charge' => 'ch_other' ),
	array( 'livemode' => true ), array( 'metadata' => (object) array( 'kf_request' => 'own' ) ),
) as $bad ) {
	refund_check( ! $match( array( $known, (object) ( $bad + (array) $missing ) ) ), 'Reject external ' . key( $bad ) );
}

// Use the historical rate and actual journal order, without a gateway or database.
$snapshot = array(
	'ota' => false, 'timezone' => 'Europe/Berlin',
	'supplement' => array( 'refund' => true, 'base' => 'first_night', 'breakfast' => true, 'extras' => false, 'late' => '80', 'no_show' => '80' ),
	'rooms' => array( array( 'first_night_cents' => 8000, 'free_cancellation' => true, 'last_free_date' => '2026-01-01' ) ),
);
$automatic = static function ( array $events, int $total, int $paid, int $returned, int $fee ): array {
	[ $row, $entries ] = refund_case( $events, $total, $paid, $returned, array( 'status' => 'cancelled', 'canc_fee' => $fee ) );
	foreach ( $entries as &$entry ) {
		$entry['provider'] = 'stripe.php';
		if ( 'RF' === $entry['event_type'] ) {
			// Simulate an already confirmed and posted local refund.
			$entry['status'] = 'recorded';
			$entry['parent_event_id'] = 'pi_one' === $entry['transaction_reference'] ? 2 : 3;
		}
	}
	return array( $row, $entries );
};
$events = array( array( 'NC', 240 ), array( 'P0', 240, 240, 'pi_one' ), array( 'CW', 240 ) );
$stripe = array( 'pi_one' => array( 'amount' => 24000, 'refund' => 0 ) );
[ $row, $entries ] = $automatic( $events, 240, 240, 0, 0 );
$plan = Refunds::automatic_plan( $row, $entries, $stripe, false );
refund_check( 0 === $plan['fee'] && array( 2 => 24000 ) === $plan['allocations'], 'Automatic free cancellation' );
$snapshot['rooms'][0]['last_free_date'] = '2025-12-31';
refund_check( null === Refunds::automatic_plan( $row, $entries, $stripe, false ), 'Native fee conflicts with snapshot' );
foreach ( array( 'CB', 'RZ' ) as $type ) {
	$events[2][0] = $type;
	[ $row, $entries ] = $automatic( $events, 240, 240, 0, 64 );
	$plan = Refunds::automatic_plan( $row, $entries, $stripe, false );
	refund_check( 6400 === $plan['fee'] && 17600 === $plan['need'] && array( 2 => 17600 ) === $plan['allocations'], "Automatic $type" );
}
refund_check( null === Refunds::automatic_plan( $row, $entries, $stripe, true ), 'Pending operation' );
refund_check( null === Refunds::automatic_plan( $row, null, $stripe, false ), 'Missing journal' );
refund_check( null === Refunds::automatic_plan( $row, $entries, array(), false ), 'Missing Stripe comparison' );
$snapshot['supplement']['refund'] = false;
refund_check( null === Refunds::automatic_plan( $row, $entries, $stripe, false ), 'Disabled at booking' );
$snapshot['supplement']['refund'] = true;
$events = array( array( 'NC', 210 ), array( 'P0', 210, 140, 'pi_one' ), array( 'PN', 210, 70, 'pi_two' ), array( 'CB', 210 ) );
$stripe = array( 'pi_two' => array( 'amount' => 7000, 'refund' => 0 ), 'pi_one' => array( 'amount' => 14000, 'refund' => 0 ) );
[ $row, $entries ] = $automatic( $events, 210, 210, 0, 64 );
$plan = Refunds::automatic_plan( $row, $entries, $stripe, false );
refund_check( array( 2 => 14000, 3 => 600 ) === $plan['allocations'], 'Oldest payment first, fee retained once' );
$snapshot['rooms'][0]['last_free_date'] = '2026-01-01';
$events[] = array( 'RF', 210, 70, 'pi_one' );
$events[] = array( 'RF', 210, 70, 'pi_two' );
[ $row, $entries ] = $automatic( $events, 210, 70, 140, 0 );
$stripe['pi_one']['refund'] = 7000;
refund_check( null === Refunds::automatic_plan( $row, $entries, $stripe, false ), 'Mismatch on second payment blocks the whole plan' );
$stripe['pi_two']['refund'] = 7000;
$plan = Refunds::automatic_plan( $row, $entries, $stripe, false );
refund_check( 7000 === $plan['need'] && array( 2 => 7000 ) === $plan['allocations'], 'Only remaining partial payment' );
$snapshot['rooms'][0]['first_night_cents'] = 10000;
$events = array( array( 'NC', 330 ), array( 'P0', 330, 330, 'pi_one' ), array( 'RZ', 330 ), array( 'RF', 330, 250, 'pi_one' ) );
[ $row, $entries ] = $automatic( $events, 330, 80, 250, 80 );
$stripe = array( 'pi_one' => array( 'amount' => 33000, 'refund' => 25000 ) );
$plan = Refunds::automatic_plan( $row, $entries, $stripe, false );
refund_check( 0 === $plan['need'] && array() === $plan['allocations'], 'Settled fee requires no second refund' );
unset( $snapshot );
refund_check( null === Refunds::automatic_plan( $row, $entries, $stripe, false ), 'No historical settings' );
