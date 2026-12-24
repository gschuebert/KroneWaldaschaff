<?php
namespace Krone\Finance;

if ( PHP_SAPI !== 'cli' || ! defined( 'ABSPATH' ) || 'local' !== wp_get_environment_type() ) {
	exit;
}
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../includes/Corrections.php';

function draft_check( bool $ok, string $test ): void {
	if ( ! $ok ) {
		throw new \RuntimeException( $test );
	}
	echo $test . " OK\n";
}

$base = array(
	'date' => '20.12.2026', 'recipient' => "Erika Musterfrau\nMusterstraße 12\n12345 Musterstadt",
	'original' => 'MUSTER-057/WEB', 'original_date' => '18.12.2026', 'stay' => '14.12.2026 bis 18.12.2026',
	'original_gross' => 22000, 'before' => 22000,
);
$original = array(
	array( 'line_id' => 1, 'room' => 1, 'label' => 'Übernachtung', 'rate' => 7000, 'net' => 16822, 'tax' => 1178, 'gross' => 18000 ),
	array( 'line_id' => 2, 'room' => 1, 'label' => 'Frühstück Speisen', 'rate' => 7000, 'net' => 3178, 'tax' => 222, 'gross' => 3400 ),
	array( 'line_id' => 3, 'room' => 1, 'label' => 'Frühstück Getränke', 'rate' => 19000, 'net' => 504, 'tax' => 96, 'gross' => 600 ),
);
$booking = array( 'total' => 18000, 'cancelled' => false, 'lines' => array( $original[0] ) );
$partial = Corrections::preview( $original, $booking, 'partial', array( 2, 3 ) );
$replace = Corrections::preview( $original, $booking, 'replace' );
$cases = array(
	'correction' => array( 'K', 'Frühstück für den gesamten Aufenthalt entfernt.', $partial['rows'], array( '-36,82', '-3,18', '-40,00', '180,00', '-2,22', '-0,96', 'Frühstück Getränke' ) ),
	'cancellation' => array( 'S', 'Vollständige Aufhebung der ursprünglichen Rechnung vor Neuausstellung.', $replace['rows'], array( '-205,04', '-14,96', '-220,00', '0,00', '-14,00', '-0,96', 'Übernachtung' ) ),
	'replacement' => array( 'E', 'Neuausstellung nach Storno. Die Übernachtung wird ohne Frühstück abgerechnet.', $replace['replacement'], array( '168,22', '11,78', '180,00', 'MUSTER-S-2026-0001' ) ),
);
$parser = new \Smalot\PdfParser\Parser();
$samples = array();
foreach ( $cases as $type => [ $prefix, $reason, $items, $expected ] ) {
	$data = $base + compact( 'type', 'reason' );
	$data['reference'] = "MUSTER-$prefix-2026-0001";
	if ( 'replacement' === $type ) {
		$data['before'] = 0;
		$data['previous'] = 'MUSTER-S-2026-0001';
	}
	$bytes = DocumentPdf::draft( $data + array( 'draft' => false ), $items );
	$parsed = $parser->parseContent( $bytes );
	draft_check( 1 === count( $parsed->getPages() ) && str_contains( $bytes, '/Subtype /Image' ), "$type layout and logo" );
	$text = preg_replace( '/\s+/u', ' ', $parsed->getText() );
	draft_check( str_contains( $text, 'Kein gültiger Rechnungsbeleg' ), "$type draft footer" );
	foreach ( array_merge( $expected, array( $data['reference'], $data['original'], $data['original_date'], $data['stay'], Documents::TYPES[ $type ], 'ENTWURF', 'Musterstraße', 'Umsatzsteuer 7 %', '€' ) ) as $needle ) {
		draft_check( str_contains( $text, $needle ), "$type $needle" );
	}
	$samples[ Documents::TYPES[ $type ] ] = $bytes;
}
$data = array( 'type' => 'cancellation', 'reference' => 'MUSTER-S-2026-0002', 'previous' => 'MUSTER-K-2026-0002',
	'before' => 18000, 'reason' => 'Reststorno nach zwei Teilkorrekturen.' ) + $base;
$rest = Corrections::preview( $booking['lines'], array(), 'cancel' );
$text = $parser->parseContent( DocumentPdf::draft( $data, $rest['rows'] ) )->getText();
draft_check( str_contains( $text, $data['previous'] ) && str_contains( $text, '-180,00' ), 'Prior corrections' );
$many = array();
for ( $i = 1; $i <= 42; ++$i ) {
	$many[] = array( 'room' => $i, 'label' => "Übernachtung $i mit längerer Leistungsbeschreibung und Zusatztext" ) + $rest['rows'][0];
}
$data['before'] = $data['original_gross'] = 42 * 18000;
unset( $data['previous'] );
$issuer_option = static fn() => array( 'operator' => 'Müller & Söhne', 'vat_id' => 'DE-MUSTER' );
add_filter( 'pre_option_krone_finance_issuer', $issuer_option );
try {
	$long_pdf = DocumentPdf::draft( $data, $many );
} finally {
	remove_filter( 'pre_option_krone_finance_issuer', $issuer_option );
}
$pages = $parser->parseContent( $long_pdf )->getPages();
draft_check( count( $pages ) > 1, 'Page breaks' );
foreach ( $pages as $index => $page ) {
	$text = $page->getText();
	draft_check( str_contains( $text, 'Müller & Söhne' ) && str_contains( $text, 'DE-MUSTER' ), 'Issuer on each page' );
	draft_check( str_contains( $text, 'ENTWURF' ) && str_contains( $text, 'Seite ' . ( $index + 1 ) . ' / ' . count( $pages ) ), 'Page identification' );
}
draft_check( str_contains( $text, '-7.560,00' ), 'Multi-page total' );
add_filter( 'pre_option_krone_finance_issuer', '__return_empty_array' );
try {
	$text = $parser->parseContent( DocumentPdf::draft( $data, $many ) )->getText();
	draft_check( ! str_contains( $text, 'Betreiber:' ) && ! str_contains( $text, 'USt-IdNr.:' ), 'Empty issuer fields' );
} finally {
	remove_filter( 'pre_option_krone_finance_issuer', '__return_empty_array' );
}
$many[0]['tax']++;
try {
	DocumentPdf::draft( $data, $many );
	draft_check( false, 'Incorrect cents accepted' );
} catch ( \DomainException $error ) {
	draft_check( true, 'Incorrect cents rejected' );
}
$fee_data = array( 'previous' => 'MUSTER-S-2026-0001', 'paid' => 24000, 'currency' => 'EUR' ) + $base;
$fee = array(
	'booking' => 12345, 'date' => '2026-12-14', 'no_show' => false, 'tax' => 'damages', 'percent' => '80',
	'lines' => array( array( 'room' => 1, 'night' => 8000, 'breakfast' => 1000, 'base' => 7000, 'fee' => 5600 ) ),
	'total' => 5600,
);
foreach ( array( null, 'taxable' ) as $tax ) {
	try {
		DocumentPdf::fee_draft( $fee_data, array( 'tax' => $tax ) + $fee );
		draft_check( false, 'Unconfirmed damages accepted' );
	} catch ( \DomainException $error ) {
		draft_check( true, 'No damages draft for other tax treatment' );
	}
}
foreach ( array( 'Stornierungsgebühr', 'No-Show-Gebühr' ) as $index => $title ) {
	if ( $index ) {
		$fee['no_show'] = true;
		$fee['lines'][] = array( 'room' => 2, 'night' => 12000, 'breakfast' => 2000, 'base' => 10000, 'fee' => 8000 );
		$fee['total'] = 13600;
		$fee_data['paid'] = 60000;
	}
	$bytes = DocumentPdf::fee_draft( $fee_data, $fee );
	$parsed = $parser->parseContent( $bytes );
	$text = preg_replace( '/\s+/u', ' ', $parsed->getText() );
	draft_check( 1 === count( $parsed->getPages() ) && str_contains( $bytes, '/Subtype /Image' ), "$title layout and logo" );
	foreach ( array( $title, 'ENTWURF', 'Kein gültiger Rechnungsbeleg', 'Buchung 12345', $fee_data['previous'],
		$fee_data['original'], '80 %', '80,00', '-10,00', '70,00', '56,00', 'nicht umsatzsteuerbar',
		$index ? '136,00' : '240,00', $index ? '464,00' : '184,00' ) as $needle ) {
		draft_check( str_contains( $text, $needle ), "$title $needle" );
	}
	draft_check( ! preg_match( '/UMSATZSTEUERÜBERSICHT|USt\.|Netto|Brutto|Umsatzsteuer 0 %/u', $text ), 'No tax table' );
	$samples[ $title ] = $bytes;
}
$fee['no_show'] = false;
$fee['lines'] = array( $fee['lines'][0] );
$fee['total'] = 5600;
$fee_data['paid'] = 14000;
$invalid_fee = $fee;
$invalid_fee['total']++;
try {
	DocumentPdf::fee_draft( $fee_data, $invalid_fee );
	draft_check( false, 'Incorrect fee total accepted' );
} catch ( \DomainException $error ) {
	draft_check( true, 'Incorrect fee total rejected' );
}
$text = $parser->parseContent( DocumentPdf::fee_draft( $fee_data, $fee ) )->getText();
foreach ( array( '140,00', '56,00', '84,00', $fee_data['previous'], $fee_data['original'] ) as $expected ) {
	draft_check( str_contains( $text, $expected ), "After partial refund $expected" );
}
return $samples;
