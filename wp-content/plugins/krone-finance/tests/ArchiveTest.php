<?php
namespace Krone\Finance;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type() ) {
	exit;
}

global $wpdb;
function archive_check( bool $ok, string $test ): void {
	if ( ! $ok ) {
		throw new \RuntimeException( $test );
	}
	echo $test . " OK\n";
}
function archive_reject( callable $action, string $test ): void {
	try {
		$action();
	} catch ( \RuntimeException $error ) {
		archive_check( true, $test );
		return;
	}
	archive_check( false, $test );
}

Database::install_documents( true );
$table = Database::documents();
$root = dirname( realpath( ABSPATH ) ) . '/krone-finance-archive/';
$source = $root . wp_generate_uuid4() . '.pdf';
$bytes = "%PDF-1.4\n% synthetic\n%%EOF";
$fixture = array( 'id' => 999, 'idorder' => 1, 'idcustomer' => 2, 'number' => 'TEST' );
try {
	archive_reject( static fn() => Documents::store( $source, null ), 'Missing source' );
	archive_check( ! Documents::find( array() ), 'No false success' );
	$handle = fopen( $source, 'xb' );
	if ( ! $handle ) {
		throw new \RuntimeException();
	}
	fwrite( $handle, $bytes );
	fclose( $handle );
	$id = Documents::store( $source, $fixture );
	archive_check( $id === Documents::store( $source, $fixture ), 'Repeated event' );
	$old = Documents::find( array( 'id' => $id ) )[0];
	archive_check( $bytes === Archive::verified( $old ), 'Byte match' );
	archive_reject( static fn() => Archive::write( $old, $bytes ), 'Exclusive write' );
	archive_reject( static fn() => Archive::write( array( 'storage_reference' => '../invalid' ), $bytes ), 'Invalid destination' );
	file_put_contents( $source, str_replace( 'synthetic', 'changed', $bytes ) );
	$new = Documents::store( $source, $fixture );
	archive_check( $new !== $id && $bytes === Archive::verified( $old ), 'Original preserved' );
	archive_check( 'review' === Documents::find( array( 'id' => $new ) )[0]['status'], 'Changed version' );
	archive_check( 2 === count( Documents::find( array( 'booking_id' => 1 ) ) ), 'Booking filter' );
	file_put_contents( $root . $old['storage_reference'], str_replace( 'synthetic', 'tampered!', $bytes ) );
	archive_reject( static fn() => Archive::verified( $old ), 'Tamper detection' );
} finally {
	if ( isset( $handle ) && is_file( $source ) && $handle ) {
		unlink( $source );
	}
	foreach ( Documents::find( array() ) as $item ) {
		$copy = $root . $item['storage_reference'];
		unlink( $copy );
		rmdir( dirname( $copy ) );
	}
	$wpdb->query( "DROP TEMPORARY TABLE $table" );
}
