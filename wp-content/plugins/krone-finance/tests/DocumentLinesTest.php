<?php
namespace Krone\Finance;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type() ) {
	exit;
}

global $wpdb;
function lines_check( bool $ok, string $test ): void {
	if ( ! $ok ) {
		throw new \RuntimeException( $test );
	}
	echo $test . " OK\n";
}

$lines = array(
	array( 'room' => 1, 'label' => 'A', 'rate' => 7000, 'net' => 10000, 'tax' => 700, 'gross' => 10700 ),
	array( 'room' => 1, 'label' => 'B', 'rate' => 19000, 'net' => 1000, 'tax' => 190, 'gross' => 1190 ),
);
lines_check( array( 'net' => 11000, 'tax' => 890, 'gross' => 11890 ) === DocumentLines::totals( $lines ), 'Totals' );
lines_check( 2 === count( \Steuer2027\Split::totals( $lines ) ), 'Tax groups' );
lines_check( 'Keine Positionsdaten' === DocumentLines::status( array(), array() ), 'Missing' );
$bad = $lines;
$bad[0]['tax']++;
lines_check( 'Abweichung' === DocumentLines::status( array(), $bad ), 'Rounding mismatch' );
$bad[0]['tax'] = null;
lines_check( 'Abweichung' === DocumentLines::status( array(), $bad ), 'Incomplete' );
lines_check( ! DocumentLines::snapshot( 0, null ), 'Unsupported booking' );

Database::install_lines( true );
Database::install_documents( true );
$root = dirname( realpath( ABSPATH ) ) . '/krone-finance-archive/';
$ref = 'assigned/' . gmdate( 'Y/m/' ) . wp_generate_uuid4() . '/original.pdf';
$bytes = "%PDF-1.4\n% synthetic\n%%EOF";
$doc = array(
	'document_key' => hash( 'sha256', $ref ), 'storage_reference' => $ref,
	'file_hash' => hash( 'sha256', $bytes ), 'file_size' => strlen( $bytes ),
	'document_type' => 'invoice', 'booking_id' => 1, 'status' => 'archived',
	'archived_at' => gmdate( 'Y-m-d H:i:s' ), 'details' => '{"fixture":true}',
);
Archive::write( $doc, $bytes );
try {
	$wpdb->insert( Database::documents(), $doc );
	$doc['id'] = (int) $wpdb->insert_id;
	lines_check( DocumentLines::save( $doc, $lines, true ), 'Import' );
	lines_check( ! DocumentLines::save( $doc, $lines, true ), 'Replay' );
	$saved = Documents::find( array( 'id' => $doc['id'] ) )[0];
	$read = DocumentLines::read( $doc['id'] );
	lines_check( 'Original geprüft' === DocumentLines::status( $saved, $read ), 'Historic amounts' );
	$saved['net_minor']++;
	lines_check( 'Abweichung' === DocumentLines::status( $saved, $read ), 'Document mismatch' );
	$lines[0]['rate'] = 9000;
	try {
		DocumentLines::save( $doc, $lines, true );
		throw new \RuntimeException( 'Overwrite allowed' );
	} catch ( \DomainException $error ) {
		lines_check( 7000 === DocumentLines::read( $doc['id'] )[0]['rate'], 'No overwrite' );
	}
	$doc['id']++;
	$lines[0]['rate'] = 7000;
	DocumentLines::save( $doc, $lines );
	lines_check( 'Prüfung ausstehend' === DocumentLines::status( $doc, DocumentLines::read( $doc['id'] ) ), 'Pending' );
	$snapshot = DocumentLines::read( $doc['id'] );
	$snapshot[0]['verification_status'] = 'mismatch';
	lines_check( 'Abweichung' === DocumentLines::status( $doc, $snapshot ), 'PDF mismatch' );
	$snapshot[0]['verification_status'] = 'verified';
	lines_check( 'Prüfung ausstehend' === DocumentLines::status( $doc, $snapshot ), 'Missing PDF evidence' );
	DocumentLines::update_pending( $doc['id'], $lines, 'verified' );
	$confirmed = DocumentLines::read( $doc['id'] );
	lines_check( array( 'verified' ) === array_unique( array_column( $confirmed, 'verification_status' ) ), 'Confirm pending' );
	try {
		DocumentLines::update_pending( $doc['id'], $lines, 'mismatch' );
		lines_check( false, 'Confirmed positions overwritten' );
	} catch ( \RuntimeException $error ) {
		lines_check( $confirmed === DocumentLines::read( $doc['id'] ), 'Confirmed positions preserved' );
	}
} finally {
	unlink( $root . $ref );
	rmdir( dirname( $root . $ref ) );
	$wpdb->query( 'DROP TEMPORARY TABLE ' . Database::lines() );
	$wpdb->query( 'DROP TEMPORARY TABLE ' . Database::documents() );
}
