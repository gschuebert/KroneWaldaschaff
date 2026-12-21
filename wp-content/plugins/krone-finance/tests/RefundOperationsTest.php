<?php
namespace Krone\Finance;

if ( 'cli' !== PHP_SAPI || ! defined( 'ABSPATH' ) || 'local' !== wp_get_environment_type() || ! get_current_user_id() ) {
	exit( 1 );
}

global $wpdb;
$base = $wpdb->prefix . 'vikbooking_';
$journal = Database::table();
$prefix = 'kf_test_' . bin2hex( random_bytes( 5 ) ) . '_';
// Route both the VikBooking adapter and wpdb to the same connection-local fixtures.
$isolate = static function ( $sql ) use ( $wpdb, $prefix, $journal ) {
	$sql = str_replace( "CREATE TABLE IF NOT EXISTS $journal (", "CREATE TEMPORARY TABLE $journal (", $sql );
	$sql = str_replace( array( $wpdb->prefix . 'vikbooking_', $wpdb->prefix . 'krone_finance_' ),
		array( $prefix . 'vikbooking_', $prefix . 'krone_finance_' ), $sql );
	if ( ! preg_match( '/^(SELECT |SHOW |DESCRIBE |START TRANSACTION$|ROLLBACK$|COMMIT$|(CREATE TEMPORARY TABLE|INSERT INTO|UPDATE) ' . chr( 96 ) . '?' . $prefix . ')/i', trim( $sql ) ) ) {
		throw new \RuntimeException( 'Unexpected test SQL' );
	}
	return $sql;
};
$check = static function ( bool $ok, string $test ) {
	if ( ! $ok ) {
		throw new \RuntimeException( $test );
	}
	echo $test . " OK\n";
};
$reject = static function ( callable $call, string $test ) use ( $check ) {
	try {
		$call();
	} catch ( \RuntimeException $error ) {
		$check( 'Unexpected test SQL' !== $error->getMessage(), $test );
		return;
	}
	throw new \RuntimeException( $test );
};
add_filter( 'query', $isolate, 9999 );
try {
	Database::install_refund_operations( true );
	Database::install();
	$schema = array(
		'orders' => 'id int PRIMARY KEY, status varchar(20), total decimal(12,2), totpaid decimal(12,2), refund decimal(12,2), canc_fee int, payable int, tot_damage_dep int, channel varchar(10), idorderota int, idpayment int, chcurrency char(3)',
		'orderhistory' => 'id int AUTO_INCREMENT PRIMARY KEY, idorder int, dt datetime, type char(2), descr text, total decimal(12,2), totpaid decimal(12,2), data text',
		'config' => 'param varchar(40), setting varchar(40)',
		'invoices' => 'id int, idorder int, number int',
	);
	foreach ( $schema as $name => $columns ) {
		$check( false !== $wpdb->query( "CREATE TEMPORARY TABLE $base$name ($columns) ENGINE=InnoDB" ), $name );
	}
	$wpdb->query( "INSERT INTO {$base}orders (id,status,total,totpaid,refund,chcurrency) VALUES (1,'confirmed',320,330,0,'EUR')" );
	foreach ( array( 'NC' => 330, 'P0' => 330, 'MB' => 320 ) as $type => $total ) {
		$wpdb->insert( $base . 'orderhistory', array(
			'idorder' => 1, 'type' => $type, 'dt' => '2020-01-01 10:00:00', 'total' => $total,
			'totpaid' => 'NC' === $type ? 0 : 330,
			'data' => 'P0' === $type ? wp_json_encode( array( 'amount_paid' => 330, 'payment_intent' => 'pi_test', 'driver' => 'stripe.php' ) ) : null,
		) );
	}
	foreach ( VikBooking::history() as $row ) {
		Journal::save( Events::entry( $row, true ) );
	}
	$key = wp_generate_uuid4();
	$receipt = (object) array(
		'metadata' => (object) array( 'kf_request' => $key ), 'id' => 're_first', 'status' => 'succeeded',
		'payment_intent' => 'pi_test', 'amount' => 425, 'currency' => 'eur', 'livemode' => false,
	);
	$reject( fn() => RefundOperations::reserve( $key, 1, 2, 1001 ), 'Above overpayment' );
	RefundOperations::reserve( $key, 1, 2, 425 );
	$reject( fn() => RefundOperations::reserve( wp_generate_uuid4(), 1, 2, 425 ), 'Concurrent reservation' );
	foreach ( array( 'livemode' => true, 'status' => 'pending', 'amount' => 426, 'currency' => 'usd', 'payment_intent' => 'pi_wrong' ) as $field => $bad ) {
		$invalid = clone $receipt;
		$invalid->$field = $bad;
		$reject( fn() => RefundOperations::confirm( $key, $invalid ), "Reject $field" );
	}
	$reject( fn() => RefundOperations::post( $key ), 'Unconfirmed' );
	RefundOperations::confirm( $key, $receipt );
	$wpdb->query( "UPDATE {$base}orders SET total = 321 WHERE id = 1" );
	$reject( fn() => RefundOperations::post( $key ), 'Stale booking' );
	$wpdb->query( "UPDATE {$base}orders SET total = 320 WHERE id = 1" );
	$hook = 'vikbooking_after_save_booking_history';
	$callback = array( Events::class, 'capture' );
	$check( remove_action( $hook, $callback, 10 ), 'Journal hook registered' );
	try {
		$reject( fn() => RefundOperations::post( $key ), 'Missing journal' );
	} finally {
		add_action( $hook, $callback, 10, 2 );
	}
	$check( 3 === count( VikBooking::history() ) && 33000 === VikBooking::bookings( 1 )[0]['finance']['net'] &&
		33000 === VikBooking::bookings( 1 )[0]['finance']['recorded'], 'Rollback history and payment' );
	RefundOperations::post( $key );
	$reject( fn() => RefundOperations::post( $key ), 'No duplicate posting' );
	$reject( fn() => RefundOperations::reserve( $key, 1, 2, 425 ), 'No reused request' );
	$overview = Refunds::overview( VikBooking::bookings( 1 )[0], Journal::read( 1 ) );
	$check( ! $overview['review'] && 575 === $overview['need'] && 425 === $overview['payments'][2]['refund'], 'Partial refund linked' );
	$key = wp_generate_uuid4();
	$receipt->metadata->kf_request = $key;
	$receipt->amount = 575;
	RefundOperations::reserve( $key, 1, 2, 575 );
	$reject( fn() => RefundOperations::confirm( $key, $receipt ), 'Duplicate Stripe refund ID' );
	$receipt->id = 're_second';
	RefundOperations::confirm( $key, $receipt );
	RefundOperations::post( $key );
	$f = VikBooking::bookings( 1 )[0]['finance'];
	$check( 32000 === $f['total'] && 32000 === $f['net'] && 1000 === $f['refund'] && 0 === $f['balance'], 'Second refund preserves total' );
	$check( 5 === count( Journal::read( 1 ) ) && 5 === count( VikBooking::history() ), 'Exactly two RF entries' );

	// Exercise the installed SDK services, replacing their transport for every request.
	$client = new class( 'sk_test_' . bin2hex( random_bytes( 8 ) ) ) extends \Stripe\StripeClient {
		public int $creates = 0;
		public int $returned = 1000;
		public bool $disconnect = false;
		public array $receipts = array();

		public function request( $method, $path, $params, $opts ) {
			$charge = array(
				'object' => 'charge', 'id' => 'ch_fixture', 'payment_intent' => 'pi_test', 'livemode' => false,
				'amount_captured' => 33000, 'amount_refunded' => $this->returned, 'currency' => 'eur',
				'status' => 'succeeded', 'captured' => true,
			);
			if ( 'post' === $method && '/v1/refunds' === $path ) {
				++$this->creates;
				if ( $opts['idempotency_key'] !== $params['metadata']['kf_request'] || 'pi_test' !== $params['payment_intent'] ) {
					throw new \LogicException( 'Invalid Stripe request' );
				}
				$this->returned += $params['amount'];
				$id = 're_fixture' . $this->creates;
				$this->receipts[ $id ] = $params + array(
					'object' => 'refund', 'id' => $id, 'status' => 'succeeded', 'charge' => 'ch_fixture', 'currency' => 'eur',
				);
				if ( $this->disconnect ) {
					throw new \RuntimeException( 'Lost response' );
				}
				return \Stripe\Refund::constructFrom( $this->receipts[ $id ] );
			}
			if ( 'get' === $method && '/v1/charges/ch_fixture' === $path ) {
				return \Stripe\Charge::constructFrom( $charge );
			}
			if ( 'get' === $method && isset( $this->receipts[ basename( $path ) ] ) ) {
				return \Stripe\Refund::constructFrom( $this->receipts[ basename( $path ) ] );
			}
			if ( 'get' === $method && in_array( $path, array( '/v1/charges', '/v1/refunds' ), true ) && 'pi_test' === $params['payment_intent'] ) {
				return \Stripe\Collection::constructFrom( array(
					'object' => 'list', 'url' => $path, 'has_more' => false,
					'data' => '/v1/charges' === $path ? array( $charge ) : array_values( $this->receipts ),
				) );
			}
			throw new \LogicException( 'Unexpected SDK request' );
		}
	};
	$wpdb->query( "UPDATE {$base}orders SET total = 300 WHERE id = 1" );
	$wpdb->insert( $base . 'orderhistory', array(
		'idorder' => 1, 'type' => 'MB', 'dt' => gmdate( 'Y-m-d H:i:s' ), 'total' => 300, 'totpaid' => 320,
	) );
	$snapshot = static function () {
		$row = VikBooking::bookings( 1 )[0];
		return RefundOperations::snapshot( $row, Refunds::overview( $row, Journal::read( 1 ) )['payments'][2] );
	};
	$key = wp_generate_uuid4();
	$first = $snapshot();
	$validate = new \ReflectionMethod( Admin::class, 'refund_request' );
	$user = wp_get_current_user();
	$original_caps = $user->allcaps;
	$original_post = $_POST;
	$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
	try {
		$user->allcaps['com_vikbooking_vbo_bookings'] = true;
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$payload = "execute:1:$key:2:1000:$first";
		$_POST = array(
			'kf_request' => $payload, 'kf_confirm' => 'execute',
			'kf_refund_nonce' => wp_create_nonce( 'kf_refund_' . $payload ),
		);
		$check( $payload === $validate->invoke( null )[0], 'Bound confirmation' );
		$_POST['kf_request'] = str_replace( ':1000:', ':2000:', $payload );
		$reject( fn() => $validate->invoke( null ), 'Amount tampering' );
		$_POST['kf_request'] = $payload;
		$_POST['kf_confirm'] = 'reconcile';
		$reject( fn() => $validate->invoke( null ), 'Wrong action' );
		$_POST['kf_confirm'] = 'execute';
		$user->allcaps['com_vikbooking_vbo_bookings'] = false;
		$reject( fn() => $validate->invoke( null ), 'Missing capability' );
	} finally {
		$user->allcaps = $original_caps;
		$_POST = $original_post;
		$_SERVER['REQUEST_METHOD'] = $method;
	}
	$reject( fn() => StripeRefund::execute( $client, 1, $key, 2, 1000, 'old' ), 'Expired preview' );
	$client->returned++;
	$reject( fn() => StripeRefund::execute( $client, 1, $key, 2, 1000, $first ), 'Stripe changed before execution' );
	$client->returned--;
	$check( 0 === $client->creates && ! RefundOperations::pending( 1 ), 'No stale request' );
	StripeRefund::execute( $client, 1, $key, 2, 1000, $first );
	$check( 1000 === VikBooking::bookings( 1 )[0]['finance']['balance'], 'SDK confirmation posted' );
	$reject( fn() => StripeRefund::execute( $client, 1, $key, 2, 1000, $first ), 'Double click' );
	$check( 1 === $client->creates, 'Single provider call' );
	$key = wp_generate_uuid4();
	$second = $snapshot();
	$client->disconnect = true;
	$reject( fn() => StripeRefund::execute( $client, 1, $key, 2, 1000, $second ), 'Lost provider response' );
	$check( $key === RefundOperations::pending( 1 )['request_key'] && 2 === $client->creates, 'Unresolved reservation kept' );
	$reject( fn() => StripeRefund::execute( $client, 1, wp_generate_uuid4(), 2, 1000, $second ), 'Blocked while unresolved' );
	$saved = $client->receipts;
	unset( $client->receipts['re_fixture2'] );
	$reject( fn() => StripeRefund::reconcile( $client, 1, $key ), 'No matching refund' );
	$client->receipts = $saved;
	$client->receipts['re_copy'] = $saved['re_fixture2'];
	$reject( fn() => StripeRefund::reconcile( $client, 1, $key ), 'Ambiguous recovery' );
	$client->receipts = $saved;
	$client->receipts['re_fixture2']['status'] = 'pending';
	$reject( fn() => StripeRefund::reconcile( $client, 1, $key ), 'Pending stays open' );
	$client->receipts['re_fixture2']['status'] = 'succeeded';
	remove_action( $hook, $callback, 10 );
	try {
		$reject( fn() => StripeRefund::reconcile( $client, 1, $key ), 'Journal interruption after recovery' );
	} finally {
		add_action( $hook, $callback, 10, 2 );
	}
	$check( 're_fixture2' === RefundOperations::pending( 1 )['refund_id'], 'Provider success retained' );
	StripeRefund::reconcile( $client, 1, $key );
	$reject( fn() => StripeRefund::reconcile( $client, 1, $key ), 'No second recovery' );
	$check( 2 === $client->creates && ! RefundOperations::pending( 1 ) &&
		0 === VikBooking::bookings( 1 )[0]['finance']['balance'], 'Recovered without duplicate refund' );
} finally {
	remove_filter( 'query', $isolate, 9999 );
}
