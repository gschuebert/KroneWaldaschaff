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
		'gpayments' => 'id int PRIMARY KEY, file varchar(40), params text',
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
	$receipt->id = 'pyr_second';
	RefundOperations::confirm( $key, $receipt );
	RefundOperations::post( $key );
	$f = VikBooking::bookings( 1 )[0]['finance'];
	$check( 32000 === $f['total'] && 32000 === $f['net'] && 1000 === $f['refund'] && 0 === $f['balance'], 'Second refund preserves total' );
	$check( 5 === count( Journal::read( 1 ) ) && 5 === count( VikBooking::history() ), 'Exactly two RF entries' );

	// Exercise the installed SDK services, replacing their transport for every request.
	$client = new class( 'sk_test_' . bin2hex( random_bytes( 8 ) ) ) extends \Stripe\StripeClient {
		public int $creates = 0;
		public string $intent = 'pi_test';
		public int $returned = 1000;
		public int $captured = 33000;
		public bool $disconnect = false;
		public array $receipts = array();
		public array $payments = array();

		public function request( $method, $path, $params, $opts ) {
			$intent = $params['payment_intent'] ?? $this->intent;
			if ( isset( $this->payments[ $intent ] ) && $intent !== $this->intent ) {
				$this->payments[ $this->intent ] = array( $this->captured, $this->returned, $this->receipts );
				$this->intent = $intent;
				[ $this->captured, $this->returned, $this->receipts ] = $this->payments[ $intent ];
			}
			$charge = array(
				'object' => 'charge', 'id' => 'ch_fixture', 'payment_intent' => $this->intent, 'livemode' => false,
				'amount_captured' => $this->captured, 'amount_refunded' => $this->returned, 'currency' => 'eur',
				'status' => 'succeeded', 'captured' => true,
			);
			if ( 'post' === $method && '/v1/refunds' === $path ) {
				++$this->creates;
				if ( $opts['idempotency_key'] !== $params['metadata']['kf_request'] || $this->intent !== $params['payment_intent'] ) {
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
			if ( 'get' === $method && in_array( $path, array( '/v1/charges', '/v1/refunds' ), true ) && $this->intent === $params['payment_intent'] ) {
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
		$import_payload = "import:1:$key:2:1000:$first:re_test";
		$_POST = array(
			'kf_request' => $import_payload, 'kf_confirm' => 'import',
			'kf_refund_nonce' => wp_create_nonce( 'kf_refund_' . $import_payload ),
		);
		$check( 're_test' === $validate->invoke( null )[7], 'Bound external refund' );
		$_POST['kf_request'] .= 'changed';
		$reject( fn() => $validate->invoke( null ), 'Refund ID tampering' );
		$_POST['kf_confirm'] = 'execute';
		$_POST['kf_refund_nonce'] = wp_create_nonce( 'kf_refund_' . $payload );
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
	$client->receipts['re_fixture2']['status'] = 'failed';
	try {
		StripeRefund::reconcile( $client, 1, $key );
		throw new \RuntimeException( 'Missing failure classification' );
	} catch ( ConfirmedRefundFailure $error ) {
		$check( empty( RefundOperations::notification_data( 1, $key )['completed_at'] ), 'Failed refund not posted' );
	}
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
	$check( ! empty( RefundOperations::notification_data( 1, $key )['completed_at'] ), 'Confirmed refund available to notifications' );
	$check( 2 === $client->creates && ! RefundOperations::pending( 1 ) &&
		0 === VikBooking::bookings( 1 )[0]['finance']['balance'], 'Recovered without duplicate refund' );

	// Reference cases C–E. Only the SDK transport is simulated, including charge reconciliation.
	$event = static function ( int $id, string $type, int $total, int $paid ) use ( $wpdb, $base, $client ) {
		$wpdb->insert( $base . 'orderhistory', array(
			'idorder' => $id, 'type' => $type, 'dt' => \JFactory::getDate()->toSql(), 'total' => $total, 'totpaid' => $paid,
			'data' => 'P0' === $type ? wp_json_encode( array( 'amount_paid' => $paid, 'payment_intent' => $client->intent, 'driver' => 'stripe.php' ) ) : null,
		) );
		Journal::save( Events::entry( VikBooking::history( (int) $wpdb->insert_id )[0], true ) );
	};
	foreach ( array( 2 => array( 'C', null, array( 280 => 50, 160 => 120 ) ),
		3 => array( 'D', 0, array( 0 => 330 ) ), 4 => array( 'E', 80, array( 80 => 250 ) ) ) as $id => [ $case, $fee, $steps ] ) {
		$client->intent = 'pi_fixture' . $id;
		$client->returned = 0;
		$client->receipts = array();
		$client->disconnect = false;
		$start = $client->creates;
		$wpdb->insert( $base . 'orders', array(
			'id' => $id, 'status' => 'confirmed', 'total' => 330, 'totpaid' => 330, 'refund' => 0, 'chcurrency' => 'EUR',
		) );
		$event( $id, 'NC', 330, 0 );
		$event( $id, 'P0', 330, 330 );
		$payment = (int) Journal::read( $id )[0]['id'];
		$paid = 330;
		foreach ( $steps as $due => $refund ) {
			$total = null === $fee ? $due : 330;
			$wpdb->update( $base . 'orders', array(
				'status' => null === $fee ? 'confirmed' : 'cancelled', 'total' => $total, 'canc_fee' => $fee,
			), array( 'id' => $id ) );
			$event( $id, null === $fee ? 'MB' : 'CB', $total, $paid );
			$row = VikBooking::bookings( $id )[0];
			$overview = Refunds::overview( $row, Journal::read( $id ) );
			$check( ! $overview['review'] && $refund * 100 === $overview['need'], "$case refund due $refund" );
			$hash = RefundOperations::snapshot( $row, $overview['payments'][ $payment ] );
			$key = wp_generate_uuid4();
			$execute = static fn() => StripeRefund::execute( $client, $id, $key, $payment, $refund * 100, $hash );
			$execute();
			$reject( $execute, "$case replay blocked $refund" );
			$paid -= $refund;
			$row = VikBooking::bookings( $id )[0];
			$f = $row['finance'];
			$check( $total * 100 === $f['total'] && $due * 100 === $f['due'] && $paid * 100 === $f['net'] &&
				$f['net'] === $f['recorded'] && ( 330 - $paid ) * 100 === $f['refund'] && $f['refund'] === $f['returned'] &&
				0 === $f['balance'] && ! RefundOperations::pending( $id ), "$case settled $paid" );
			$overview = Refunds::overview( $row, Journal::read( $id ) );
			$check( ! $overview['review'] && 0 === $overview['need'] &&
				$f['refund'] === $overview['payments'][ $payment ]['refund'] && $f['refund'] === $client->returned, "$case journal linked $paid" );
		}
		$check( count( $steps ) === $client->creates - $start &&
			count( $steps ) === count( array_filter( Journal::read( $id ), static fn( $e ) => 'RF' === $e['event_type'] ) ), "$case exact refund count" );
	}

	// Two payments. The first is partially refunded locally, the second only at Stripe.
	$wpdb->insert( $base . 'orders', array(
		'id' => 5, 'status' => 'cancelled', 'total' => 140, 'totpaid' => 210, 'refund' => 0, 'canc_fee' => 0, 'chcurrency' => 'EUR',
	) );
	$client->intent = 'pi_partA';
	$client->captured = 14000;
	$client->returned = 0;
	$client->receipts = array();
	$event( 5, 'NC', 140, 0 );
	$event( 5, 'P0', 140, 140 );
	$first_id = (int) Journal::read( 5 )[0]['id'];
	$wpdb->insert( $base . 'orderhistory', array(
		'idorder' => 5, 'type' => 'PN', 'dt' => \JFactory::getDate()->toSql(), 'total' => 210, 'totpaid' => 210,
		'data' => wp_json_encode( array( 'amount_paid' => 70, 'payment_intent' => 'pi_partB', 'driver' => 'stripe.php' ) ),
	) );
	Journal::save( Events::entry( VikBooking::history( (int) $wpdb->insert_id )[0], true ) );
	$second_id = (int) Journal::read( 5 )[0]['id'];
	$key = wp_generate_uuid4();
	RefundOperations::reserve( $key, 5, $first_id, 7000 );
	$receipt->id = 're_partA';
	$receipt->payment_intent = $client->intent;
	$receipt->metadata->kf_request = $key;
	$receipt->amount = 7000;
	RefundOperations::confirm( $key, $receipt );
	RefundOperations::post( $key );
	$start = $client->creates;
	$client->intent = 'pi_partB';
	$client->captured = $client->returned = 7000;
	$client->receipts['re_partB'] = array(
		'object' => 'refund', 'id' => 're_partB', 'status' => 'succeeded', 'charge' => 'ch_fixture',
		'payment_intent' => $client->intent, 'currency' => 'eur', 'amount' => 7000,
	);
	$row = VikBooking::bookings( 5 )[0];
	$overview = Refunds::overview( $row, Journal::read( 5 ) );
	$hash = RefundOperations::snapshot( $row, $overview['payments'][ $second_id ] );
	$import = static fn() => StripeRefund::import( $client, 5, wp_generate_uuid4(), $second_id, 7000, $hash, 're_partB' );
	$client->receipts['re_partB']['status'] = 'pending';
	$reject( $import, 'External status changed' );
	$client->receipts['re_partB']['status'] = 'succeeded';
	remove_action( $hook, $callback, 10 );
	try {
		$reject( $import, 'External import rolls back without journal' );
	} finally {
		add_action( $hook, $callback, 10, 2 );
	}
	$check( ! RefundOperations::pending( 5 ) && ! RefundOperations::posted( 5, $second_id ) &&
		14000 === VikBooking::bookings( 5 )[0]['finance']['net'], 'No partial external posting' );
	$import();
	$reject( $import, 'External replay rejected' );
	$row = VikBooking::bookings( 5 )[0];
	$overview = Refunds::overview( $row, Journal::read( 5 ) );
	$check( 7000 === $overview['need'] && ! $overview['review'] && 14000 === $row['finance']['refund'] &&
		7000 === $overview['payments'][ $first_id ]['refund'] && 7000 === $overview['payments'][ $second_id ]['refund'] &&
		array( 're_partB' => 7000 ) === RefundOperations::posted( 5, $second_id ) && $client->creates === $start,
		'External refund linked once without provider write' );

	// Two additional, equal Stripe refunds on the same payment must remain distinct.
	$client->intent = 'pi_partA';
	$client->captured = $client->returned = 14000;
	$client->receipts = array();
	foreach ( array( 're_partA' => 7000, 're_split1' => 3500, 're_split2' => 3500 ) as $ref => $value ) {
		$client->receipts[ $ref ] = array(
			'object' => 'refund', 'id' => $ref, 'status' => 'succeeded', 'charge' => 'ch_fixture',
			'payment_intent' => $client->intent, 'currency' => 'eur', 'amount' => $value,
		);
	}
	foreach ( array( 're_split1', 're_split2' ) as $ref ) {
		$hash = RefundOperations::snapshot( $row, $overview['payments'][ $first_id ] );
		$reject( fn() => StripeRefund::import( $client, 5, wp_generate_uuid4(), $first_id, 7000, $hash, 're_partA' ), 'Already recorded ID' );
		StripeRefund::import( $client, 5, wp_generate_uuid4(), $first_id, 3500, $hash, $ref );
		$row = VikBooking::bookings( 5 )[0];
		$overview = Refunds::overview( $row, Journal::read( 5 ) );
	}
	$check( 0 === $overview['need'] && ! $overview['review'] && 21000 === $row['finance']['refund'] &&
		0 === $row['finance']['net'] && 3 === count( RefundOperations::posted( 5, $first_id ) ) &&
		$client->creates === $start, 'Separate partial imports by Stripe ID' );

	// A guest cancellation may reach the importer without an authenticated administrator.
	$wpdb->insert( $base . 'orders', array(
		'id' => 6, 'status' => 'cancelled', 'total' => 140, 'totpaid' => 140, 'refund' => 0, 'canc_fee' => 0, 'chcurrency' => 'EUR',
	) );
	$client->intent = 'pi_auto';
	$client->captured = 14000;
	$client->returned = 7000;
	$client->receipts = array();
	foreach ( array( 're_autoA', 're_autoB' ) as $ref ) {
		$client->receipts[ $ref ] = array(
			'object' => 'refund', 'id' => $ref, 'status' => 'succeeded', 'charge' => 'ch_fixture',
			'payment_intent' => $client->intent, 'currency' => 'eur', 'amount' => 3500, 'livemode' => false,
		);
	}
	$event( 6, 'NC', 140, 0 );
	$event( 6, 'P0', 140, 140 );
	$payment = (int) Journal::read( 6 )[0]['id'];
	$event( 6, 'CW', 140, 140 );
	$enabled = false;
	$rules = static function () use ( &$enabled ) {
		return array( 'ota' => false, 'timezone' => 'Europe/Berlin', 'rooms' => array( array() ),
			'supplement' => array( 'refund' => $enabled, 'free' => true ) );
	};
	$prices = static fn() => array();
	$automatic = static fn() => StripeRefund::import_automatic( $client, 6 );
	$actor = get_current_user_id();
	add_filter( 'pre_option_krone_finance_cancellation_6', $rules );
	add_filter( 'pre_option_steuer2027_prices_6', $prices );
	try {
		wp_set_current_user( 0 );
		$check( 0 === get_current_user_id(), 'Guest context' );
		$row = VikBooking::bookings( 6 )[0];
		$overview = Refunds::overview( $row, Journal::read( 6 ) );
		$hash = RefundOperations::snapshot( $row, $overview['payments'][ $payment ] );
		$reject( fn() => StripeRefund::import( $client, 6, wp_generate_uuid4(), $payment, 3500, $hash, 're_autoA' ), 'Manual import requires a user' );
		$reject( $automatic, 'No automatic import without historical opt-in' );
		$execute_auto = static fn() => StripeRefund::execute_automatic( $client, 6 );
		$reject( $execute_auto, 'No automatic execution without historical opt-in' );
		$enabled = true;
		$client->receipts['re_autoB']['status'] = 'pending';
		$reject( $automatic, 'Pending second receipt blocks import' );
		$client->receipts['re_autoB']['status'] = 'succeeded';
		$count = 0;
		$interrupt = static function ( $record ) use ( &$count ) {
			if ( 'RF' === $record->type && 2 === ++$count ) {
				throw new \RuntimeException( 'Interrupted second posting' );
			}
		};
		add_action( $hook, $interrupt, 20 );
		try {
			$reject( $automatic, 'Automatic batch interrupted' );
		} finally {
			remove_action( $hook, $interrupt, 20 );
		}
		$check( 2 === $count && ! RefundOperations::posted( 6, $payment ) && ! RefundOperations::pending( 6 ) &&
			3 === count( Journal::read( 6 ) ) && 14000 === VikBooking::bookings( 6 )[0]['finance']['net'], 'Whole automatic batch rolled back' );
		$check( 2 === $automatic() && 0 === $automatic(), 'Automatic import and replay' );
		$ops = Database::refund_operations();
		$check( 2 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM $ops WHERE booking_id = 6 AND approved_by = 0 AND completed_at IS NOT NULL" ) &&
			2 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$base}orderhistory WHERE idorder = 6 AND type = 'RF' AND descr LIKE '%(System)%'" ),
			'System attribution and history' );
		$check( 7000 === VikBooking::bookings( 6 )[0]['finance']['net'] && 5 === count( Journal::read( 6 ) ) &&
			$start === $client->creates, 'Only external amounts posted, no new Stripe refund' );
		$client->disconnect = true;
		$reject( $execute_auto, 'Automatic response lost' );
		$client->disconnect = false;
		$check( 7000 === (int) RefundOperations::pending( 6 )['amount_minor'] &&
			14000 === $client->returned && $start + 1 === $client->creates, 'Only outstanding amount requested' );
		$saved = $client->receipts;
		$client->receipts = array();
		$reject( $execute_auto, 'Uncertain automatic request remains blocked' );
		$client->receipts = $saved;
		$execute_auto();
		$execute_auto();
		$check( $start + 1 === $client->creates && ! RefundOperations::pending( 6 ) &&
			0 === VikBooking::bookings( 6 )[0]['finance']['net'] &&
			1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$base}orderhistory WHERE idorder = 6 AND descr LIKE '%Automatische Rückerstattung (System)'" ),
			'Automatic recovery and replay without duplicate' );

		$wpdb->insert( $base . 'orders', array(
			'id' => 7, 'status' => 'cancelled', 'total' => 210, 'totpaid' => 210, 'refund' => 0, 'canc_fee' => 48, 'chcurrency' => 'EUR',
		) );
		$client->intent = 'pi_multiA';
		$client->returned = 0;
		$client->receipts = array();
		$client->payments = array( 'pi_multiB' => array( 7000, 0, array() ) );
		$event( 7, 'NC', 210, 0 );
		$event( 7, 'P0', 210, 140 );
		$wpdb->insert( $base . 'orderhistory', array(
			'idorder' => 7, 'type' => 'PN', 'dt' => \JFactory::getDate()->toSql(), 'total' => 210, 'totpaid' => 210,
			'data' => wp_json_encode( array( 'amount_paid' => 70, 'payment_intent' => 'pi_multiB', 'driver' => 'stripe.php' ) ),
		) );
		Journal::save( Events::entry( VikBooking::history( (int) $wpdb->insert_id )[0], true ) );
		$event( 7, 'CW', 210, 210 );
		$late = static fn() => array(
			'ota' => false, 'timezone' => 'Europe/Berlin',
			'supplement' => array( 'refund' => true, 'base' => 'first_night', 'breakfast' => true, 'extras' => false, 'late' => '80' ),
			'rooms' => array( array( 'first_night_cents' => 6000, 'free_cancellation' => true, 'last_free_date' => '2000-01-01' ) ),
		);
		add_filter( 'pre_option_krone_finance_cancellation_7', $late );
		add_filter( 'pre_option_steuer2027_prices_7', $prices );
		try {
			StripeRefund::execute_automatic( $client, 7 );
			$check( $start + 3 === $client->creates && 14000 === $client->payments['pi_multiA'][1] &&
				2200 === $client->returned && 4800 === VikBooking::bookings( 7 )[0]['finance']['net'], 'Automatic allocation across two payments retaining late fee' );
		} finally {
			remove_filter( 'pre_option_krone_finance_cancellation_7', $late );
			remove_filter( 'pre_option_steuer2027_prices_7', $prices );
		}
	} finally {
		remove_filter( 'pre_option_krone_finance_cancellation_6', $rules );
		remove_filter( 'pre_option_steuer2027_prices_6', $prices );
		wp_set_current_user( $actor );
	}

	// Exercise the real history hook and gateway lookup, with only the SDK transport replaced.
	$wpdb->insert( $base . 'gpayments', array(
		'id' => 1, 'file' => 'stripe.php', 'params' => wp_json_encode( array( 'secretkey' => 'sk_test_' . bin2hex( random_bytes( 8 ) ) ) ),
	) );
	$client->intent = 'pi_backend';
	$client->payments = array();
	$client->captured = 21000;
	$client->returned = 0;
	$client->receipts = array();
	$start = $client->creates;
	$transport = new class( $client ) implements \Stripe\HttpClient\ClientInterface {
		public function __construct( private $client ) {}

		public function request( $method, $absUrl, $headers, $params, $hasFile ) {
			$opts = array( 'idempotency_key' => $params['metadata']['kf_request'] ?? null );
			$result = $this->client->request( $method, parse_url( $absUrl, PHP_URL_PATH ), $params, $opts );
			return array( wp_json_encode( $result ), 200, array() );
		}
	};
	$http = new \ReflectionProperty( \Stripe\ApiRequestor::class, '_httpClient' );
	$previous_http = $http->getValue();
	$shutdown = $GLOBALS['wp_filter']['shutdown'] ?? null;
	$GLOBALS['wp_filter']['shutdown'] = new \WP_Hook();
	\Stripe\ApiRequestor::setHttpClient( $transport );
	add_filter( 'pre_option_krone_finance_cancellation_8', $late );
	add_filter( 'pre_option_steuer2027_prices_8', $prices );
	try {
		$wpdb->insert( $base . 'orders', array(
			'id' => 8, 'status' => 'cancelled', 'total' => 210, 'totpaid' => 210, 'refund' => 0,
			'canc_fee' => 48, 'chcurrency' => 'EUR', 'idpayment' => 1,
		) );
		$event( 8, 'NC', 210, 0 );
		$event( 8, 'P0', 210, 210 );
		$wpdb->insert( $base . 'orderhistory', array(
			'idorder' => 8, 'type' => 'CB', 'dt' => \JFactory::getDate()->toSql(), 'total' => 210, 'totpaid' => 210,
		) );
		$record = (object) VikBooking::history( (int) $wpdb->insert_id )[0];
		do_action( $hook, $record, null );
		do_action( $hook, $record, null );
		$queue = $GLOBALS['wp_filter']['shutdown'];
		$check( 1 === count( $queue->callbacks[10] ?? array() ) && $start === $client->creates, 'Backend event queued once after journal insert' );
		$queue->do_action( array() );
		$check( 1 === count( $queue->callbacks[10] ) && $start + 1 === $client->creates && 16200 === $client->returned &&
			4800 === VikBooking::bookings( 8 )[0]['finance']['net'] && ! RefundOperations::pending( 8 ), 'Backend refund with no recursive RF trigger' );
		$wpdb->insert( $base . 'orders', array(
			'id' => 9, 'status' => 'cancelled', 'total' => 210, 'totpaid' => 210, 'refund' => 0,
			'canc_fee' => 0, 'chcurrency' => 'EUR', 'idpayment' => 1,
		) );
		$event( 9, 'NC', 210, 0 );
		$event( 9, 'P0', 210, 210 );
		$wpdb->insert( $base . 'orderhistory', array(
			'idorder' => 9, 'type' => 'CW', 'dt' => \JFactory::getDate()->toSql(), 'total' => 210, 'totpaid' => 210,
		) );
		do_action( $hook, (object) VikBooking::history( (int) $wpdb->insert_id )[0], null );
		$check( 1 === count( $queue->callbacks[10] ), 'Guest cancellation does not queue a backend refund' );

		$native = static fn( $intent, $id, $amount ) => array(
			'object' => 'refund', 'id' => $id, 'status' => 'succeeded', 'charge' => 'ch_fixture',
			'payment_intent' => $intent, 'currency' => 'eur', 'amount' => $amount, 'livemode' => false,
		);
		wp_set_current_user( 0 );
		foreach ( array( 10, 11, 12 ) as $id ) {
			$GLOBALS['wp_filter']['shutdown'] = new \WP_Hook();
			$client->intent = 'pi_guestA' . $id;
			$second = 'pi_guestB' . $id;
			$client->captured = 14000;
			$client->returned = 0;
			$client->receipts = array();
			$client->payments = array( $second => array( 7000, 0, array() ) );
			$start = $client->creates;
			$wpdb->insert( $base . 'orders', array(
				'id' => $id, 'status' => 'cancelled', 'total' => 210, 'totpaid' => 210, 'refund' => 0,
				'canc_fee' => 0, 'chcurrency' => 'EUR', 'idpayment' => 1,
			) );
			$event( $id, 'NC', 210, 0 );
			$event( $id, 'P0', 210, 140 );
			$first_id = (int) Journal::read( $id )[0]['id'];
			$wpdb->insert( $base . 'orderhistory', array(
				'idorder' => $id, 'type' => 'PN', 'dt' => \JFactory::getDate()->toSql(), 'total' => 210, 'totpaid' => 210,
				'data' => wp_json_encode( array( 'amount_paid' => 70, 'payment_intent' => $second, 'driver' => 'stripe.php' ) ),
			) );
			Journal::save( Events::entry( VikBooking::history( (int) $wpdb->insert_id )[0], true ) );
			$second_id = (int) Journal::read( $id )[0]['id'];
			add_filter( "pre_option_krone_finance_cancellation_$id", $rules );
			add_filter( "pre_option_steuer2027_prices_$id", $prices );
			try {
				if ( 11 === $id ) {
					$wpdb->query( "UPDATE {$base}orders SET total = 140, status = 'confirmed' WHERE id = 11" );
					$event( 11, 'MB', 140, 210 );
					$client->returned = 7000;
					$client->receipts['re_prior'] = $native( $client->intent, 're_prior', 7000 );
					$row = VikBooking::bookings( 11 )[0];
					$source = Refunds::overview( $row, Journal::read( 11 ) )['payments'][ $first_id ];
					wp_set_current_user( $actor );
					RefundOperations::import( wp_generate_uuid4(), 11, $first_id, 7000, RefundOperations::snapshot( $row, $source ), 're_prior' );
					wp_set_current_user( 0 );
					$wpdb->query( "UPDATE {$base}orders SET status = 'cancelled' WHERE id = 11" );
				}
				$total = 11 === $id ? 140 : 210;
				$wpdb->insert( $base . 'orderhistory', array(
					'idorder' => $id, 'type' => 'CW', 'dt' => \JFactory::getDate()->toSql(), 'total' => $total, 'totpaid' => $total,
				) );
				$record = (object) VikBooking::history( (int) $wpdb->insert_id )[0];
				do_action( $hook, $record, null );
				do_action( $hook, $record, null );
				$queue = $GLOBALS['wp_filter']['shutdown'];
				$check( 1 === count( $queue->callbacks[10] ?? array() ) && $start === $client->creates, "Guest $id waits for VikBooking" );
				$client->payments[ $second ] = array( 7000, 7000, array( $native( $second, 're_second' . $id, 7000 ) ) );
				if ( 10 === $id ) {
					$client->returned = 14000;
					$client->receipts[] = $native( $client->intent, 're_nativeA', 14000 );
					$wpdb->query( "UPDATE {$base}orders SET total = 0, totpaid = 0, refund = 210 WHERE id = 10" );
					$wpdb->insert( $base . 'orderhistory', array(
						'idorder' => 10, 'type' => 'RF', 'dt' => \JFactory::getDate()->toSql(), 'total' => 0, 'totpaid' => 0,
						'data' => wp_json_encode( array( 'amount_paid' => 210 ) ),
					) );
					do_action( $hook, (object) VikBooking::history( (int) $wpdb->insert_id )[0], null );
				}
				$queue->do_action( array() );
				$queue->do_action( array() );
				$entries = Journal::read( $id );
				$view = Refunds::overview( VikBooking::bookings( $id )[0], $entries );
				if ( 12 === $id ) {
					$check( $client->creates === $start && 14000 === $view['need'], 'No retry for uncertain native payment' );
				} else {
					$check( ! $view['review'] && 0 === $view['need'] && 14000 === $view['payments'][ $first_id ]['refund'] &&
						7000 === $view['payments'][ $second_id ]['refund'] && $client->creates === $start + ( 11 === $id ? 1 : 0 ) &&
						count( $entries ) === ( 11 === $id ? 8 : 5 ), "Guest $id settled exactly once" );
				}
			} finally {
				remove_filter( "pre_option_krone_finance_cancellation_$id", $rules );
				remove_filter( "pre_option_steuer2027_prices_$id", $prices );
			}
		}
	} finally {
		wp_set_current_user( $actor );
		remove_filter( 'pre_option_krone_finance_cancellation_8', $late );
		remove_filter( 'pre_option_steuer2027_prices_8', $prices );
		\Stripe\ApiRequestor::setHttpClient( $previous_http );
		if ( $shutdown ) {
			$GLOBALS['wp_filter']['shutdown'] = $shutdown;
		} else {
			unset( $GLOBALS['wp_filter']['shutdown'] );
		}
	}
} finally {
	remove_filter( 'query', $isolate, 9999 );
}
