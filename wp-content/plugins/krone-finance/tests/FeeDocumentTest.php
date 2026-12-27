<?php
namespace Krone\Finance;

if ( PHP_SAPI !== 'cli' || defined( 'ABSPATH' ) ) {
	exit;
}
define( 'ABSPATH', dirname( __DIR__ ) );
require_once __DIR__ . '/../vendor/autoload.php';
require_once dirname( __DIR__, 2 ) . '/vikbooking/site/helpers/tcpdf/tcpdf.php';
require_once __DIR__ . '/../includes/Finance.php';
require_once __DIR__ . '/../includes/CancellationPolicy.php';
require_once __DIR__ . '/../includes/DocumentPdf.php';

// Only the branding of the issuer is read from VikBooking for this PDF check.
final class VikBooking {
	public static function pdf_resources(): array {
		return array(
			'company' => "Musterhotel\nMusterstraße 1\n12345 Musterstadt",
			'logo'    => '',
			'issuer'  => 'Betreiber: Muster',
		);
	}
}

function fee_check( bool $ok, string $test ): void {
	if ( ! $ok ) {
		throw new \RuntimeException( $test );
	}
	echo $test . " OK\n";
}

// Only the day of the channel cancellation is derived from the stored history.
function wp_date( string $format, ?int $timestamp = null ) {
	return gmdate( $format, $timestamp ?? time() );
}

$parser = new \Smalot\PdfParser\Parser();
$recipient = "Erika Musterfrau\nMusterstraße 12\n12345 Musterstadt";
$details = array(
	'booking' => 12345, 'date' => '2026-12-14', 'no_show' => false, 'tax' => 'taxable', 'percent' => '80',
	'lines'   => array( array( 'room' => 1, 'night' => 8000, 'breakfast' => 1000, 'base' => 7000, 'fee' => 5600 ) ),
	'total'   => 5600,
);
// A fee root has no invoice chain: date, recipient and stay are the only document references.
$root = array(
	'date' => '20.12.2026', 'recipient' => $recipient, 'stay' => '14.12.2026 bis 18.12.2026',
	'currency' => 'EUR', 'paid' => 14000, 'type' => 'fee',
	'decision' => array( 'type' => 'damages', 'reason' => 'Echter Schadensersatz, keine Leistung erbracht.' ),
);
$text = preg_replace( '/\s+/u', ' ', $parser->parseContent( DocumentPdf::fee_draft( $root, $details ) )->getText() );
foreach ( array( 'Stornierungsgebühr', 'Buchung 12345', 'BELEGEMPFÄNGER', '80 %', '80,00', '-10,00', '70,00',
	'56,00', 'nicht umsatzsteuerbar', '140,00', '84,00', 'ENTWURF' ) as $needle ) {
	fee_check( str_contains( $text, $needle ), "Fee root $needle" );
}
fee_check( ! str_contains( $text, 'Stornorechnung' ) && ! str_contains( $text, 'Vorbeleg' ) &&
	! str_contains( $text, 'RECHNUNGSEMPFÄNGER' ), 'Fee root without invoice reference' );
fee_check( ! preg_match( '/UMSATZSTEUERÜBERSICHT|Netto|Brutto|Umsatzsteuer 0 %/u', $text ), 'Fee root without tax table' );
// The confirmed tax treatment at issue time overrides the historical snapshot value.
$chain = array( 'original' => 'MUSTER-057/WEB', 'original_date' => '18.12.2026', 'previous' => 'MUSTER-S-2026-0001' ) +
	array( 'tax' => 'damages' ) + $root;
$text = preg_replace( '/\s+/u', ' ', $parser->parseContent( DocumentPdf::fee_draft( $chain, $details ) )->getText() );
foreach ( array( 'MUSTER-057/WEB', 'MUSTER-S-2026-0001', 'Stornorechnung', 'Rechnung', 'Vom' ) as $needle ) {
	fee_check( str_contains( $text, $needle ), "Fee chain $needle" );
}
// An archived fee document stores the tax type without a repeat of the snapshot field.
$archived = array( 'decision' => array( 'type' => 'damages', 'reason' => 'Bestätigt' ) ) + $chain;
unset( $archived['tax'] );
fee_check( str_contains( $parser->parseContent( DocumentPdf::fee_draft( $archived, $details ) )->getText(), 'MUSTER-S-2026-0001' ),
	'Fee chain from stored decision' );
foreach ( array( null, 'taxable' ) as $type ) {
	try {
		DocumentPdf::fee_draft( array( 'decision' => array( 'type' => $type, 'reason' => 'Prüfung' ) ) +
			array( 'tax' => 'damages' ) + $root, $details );
		fee_check( false, 'Unconfirmed damages accepted' );
	} catch ( \DomainException $error ) {
		fee_check( true, 'Fee root requires confirmed damages' );
	}
}
$without_stay = $root;
unset( $without_stay['stay'] );
try {
	DocumentPdf::fee_draft( $without_stay, $details );
	fee_check( false, 'Missing stay accepted' );
} catch ( \DomainException $error ) {
	fee_check( true, 'Fee root requires stay' );
}
$wrong_total = $details;
$wrong_total['total']++;
try {
	DocumentPdf::fee_draft( $root, $wrong_total );
	fee_check( false, 'Incorrect fee total accepted' );
} catch ( \DomainException $error ) {
	fee_check( true, 'Incorrect fee total rejected' );
}
// A channel reported fee is taken over unchanged and keeps its origin.
$channel_row = array(
	'id' => 12345, 'status' => 'cancelled', 'channel' => 'Booking.com', 'idorderota' => '4711', 'currency' => 'EUR',
	'canc_fee' => '72.00',
	'history' => array(
		array( 'idorder' => 12345, 'dt' => '2026-12-25 12:47:15', 'type' => 'CB' ),
	),
);
$channel = CancellationPolicy::channel_fee( $channel_row );
fee_check( is_array( $channel ) && 7200 === $channel['total'] && 'channel' === $channel['source'] &&
	'Booking.com' === $channel['origin'] && '72.00' === $channel['reported'] && '2026-12-25' === $channel['date'] &&
	array() === $channel['lines'] && null === $channel['percent'] && false === $channel['no_show'], 'Channel fee keeps origin' );
foreach ( array(
	'ohne Kanal' => array( 'channel' => '', 'idorderota' => '' ),
	'ohne Gebühr' => array( 'canc_fee' => '0.00' ),
	'nicht storniert' => array( 'status' => 'confirmed' ),
	'ohne Stornoereignis' => array( 'history' => array( array( 'idorder' => 12345, 'dt' => '2026-12-25 12:40:10', 'type' => 'NT' ) ) ),
) as $label => $override ) {
	fee_check( null === CancellationPolicy::channel_fee( $override + $channel_row ), "Channel fee rejected: $label" );
}
$text = preg_replace( '/\s+/u', ' ', $parser->parseContent( DocumentPdf::fee_draft( $root, $channel ) )->getText() );
foreach ( array( 'Stornogebühr laut Kanal Booking.com', 'KANALMELDUNG', '72,00', 'übernommen, nicht berechnet' ) as $needle ) {
	fee_check( str_contains( $text, $needle ), "Channel fee PDF $needle" );
}
fee_check( ! str_contains( $text, 'Erste Nacht' ) && ! str_contains( $text, '80 %' ) &&
	! str_contains( $text, 'Berechnungsgrundlage' ), 'Channel fee PDF without own calculation' );
$without_origin = $channel;
$without_origin['origin'] = '';
try {
	DocumentPdf::fee_draft( $root, $without_origin );
	fee_check( false, 'Channel fee without origin accepted' );
} catch ( \DomainException $error ) {
	fee_check( true, 'Channel fee requires origin' );
}
