<?php
namespace Krone\Finance;

if ( 'cli' !== PHP_SAPI || ! defined( 'ABSPATH' ) || 'local' !== wp_get_environment_type() ) {
	exit;
}

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../includes/Corrections.php';
require_once __DIR__ . '/../includes/DocumentIssue.php';
require_once __DIR__ . '/../admin/Admin.php';

function preview_check( bool $ok, string $test ): void {
	if ( ! $ok ) {
		throw new \RuntimeException( $test );
	}
	echo $test . " OK\n";
}

global $wpdb, $current_user;
$before_user = wp_get_current_user();
$before_post = $_POST;
$before_request = $_REQUEST;
$numbers = static function () use ( $wpdb ) {
	return $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Database::numbers() );
};
$count = $numbers();
$render = new \ReflectionMethod( Admin::class, 'correction_preview' );
$bytes = new \ReflectionMethod( Admin::class, 'preview_bytes' );
$reject = static function ( string $name, int $code = 0 ) use ( $bytes ) {
	try {
		$bytes->invoke( null );
		preview_check( false, $name );
	} catch ( \DomainException $error ) {
		preview_check( $code === $error->getCode(), $name );
	}
};
$parser = new \Smalot\PdfParser\Parser();
$fixture = array( 'operator' => 'Müller & Söhne', 'vat_id' => 'DE-MUSTER' );
$issuer_option = static function () use ( &$fixture ) {
	return $fixture;
};
add_filter( 'pre_option_krone_finance_issuer', $issuer_option );
try {
	// Test capability checks in memory only. No account or role is updated.
	$current_user = new \WP_User();
	$doc = null;
	$offset = 0;
	do {
		$candidates = Documents::find( array( 'document_type' => 'invoice' ), $offset );
		foreach ( $candidates as $candidate ) {
			if ( 'archived' !== $candidate['status'] || 0 !== Documents::next_version( $candidate )
				|| 1 !== count( Documents::chain( $candidate ) ) || DocumentIssue::pending( (int) $candidate['id'] ) ) {
				continue;
			}
			$lines = DocumentLines::read( (int) $candidate['id'] );
			if ( 'Original geprüft' === DocumentLines::status( $candidate, $lines )
				&& 3 === count( $lines ) && 2 === count( array_unique( array_column( $lines, 'rate' ) ) ) ) {
				$doc = $candidate;
				break 2;
			}
		}
		$offset += count( $candidates );
	} while ( $candidates );
	preview_check( null !== $doc, 'Local reference invoice' );
	$recipient = VikBooking::preview_recipient( $doc );
	$issuer = VikBooking::pdf_resources()['company'];
	$reason = 'Frühstück geändert & Gästezahl geprüft';
	$_POST = array(
		'kf_document' => (string) $doc['id'], 'kf_mode' => 'partial', 'kf_reason' => $reason,
		'kf_lines' => array( (string) $lines[1]['line_id'], (string) $lines[2]['line_id'] ),
		'kf_nonce' => wp_create_nonce( 'kf_preview_' . $doc['id'] ), 'kf_pdf' => 'correction',
	);
	$reject( 'Permission denied', 403 );
	$current_user->allcaps['com_vikbooking_vbo_bookings'] = true;
	$nonce = $_POST['kf_nonce'];
	$_POST['kf_nonce'] = 'invalid';
	$reject( 'Invalid nonce', 403 );
	$_POST['kf_nonce'] = $nonce;
	foreach ( array( 'partial' => 'correction', 'cancel' => 'cancellation' ) as $mode => $type ) {
		$_POST['kf_mode'] = $mode;
		$_POST['kf_pdf'] = $type;
		$_REQUEST = $_POST;
		ob_start();
		$render->invoke( null, $doc, $lines, 'Original geprüft', 0 );
		$html = ob_get_clean();
		preview_check( str_contains( $html, 'formtarget="_blank"' ) && str_contains( $html, 'admin-post.php?action=krone_finance_preview' ), 'Form target' );
		preview_check( str_contains( $html, 'Aufenthalt · ' . DocumentPdf::period_text( array( $doc['service_from'], $doc['service_to'] ) ) ), 'Archived stay in preview' );
		preview_check( str_contains( $html, nl2br( esc_html( $recipient ) ) ) && str_contains( $html, nl2br( esc_html( $issuer ) ) ), 'Addresses' );
		preview_check( 1 === preg_match( '/name="kf_draft" value="([^"]+)"/', $html, $match ), 'Draft token' );
		$_POST['kf_draft'] = $match[1];
		preview_check( str_contains( $html, 'Müller &amp; Söhne' ) && str_contains( $html, 'DE-MUSTER' ), 'Issuer preview' );
		$fixture['vat_id'] = '';
		$reject( 'Changed issuer' );
		$fixture['vat_id'] = 'DE-MUSTER';
		$_POST['gross'] = '999999999';
		$amount = 'partial' === $mode ? $lines[1]['gross'] + $lines[2]['gross'] : (int) $doc['gross_minor'];
		for ( $i = 0; $i < 2; ++$i ) {
			$text = preg_replace( '/\s+/u', ' ', $parser->parseContent( $bytes->invoke( null ) )->getText() );
			preview_check( str_contains( $text, 'ENTWURF' ) && str_contains( $text, Documents::TYPES[ $type ] )
				&& str_contains( $text, $reason ) && str_contains( $text, $doc['invoice_number'] )
				&& str_contains( $text, '-' . number_format( $amount / 100, 2, ',', '.' ) . ' €' ), 'Calculated ' . $type );
		}
		$input = $_POST;
		$_POST['kf_pdf'] = 'replacement';
		$reject( 'Wrong document type' );
		$_POST = $input;
		$_POST['kf_reason'] = 'Changed';
		$reject( 'Changed draft' );
		$_POST = $input;
		if ( 'partial' === $mode ) {
			$_POST['kf_lines'] = array( '0' );
			$reject( 'Invalid position' );
			$_POST['kf_lines'] = array( (string) $lines[0]['line_id'] );
			$reject( 'Changed selection' );
			$_POST = $input;
		}
	}
	$booking = array(
		'total' => $lines[0]['gross'], 'cancelled' => false, 'lines' => array( $lines[0] ),
		'stay' => '10.02.2027 bis 12.02.2027',
	);
	$preview = Corrections::preview( $lines, $booking, 'replace' );
	$pair = DocumentPdf::preview_data( $doc, $booking, $preview, 'replace', $reason, 'Testperson' );
	preview_check( array( 'cancellation', 'replacement' ) === array_keys( $pair ), 'Two drafts' );
	foreach ( $pair as $type => $args ) {
		$text = $parser->parseContent( DocumentPdf::draft( ...$args ) )->getText();
		preview_check( str_contains( $text, Documents::TYPES[ $type ] ) && str_contains( $text, $args[0]['stay'] ), 'Stay on ' . $type );
	}
	$periods = new \ReflectionMethod( DocumentPdf::class, 'periods' );
	$root = array( 'document_type' => 'invoice', 'service_from' => '2026-12-25', 'service_to' => '2026-12-27' );
	foreach ( array(
		'Extension' => array( '2026-12-25', '2026-12-28', 'added', '2026-12-27', '2026-12-28' ),
		'Shortening' => array( '2026-12-25', '2026-12-26', 'removed', '2026-12-26', '2026-12-27' ),
		'Earlier arrival' => array( '2026-12-24', '2026-12-27', 'added', '2026-12-24', '2026-12-25' ),
		'Later arrival' => array( '2026-12-26', '2026-12-27', 'removed', '2026-12-25', '2026-12-26' ),
	) as $label => [ $from, $to, $key, $start, $end ] ) {
		$dates = $periods->invoke( null, array( $root ), array( 'period' => array( $from, $to ) ), 'changes' );
		preview_check( $dates[ $key ] === array( $start, $end ) && $dates['stay'] === array( $from, $to ), $label );
	}
	foreach ( array( 'Shift' => array( '2026-12-26', '2026-12-28' ), 'Price only' => array( '2026-12-25', '2026-12-27' ) ) as $label => $range ) {
		$dates = $periods->invoke( null, array( $root ), array( 'period' => $range ), 'changes' );
		preview_check( ! isset( $dates['added'] ) && ! isset( $dates['removed'] ) && $dates['stay'] === $range, $label );
	}
	$legacy = array( 'document_type' => 'correction', 'details' => '{}' ) + $root;
	$dates = $periods->invoke( null, array( $root, $legacy ), array( 'period' => array( '2026-12-25', '2026-12-29' ) ), 'changes' );
	preview_check( null === $dates['prior'] && ! isset( $dates['added'] ), 'No inferred nights after legacy correction' );
	preview_check( null !== $count && $numbers() === $count, 'No number allocated' );
} finally {
	remove_filter( 'pre_option_krone_finance_issuer', $issuer_option );
	$current_user = $before_user;
	$_POST = $before_post;
	$_REQUEST = $before_request;
}
