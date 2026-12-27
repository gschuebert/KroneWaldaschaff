<?php
namespace Krone\Finance;

if ( 'cli' !== PHP_SAPI || defined( 'ABSPATH' ) ) {
	exit( 1 );
}
define( 'ABSPATH', __DIR__ );
define( 'ARRAY_A', 'ARRAY_A' );
require_once __DIR__ . '/../includes/CancellationPolicy.php';
require_once __DIR__ . '/../includes/GuestCancellation.php';
require_once __DIR__ . '/../includes/Finance.php';

final class RequestFixture {
	public static function getString( $name ) {
		return $GLOBALS['request'][ $name ] ?? '';
	}
}
class_alias( RequestFixture::class, 'VikRequest' );

final class BookingFixture {
	public static function getReservationModCanc() { return 3; }
	public static function getReservationModCancMin() { return 0; }
	public static function expiredBookingRevokeAccessDays() { return 0; }
	public static function bookings( $id ) { return 1 === $id ? array( $GLOBALS['row'] ) : array(); }
}
class_alias( BookingFixture::class, 'VikBooking' );
class_alias( BookingFixture::class, __NAMESPACE__ . '\VikBooking' );

final class MealFixture {
	public static function getInstance() { return new self(); }
	public function ratePlanMealIncluded( $room, $meal ) { return 'breakfast' === $meal && $room['breakfast_included']; }
}
class_alias( MealFixture::class, 'VBOMealplanManager' );

final class RefundOperations {
	public static function pending( $id ) { return $GLOBALS['pending']; }
}

function get_option( $key, $default ) { return $GLOBALS['options'][ $key ] ?? $default; }
function current_datetime() { return $GLOBALS['now']; }
function esc_html( $text ) { return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
function check_guest( $ok, $label ) {
	if ( ! $ok ) {
		throw new \RuntimeException( $label );
	}
	echo $label . " OK\n";
}

$wpdb = new class {
	public string $prefix = 'test_';
	private array $before = array();
	public function getPrefix() { return $this->prefix; }
	public function get_var( $sql ) { return 'SELECT @@in_transaction' === $sql ? '0' : null; }
	public function query( $sql ) {
		if ( 'START TRANSACTION' === $sql ) {
			$this->before = $GLOBALS['row'];
		} elseif ( 'ROLLBACK' === $sql ) {
			$GLOBALS['row'] = $this->before;
		} elseif ( 'COMMIT' !== $sql ) {
			throw new \LogicException( $sql );
		}
		return true;
	}
	public function update( $table, $values, $where ) {
		check_guest( 'test_vikbooking_orders' === $table && array( 'id' => 1, 'status' => 'confirmed', 'checked' => 0 ) === $where, 'Scoped fee update' );
		$GLOBALS['row']['canc_fee'] = $values['canc_fee'];
		return 1;
	}
	public function prepare( $query, $sid, $ts ) {
		if ( ! str_starts_with( $query, 'SELECT ' ) || ! str_contains( $query, 'BINARY sid = %s AND ts = %d' ) ) {
			throw new \LogicException( 'Unexpected query' );
		}
		return array( $sid, $ts );
	}
	public function get_results( $args, $mode ) {
		return array( 'test-link', 123 ) === $args ? array( $GLOBALS['order'] ) : array();
	}
};
$pending = null;
$env = 'production';
$request = array( 'view' => 'booking', 'sid' => 'test-link', 'ts' => '123' );
$now = new \DateTimeImmutable( '2027-01-08 10:00:00 UTC' );
$order = array(
	'id' => 1, 'checked' => '0', 'roomsnum' => 1, 'checkin' => $now->modify( '+5 hours' )->getTimestamp(),
	'checkout' => $now->modify( '+3 days' )->getTimestamp(),
);
$row = array(
	'id' => 1, 'status' => 'confirmed', 'currency' => 'EUR', 'finance' => array( 'balance' => 0, 'net' => 21000 ),
);
$options = array(
	'krone_finance_cancellation_1' => array(
		'arrival' => '2027-01-08', 'timezone' => 'Europe/Berlin', 'ota' => false,
		'supplement' => array( 'base' => 'first_night', 'late' => '80', 'breakfast' => false, 'extras' => false ),
		'rooms' => array( array(
			'first_night_cents' => 7000, 'breakfast_included' => true, 'meal_plans' => null, 'adults' => 1, 'children' => 0,
			'free_cancellation' => true, 'last_free_date' => '2027-01-07',
		) ),
	),
	'steuer2027_prices_1' => array( array( 'id' => 1, 'cost' => 850 ), array( 'id' => 2, 'cost' => 150 ) ),
);
$preview = static fn() => GuestCancellation::append_preview( 'Original', 'vikbooking' );
$initial_options = $options;
$html = $preview();
check_guest( str_starts_with( $html, 'Original' ) && str_contains( $html, '48,00 €' ) && str_contains( $html, '162,00 €' ),
	'Breakfast excluded, first night only' );
check_guest( ! str_contains( $html, '<form' ) && ! str_contains( $html, 'test-link' ) && ! str_contains( $html, 'Vorschau' ),
	'No confirmation outside the local environment' );
foreach ( array(
	'2027-01-07 22:59:59' => false, '2027-01-07 23:00:00' => true,
	'2027-01-08 22:59:59' => true, '2027-01-08 23:00:00' => false,
) as $utc => $visible ) {
	check_guest( $visible === ( null !== GuestCancellation::preview( $row + $order, new \DateTimeImmutable( "$utc UTC" ) ) ), $utc );
}
foreach ( array( -1, 1, 2 ) as $status ) {
	$order['checked'] = $status;
	check_guest( 'Original' === $preview(), "Registration $status" );
}
$order['checked'] = 0;
foreach ( array( 'view', 'ts', 'sid' ) as $field ) {
	$old = $request[ $field ];
	$request[ $field ] = 'ts' === $field ? '124' : 'wrong';
	check_guest( 'Original' === $preview(), "Wrong $field" );
	$request[ $field ] = $old;
}
foreach ( array( 'status' => 'cancelled', 'channel' => 'OTA', 'idorderota' => 12, 'checkin' => 1, 'roomsnum' => 2 ) as $field => $value ) {
	check_guest( null === GuestCancellation::preview( array( $field => $value ) + $row + $order, $now ), "Reject $field" );
}
$pending = array( 'open' => true );
check_guest( 'Original' === $preview(), 'Pending refund' );
$pending = null;
$row['finance']['net'] = 14000;
check_guest( str_contains( $preview(), '92,00 €' ), 'Earlier refund deducted' );
$row['finance']['net'] = 2000;
check_guest( str_contains( $preview(), '28,00 €' ) && str_contains( $preview(), '>0,00 €<' ), 'Underpayment' );
$row['finance']['balance'] = null;
check_guest( 'Original' === $preview(), 'Unclear balance' );
$row['finance']['balance'] = 0;
$options['krone_finance_cancellation_1']['supplement']['free'] = true;
check_guest( 'Original' === $preview(), 'Free rate' );
$options['krone_finance_cancellation_1']['supplement']['free'] = false;
unset( $options['steuer2027_prices_1'] );
check_guest( 'Original' === $preview(), 'Missing meal prices' );
$options = array();
check_guest( 'Original' === $preview(), 'Missing historical policy' );

final class FactoryFixture {
	public static function getDbo() { return $GLOBALS['wpdb']; }
}
class_alias( FactoryFixture::class, 'JFactory' );

final class ReservationFixture {
	private array $data;
	public function setCaller( $label ) {}
	public function setHistoryData( $data ) { $this->data = $data; }
	public function getError() { return $GLOBALS['sync_error']; }
	public function delete( $args ) {
		if ( array( 'booking_id' => 1, 'purge_remove' => false ) !== $args ) {
			throw new \LogicException();
		}
		++$GLOBALS['calls'];
		$GLOBALS['row']['status'] = 'cancelled';
		$GLOBALS['row']['history'][] = array( 'id' => 3, 'data' => json_encode( $this->data ) );
		return true;
	}
}
class_alias( ReservationFixture::class, 'VBOModelReservation' );
final class Journal {
	public static function read( $id ) {
		return $GLOBALS['journal_ok'] ? array( array( 'event_type' => 'CB', 'status' => 'recorded', 'history_id' => 3 ) ) : array();
	}
}
final class StripeRefund {
	public static function backend_cancellation( int $id ): void {
		$GLOBALS['payout'][] = $id;
		if ( $GLOBALS['payout_ok'] ) {
			$GLOBALS['row']['finance']['balance'] = 0;
		}
	}
}
function wp_get_environment_type() { return $GLOBALS['env']; }
function wp_nonce_field( $action, $name, $referer ) { $GLOBALS['nonce'] = $action; }
function wp_verify_nonce( $nonce, $action ) { return $nonce === $action; }
function wp_die( $message, $title, $args ) { $GLOBALS['message'] = $message; $GLOBALS['response'] = $args['response']; }

$env = 'local';
$options = $initial_options;
$options['krone_finance_cancellation_1']['rooms'][0]['first_night_cents'] = 10000;
$options['krone_finance_cancellation_1']['supplement']['refund'] = true;
$row['finance']['net'] = 22000;
$confirmed = $row;
$calls = 0;
$sync_error = false;
$journal_ok = true;
$payout = array();
$payout_ok = true;
$html = $preview();
check_guest( str_contains( $html, '<dialog' ) && str_contains( $html, 'Verbindlich stornieren' ) &&
	str_contains( $html, '72,00 €' ) && str_contains( $html, '148,00 €' ) &&
	str_contains( $html, 'erfolgt automatisch über das ursprünglich verwendete Zahlungsmittel' ), 'Confirmation and amounts' );
$submit = static function ( $token ) {
	$GLOBALS['message'] = null;
	$result = GuestCancellation::cancel( $token );
	$GLOBALS['message'] = $result[1];
	return 'ok' === $result[0] ? 200 : 409;
};
$_SERVER['REQUEST_METHOD'] = 'GET';
GuestCancellation::submit();
check_guest( 0 === $calls && 'confirmed' === $row['status'], 'GET ignored' );
$_SERVER['REQUEST_METHOD'] = 'POST';
check_guest( 409 === $submit( 'invalid' ), 'Invalid confirmation' );
$row['finance']['net'] = 21000;
check_guest( 409 === $submit( $nonce ), 'Changed payment' );
$row['finance']['net'] = 22000;
$order['checked'] = 1;
check_guest( 409 === $submit( $nonce ) && 0 === $calls, 'Check-in after preview' );
$order['checked'] = 0;
$sync_error = true;
check_guest( 409 === $submit( $nonce ) && 'confirmed' === $row['status'] && ! isset( $row['canc_fee'] ), 'Sync failure rolls back' );
$sync_error = false;
$journal_ok = false;
check_guest( 409 === $submit( $nonce ) && 'confirmed' === $row['status'] && ! isset( $row['canc_fee'] ), 'Journal failure rolls back' );
$journal_ok = true;
$row['finance']['balance'] = 14800;
check_guest( 200 === $submit( $nonce ) && 'cancelled' === $row['status'] && '72.00' === $row['canc_fee'] &&
	22000 === $row['finance']['net'] && array( 1 ) === $payout && 0 === $row['finance']['balance'] &&
	str_contains( $GLOBALS['message'], '148,00 €' ) && str_contains( $GLOBALS['message'], 'veranlasst' ) &&
	! str_contains( $GLOBALS['message'], 'nach Prüfung' ), 'Cancellation with automatic refund' );
check_guest( 409 === $submit( $nonce ) && 3 === $calls && array( 1 ) === $payout, 'Repeated confirmation rejected' );

// Without the refund opt-in the cancellation stays valid, the payout is left to staff.
$row = $confirmed;
$row['finance']['balance'] = 14800;
$options['krone_finance_cancellation_1']['supplement']['refund'] = false;
$calls = 0;
$payout = array();
$payout_ok = false;
$preview();
$manual = $GLOBALS['nonce'];
check_guest( 200 === $submit( $manual ) && 'cancelled' === $row['status'] && array( 1 ) === $payout &&
	str_contains( $GLOBALS['message'], 'nach Prüfung' ) && str_contains( $GLOBALS['message'], '148,00 €' ),
	'Manual refund announced' );

// Paid less than the fee: the cancellation remains valid, the difference stays open.
$row = $confirmed;
$row['finance']['net'] = 2000;
$row['finance']['balance'] = -5200;
$options['krone_finance_cancellation_1']['supplement']['refund'] = true;
$calls = 0;
$payout = array();
$preview();
$underpaid = $GLOBALS['nonce'];
check_guest( 200 === $submit( $underpaid ) && 'cancelled' === $row['status'] && array() === $payout &&
	str_contains( $GLOBALS['message'], '52,00 €' ), 'Underpayment notice' );

// After the redirect the booking page shows the result inside the site's own layout.
$row = $confirmed;
$row['status'] = 'cancelled';
$row['canc_fee'] = '72.00';
$row['finance']['net'] = 22000;
$row['finance']['balance'] = 0;
$request['kf_cancelled'] = 'ok';
$after = $preview();
check_guest( str_starts_with( $after, 'Original' ) && str_contains( $after, 'Ihre Reservierung wurde storniert' ) &&
	str_contains( $after, '148,00 €' ) && str_contains( $after, 'veranlasst' ) &&
	! str_contains( $after, '<form' ), 'Result notice after redirect' );
$request['kf_cancelled'] = 'error';
check_guest( str_contains( $preview(), 'konnte nicht bestätigt werden' ), 'Failure notice after redirect' );
unset( $request['kf_cancelled'] );
