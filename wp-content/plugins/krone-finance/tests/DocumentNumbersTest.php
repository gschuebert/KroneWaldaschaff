<?php
namespace Krone\Finance;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type() ) {
	exit;
}

function numbers_check( bool $ok, string $test ): void {
	if ( ! $ok ) {
		throw new \RuntimeException( $test );
	}
	echo $test . " OK\n";
}

// A second CLI connection may join the same isolated test via KF_NUMBER_TEST.
global $wpdb;
$token = getenv( 'KF_NUMBER_TEST' ) ?: bin2hex( random_bytes( 6 ) );
if ( ! preg_match( '/^[a-f0-9]{12}$/D', $token ) ) {
	throw new \DomainException( 'Invalid test token' );
}
$prefix = $wpdb->prefix;
$wpdb->prefix = 'kf_test_' . $token . '_';
$table = Database::numbers();
$worker = getenv( 'KF_NUMBER_WORKER' );
$created = false;
$year_end = new \DateTimeImmutable( '2026-12-31 22:59:59 UTC' );
$new_year = $year_end->modify( '+1 second' );
try {
	if ( 'second' !== $worker ) {
		Database::install_numbers();
		$created = true;
		$first = DocumentNumbers::reserve( 'correction', 'first', 1, 1, $year_end );
		numbers_check( 'K-2026-0001' === $first, 'First number' );
		numbers_check( 'S-2026-0001' === DocumentNumbers::reserve( 'cancellation', 'second', 1, 2, $year_end ), 'Cancellation' );
		numbers_check( 'E-2026-0001' === DocumentNumbers::reserve( 'replacement', 'third', 1, 3, $year_end ), 'Replacement' );
		numbers_check( 'E-2026-0001' === DocumentNumbers::reserve( 'replacement', 'third', 1, 3, $new_year ), 'Replacement replay' );
		DocumentNumbers::link( 'second', 'S-2026-0001', 3 );
		numbers_check( 'S-2026-0001' === DocumentNumbers::predecessor( 1, 3, 'replacement' ), 'Existing cancellation predecessor' );
		numbers_check( 'S-2026-0001' === DocumentNumbers::predecessor( 1, 3, 'fee' ), 'Fee references cancellation' );
		numbers_check( 'G-2026-0001' === DocumentNumbers::reserve( 'fee', 'fee-1', 1, 3, $year_end ), 'Independent fee series' );
		numbers_check( 'G-2026-0001' === DocumentNumbers::reserve( 'fee', 'fee-1', 1, 3, $new_year ), 'Fee replay across years' );
		try {
			DocumentNumbers::predecessor( 1, 3, 'replacement', true );
			numbers_check( false, 'Unexpected cancellation in standalone mode' );
		} catch ( \DomainException $error ) {
			numbers_check( true, 'Standalone mode requires correction' );
		}
		numbers_check( 'K-2027-0001' === DocumentNumbers::reserve( 'correction', 'fourth', 1, 4, $new_year ), 'Berlin year boundary' );
		numbers_check( $first === DocumentNumbers::reserve( 'correction', 'first', 1, 1, $new_year ), 'Resume across years' );
		try {
			DocumentNumbers::reserve( 'correction', 'first', 2, 2, $year_end );
			numbers_check( false, 'Conflicting replay accepted' );
		} catch ( \DomainException $error ) {
			numbers_check( true, 'Conflicting replay rejected' );
		}
		numbers_check( 'K-2026-0002' === DocumentNumbers::reserve( 'correction', 'fifth', 5, 5, $year_end ), 'Reserved number retained' );
	}
	if ( $worker ) {
		// Both sessions wait at the same barrier before requesting 20 shared and 20 distinct keys each.
		$peer = 'first' === $worker ? 'second' : 'first';
		$lock = "kf_test_{$token}_";
		numbers_check( '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,0)', $lock . $worker ) ), 'Worker ready' );
		$until = microtime( true ) + 12;
		while ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT IS_USED_LOCK(%s)', $lock . $peer ) ) ) {
			if ( microtime( true ) > $until ) {
				throw new \RuntimeException( 'Worker timeout' );
			}
			usleep( 10000 );
		}
		for ( $i = 0; $i < 20; ++$i ) {
			DocumentNumbers::reserve( 'correction', "shared-$i", 10 + $i, 10 + $i, $new_year );
			DocumentNumbers::reserve( 'correction', "$worker-$i", 100 + $i, 100 + $i, $new_year );
		}
		numbers_check( 'K-2026-0001' === DocumentNumbers::reserve( 'correction', 'first', 1, 1, $new_year ), 'Same persisted reservation' );
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock . $worker ) );
		if ( $created ) {
			while ( $wpdb->get_var( $wpdb->prepare( 'SELECT IS_USED_LOCK(%s)', $lock . $peer ) ) && microtime( true ) < $until ) {
				usleep( 10000 );
			}
			$seq = $wpdb->get_col( "SELECT sequence_number FROM $table WHERE issue_year=2027 ORDER BY sequence_number" );
			numbers_check( range( 1, 61 ) === array_map( 'intval', $seq ), 'Concurrent sequence and replay' );
		}
	}
} finally {
	if ( $created ) {
		$wpdb->query( "DROP TABLE $table" );
	}
	$wpdb->prefix = $prefix;
}
