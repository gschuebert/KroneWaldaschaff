<?php
namespace Krone\Finance;

if ( 'cli' !== PHP_SAPI || ! defined( 'ABSPATH' ) || 'local' !== wp_get_environment_type() ) {
	exit;
}
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../includes/Corrections.php';
require_once __DIR__ . '/../includes/DocumentIssue.php';
require_once __DIR__ . '/../admin/Admin.php';

function archive_check( bool $ok, string $test ): void {
	if ( ! $ok ) {
		throw new \RuntimeException( $test );
	}
	echo $test . " OK\n";
}

global $wpdb, $current_user;
$prefix = $wpdb->prefix;
$user = wp_get_current_user();
$post = $_POST;
$get = $_GET;
$files = array();
$source = Database::numbers();
$reject = static function ( callable $call, string $label ) {
	try {
		$call();
		archive_check( false, $label );
	} catch ( \DomainException $error ) {
		archive_check( true, $label );
	}
};
$interrupt = static function ( callable $call, string $pattern ) {
	$stop = static function ( $sql ) use ( $pattern ) {
		if ( str_contains( $sql, $pattern ) ) {
			throw new \RuntimeException( 'Test interruption' );
		}
		return $sql;
	};
	add_filter( 'query', $stop );
	try {
		$call();
		archive_check( false, 'Interruption not reached' );
	} catch ( \RuntimeException $error ) {
		if ( 'Test interruption' !== $error->getMessage() ) {
			throw $error;
		}
		archive_check( true, 'Interrupted' );
	} finally {
		remove_filter( 'query', $stop );
	}
};
try {
	$wpdb->prefix = 'kf_test_' . bin2hex( random_bytes( 5 ) ) . '_';
	$numbers = Database::numbers();
	archive_check( false !== $wpdb->query( "CREATE TEMPORARY TABLE $numbers LIKE $source" ), 'Temporary numbers' );
	Database::install_operations( true );
	Database::install_documents( true );
	Database::install_lines( true );
	$current_user = new \WP_User();
	$current_user->ID = 123;
	$current_user->allcaps['com_vikbooking_vbo_bookings'] = true;
	$confirmed = new \ReflectionMethod( Admin::class, 'confirmed_issue' );
	$_POST = array( 'kf_document' => '1', 'kf_issue_nonce' => wp_create_nonce( 'kf_issue_1_0' ) );
	$reject( static fn() => $confirmed->invoke( null ), 'No admin permission' );
	$current_user->allcaps['manage_options'] = true;
	$reject( static fn() => $confirmed->invoke( null ), 'Missing confirmation' );
	$_POST['kf_confirm'] = '1';
	$_POST['kf_issue_nonce'] = 'invalid';
	$reject( static fn() => $confirmed->invoke( null ), 'Bad issue nonce' );

	$pdf = "%PDF-1.4\n% synthetic archive fixture\n%%EOF";
	$doc = array(
		'id' => 1, 'document_key' => hash( 'sha256', 'fixture' ), 'booking_id' => 1,
		'document_type' => 'invoice', 'invoice_number' => 'TEST-1', 'native_invoice_id' => 1,
		'issued_at' => '2026-01-02 12:00:00', 'service_from' => '2026-01-01', 'service_to' => '2026-01-02',
		'storage_reference' => 'assigned/' . gmdate( 'Y/m/' ) . wp_generate_uuid4() . '/original.pdf',
		'file_hash' => hash( 'sha256', $pdf ), 'file_size' => strlen( $pdf ),
		'archived_at' => gmdate( 'Y-m-d H:i:s' ), 'status' => 'archived', 'details' => '{}',
	);
	$files[] = $doc['storage_reference'];
	Archive::write( $doc, $pdf );
	archive_check( 1 === $wpdb->insert( Database::documents(), $doc ), 'Test original' );
	$room = array( 'room' => 1, 'label' => 'Übernachtung', 'rate' => 7000, 'net' => 10000, 'tax' => 700, 'gross' => 10700 );
	$drink = array( 'room' => 1, 'label' => 'Getränk', 'rate' => 19000, 'net' => 504, 'tax' => 96, 'gross' => 600 );
	DocumentLines::save( $doc, array( $room, $drink, array( 'label' => 'Saft' ) + $drink ), true );
	$doc = Documents::find( array( 'id' => 1 ) )[0];
	$resources = VikBooking::pdf_resources();
	$company = $resources['company'] . ( '' === $resources['issuer'] ? '' : "\n" . $resources['issuer'] );
	$calculate = static function ( $mode ) use ( $doc, $room, $company ) {
		$lines = Corrections::remaining( Documents::chain( $doc ) );
		$booking = array( 'total' => 10700, 'cancelled' => false, 'lines' => array( $room ), 'stay' => '02.01.2026 bis 03.01.2026' );
		$preview = Corrections::preview( $lines, $booking, $mode, array( 2 ) );
		$drafts = DocumentPdf::preview_data( $doc, $booking, $preview, $mode, 'Test', 'Erika Beispiel' );
		return compact( 'company', 'drafts' );
	};
	$partial = static fn() => DocumentIssue::run( 1, 0, static fn() => $calculate( 'partial' ) );
	$interrupt( $partial, "UPDATE " . chr( 96 ) . $numbers . chr( 96 ) );
	$op = DocumentIssue::pending( 1 );
	$staged = json_decode( $op['staged'], true, 512, JSON_THROW_ON_ERROR );
	$files[] = $staged['storage_reference'];
	archive_check( Archive::verified( $staged ) === base64_decode( $staged['bytes'] ), 'File before rollback' );
	archive_check( 1 === count( Documents::chain( $doc ) ), 'Rolled back document' );
	$reject( $partial, 'Duplicate start' );
	$resume = static fn() => DocumentIssue::run( 1, (int) $op['id'], static fn() => throw new \RuntimeException( 'Recalculated' ) );
	$id = $resume();
	$reject( $resume, 'Duplicate resume' );
	$chain = Documents::chain( $doc );
	archive_check( 2 === count( $chain ) && $chain[1]['file_hash'] === $staged['file_hash'] && (int) $chain[1]['id'] === $id, 'Identical file after retry' );
	archive_check( -600 === (int) $chain[1]['gross_minor'] && 123 === (int) $chain[1]['created_by'], 'Signed amount and approver' );
	$_GET = array( 'document' => $id );
	ob_start();
	Admin::archive();
	$html = html_entity_decode( ob_get_clean(), ENT_QUOTES, 'UTF-8' );
	archive_check( str_contains( $html, 'Teilweise korrigiert' ) && str_contains( $html, 'Originalrechnung #1' )
		&& str_contains( $html, 'Erstellt von' ) && str_contains( $html, 'Korrekturgrund</th><td>Test' ), 'Correction details' );
	archive_check( str_contains( $html, 'Steuerübersicht' ) && str_contains( $html, '19 %' )
		&& str_contains( $html, '−5,04 EUR' ) && str_contains( $html, '−0,96 EUR' ), 'Signed tax breakdown' );
	$states = new \ReflectionMethod( Admin::class, 'chain_states' );
	$full = $chain;
	$full[1]['gross_minor'] = -(int) $doc['gross_minor'];
	archive_check( array( 'full', 'full' ) === array_values( $states->invoke( null, $full ) ), 'Full correction distinct from cancellation' );
	$replace = static fn() => DocumentIssue::run( 1, 0, static fn() => $calculate( 'replace' ) );
	$interrupt( $replace, "WHERE document_type = 'replacement' AND issue_year" );
	$chain = Documents::chain( $doc );
	$files[] = $chain[2]['storage_reference'];
	$op = DocumentIssue::pending( 1 );
	archive_check( 3 === count( $chain ) && 'cancellation' === $chain[2]['document_type'] && ! Corrections::remaining( $chain ), 'Cancellation committed' );
	$_GET = array( 'document' => $chain[2]['id'] );
	ob_start();
	Admin::archive();
	$html = ob_get_clean();
	archive_check( str_contains( $html, 'Noch auszustellen: Ersatzrechnung' ) && str_contains( $html, '107,00 EUR' )
		&& preg_match( '/name="kf_issue_nonce" value="([^"]+)"/', $html, $match ), 'Resume form on cancellation' );
	archive_check( str_contains( $html, 'kf-state-cancelled' ) && str_contains( $html, 'Steuerübersicht' ), 'Cancellation status and tax' );
	$_POST = array( 'kf_confirm' => '1', 'kf_document' => '1', 'kf_resume' => $op['id'], 'kf_issue_nonce' => $match[1] );
	$_GET['document'] = $confirmed->invoke( null );
	ob_start();
	Admin::archive();
	$html = ob_get_clean();
	archive_check( ! str_contains( $html, 'Ausstellung fortsetzen' ) && str_contains( $html, 'PDF herunterladen' )
		&& str_contains( $html, 'Verbleibender Rechnungswert' ), 'Final archive view' );
	archive_check( str_contains( $html, 'kf-state-replacement' ) && 1 === substr_count( $html, 'aria-current="page"' )
		&& str_contains( $html, 'Steuerübersicht' ), 'Replacement and selected document' );
	$_GET = array();
	ob_start();
	Admin::archive();
	$html = ob_get_clean();
	archive_check( 4 === substr_count( $html, '>Details</a>' ) && 4 === substr_count( $html, 'task=editorder' )
		&& 2 === substr_count( $html, 'kf-state-cancelled' ) && str_contains( $html, 'kf-state-partial' )
		&& str_contains( $html, 'kf-state-replacement' ), 'Archive actions and chain states' );
	$chain = Documents::chain( $doc );
	$files[] = $chain[3]['storage_reference'];
	archive_check( ! DocumentIssue::pending( 1 ) && 4 === count( $chain ), 'Replacement resumed' );
	archive_check( '2026-01-02' === $chain[3]['service_from'] && 10700 === Corrections::remaining( $chain )[0]['gross'], 'Stay and balance' );
	$text = ( new \Smalot\PdfParser\Parser() )->parseContent( Archive::verified( $chain[3] ) )->getText();
	archive_check( str_contains( $text, $chain[2]['invoice_number'] ) && ! str_contains( $text, 'ENTWURF' ), 'Linked final PDF' );
	archive_check( 3 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM $numbers WHERE status='issued' AND document_id IS NOT NULL" ), 'Three issued numbers' );
	$extend = static function ( int $day, int $nights ) use ( $doc, $room, $company ) {
		$lines = Corrections::remaining( Documents::chain( $doc ) );
		$unit = $room;
		foreach ( array( 'net', 'tax', 'gross' ) as $key ) {
			$unit[ $key ] *= $nights;
		}
		$booking = array(
			'period' => array( '2026-01-02', sprintf( '2026-01-%02d', $day ) ),
			'lines' => array( $unit ), 'total' => $unit['gross'], 'cancelled' => false,
		);
		$change = Corrections::preview( $lines, $booking, 'changes' );
		$drafts = DocumentPdf::preview_data( $doc, $booking, $change, 'changes', 'Test', 'Erika Beispiel' );
		return compact( 'company', 'drafts' );
	};
	$first = DocumentIssue::run( 1, 0, static fn() => $extend( 4, 2 ) );
	$extension = Documents::find( array( 'id' => $first ) )[0];
	$periods = json_decode( $extension['details'], true )['periods'];
	archive_check( array( '2026-01-03', '2026-01-04' ) === $periods['added'] && '2026-01-04' === $extension['service_to'], 'Extension after replacement' );
	$second = DocumentIssue::run( 1, 0, static fn() => $extend( 5, 3 ) );
	$extension = Documents::find( array( 'id' => $second ) )[0];
	$periods = json_decode( $extension['details'], true )['periods'];
	archive_check( array( '2026-01-04', '2026-01-05' ) === $periods['added'] && '2026-01-05' === $extension['service_to'], 'Only the latest added night' );
	$text = ( new \Smalot\PdfParser\Parser() )->parseContent( Archive::verified( $extension ) )->getText();
	$_GET = array( 'document' => $second );
	ob_start();
	Admin::archive();
	$html = ob_get_clean();
	foreach ( array( '01.01.2026 bis 02.01.2026', '02.01.2026 bis 04.01.2026', '02.01.2026 bis 05.01.2026', '04.01.2026 bis 05.01.2026' ) as $period ) {
		archive_check( str_contains( $text, $period ) && str_contains( $html, $period ), 'PDF and archive ' . $period );
	}
	$cancel = $calculate( 'cancel' );
	archive_check( '02.01.2026 bis 05.01.2026' === $cancel['drafts']['cancellation'][0]['stay'], 'Cancel most recent stay' );
	archive_check( $pdf === Archive::verified( $doc ), 'Original intact' );
} finally {
	if ( str_starts_with( $wpdb->prefix, 'kf_test_' ) && $files ) {
		$files = array_merge( $files, $wpdb->get_col( 'SELECT storage_reference FROM ' . Database::documents() ) );
		$stage = $wpdb->get_var( 'SELECT staged FROM ' . Database::operations() . ' WHERE staged IS NOT NULL' );
		if ( $stage ) {
			$files[] = json_decode( $stage, true )['storage_reference'];
		}
	}
	$wpdb->prefix = $prefix;
	$current_user = $user;
	$_POST = $post;
	$_GET = $get;
	$root = dirname( realpath( ABSPATH ) ) . DIRECTORY_SEPARATOR . 'krone-finance-archive';
	foreach ( $files as $ref ) {
		if ( ! is_string( $ref ) || ! preg_match( '~^assigned/[0-9]{4}/[0-9]{2}/[a-f0-9-]{36}/original\.pdf$~D', $ref ) ) {
			continue;
		}
		$path = $root . DIRECTORY_SEPARATOR . str_replace( '/', DIRECTORY_SEPARATOR, $ref );
		if ( realpath( $path ) === $path && ! is_link( $path ) ) {
			unlink( $path );
			rmdir( dirname( $path ) );
		}
	}
}
