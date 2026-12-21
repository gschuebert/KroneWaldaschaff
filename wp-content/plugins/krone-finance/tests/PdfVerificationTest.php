<?php
namespace Krone\Finance;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type() ) {
	exit;
}

function pdf_check( bool $ok, string $test ): void {
	if ( ! $ok ) {
		throw new \RuntimeException( $test );
	}
	echo $test . " OK\n";
}

$dates = "Datum  29.02.2024\nCheck-in: 30.12.2024\nCheck-out: 02.01.2025";
$expected_dates = array( 'issued_at' => '2024-02-29', 'service_from' => '2024-12-30', 'service_to' => '2025-01-02' );
pdf_check( $expected_dates === PdfVerification::dates( $dates ), 'Calendar dates across years' );
pdf_check( array() === PdfVerification::dates( '' ), 'Missing dates' );
pdf_check( ! isset( PdfVerification::dates( str_replace( '29.02.2024', '29.02.2023', $dates ) )['issued_at'] ), 'Invalid date' );
pdf_check( ! isset( PdfVerification::dates( $dates . "\nDatum 01.01.2024" )['issued_at'] ), 'Ambiguous date' );
pdf_check( array( 'issued_at' => '2024-02-29' ) === PdfVerification::dates( str_replace( '2025', '2023', $dates ) ), 'Reversed stay' );
pdf_check( array() === PdfVerification::dates( 'Check-in: 01.01.2026' ), 'Incomplete stay' );
$text = <<<'PDF'
Rechnungsnummer  1 /TEST
Beschreibung Netto Steuern Preis
Zimmer 1 · Übernachtung (7 %) 100,00 € 7,00 € 107,00 €
Zimmer 1 · Frühstück (19 %) 10,00 € 1,90 € 11,90 €
Steuerübersicht Steuersatz Gesamt
USt. 7 % 7,00 €
USt. 19 % 1,90 €
Gesamt 110,00 €
Steuern 8,90 €
Gesamtsumme 118,90 €
PDF;
$lines = array(
	array( 'room' => 1, 'label' => 'Übernachtung', 'rate' => 7000, 'net' => 10000, 'tax' => 700, 'gross' => 10700 ),
	array( 'room' => 1, 'label' => 'Frühstück', 'rate' => 19000, 'net' => 1000, 'tax' => 190, 'gross' => 1190 ),
);
$compare = static fn( $input ) => PdfVerification::compare( $input, '1/TEST', $lines )[0];
pdf_check( 'verified' === $compare( $text ), 'Mixed rates' );
pdf_check( 'verified' === $compare( str_replace( '€', 'EUR', $text ) ), 'EUR' );
$whole = strtr( $text, array( '10,00 € 1,90 € 11,90 €' => '10,08 € 1,92 € 12,00 €', '1,90 €' => '1,92 €', '110,00 €' => '110,08 €', '8,90 €' => '8,92 €', '118,90 €' => '119 €' ) );
$whole_lines = $lines;
$whole_lines[1] = array_replace( $lines[1], array( 'net' => 1008, 'tax' => 192, 'gross' => 1200 ) );
foreach ( array( '119 €', '119 EUR', '119,00 €' ) as $total ) {
	pdf_check( 'verified' === PdfVerification::compare( str_replace( '119 €', $total, $whole ), '1/TEST', $whole_lines )[0], $total );
}
foreach ( array( '119,0 €', '119.00 €', '119,000 €', '119' ) as $invalid ) {
	pdf_check( 'pending' === PdfVerification::compare( str_replace( '119 €', $invalid, $whole ), '1/TEST', $whole_lines )[0], 'Malformed total ' . $invalid );
}
pdf_check( 'mismatch' === PdfVerification::compare( str_replace( '119 €', '119,01 €', $whole ), '1/TEST', $whole_lines )[0], 'Whole total plus one cent' );
pdf_check( 'pending' === $compare( str_replace( '100,00 €', '100 €', $text ) ), 'Strict item amount' );
$item = explode( "\n", $text )[2] . "\n";
foreach ( array(
	'Number' => array( '1 /TEST', '2 /TEST' ),
	'Cent' => array( '100,00', '100,01' ),
	'Rate' => array( '(7 %)', '(9 %)' ),
	'Room' => array( 'Zimmer 1', 'Zimmer 2' ),
	'Description' => array( 'Frühstück', 'Abendessen' ),
	'Missing' => array( $item, '' ),
	'Extra' => array( $item, $item . $item ),
	'Tax summary' => array( 'USt. 7 % 7,00', 'USt. 7 % 7,01' ),
	'Total' => array( '118,90', '118,91' ),
) as $test => $values ) {
	pdf_check( 'mismatch' === $compare( str_replace( $values[0], $values[1], $text ) ), $test );
}
pdf_check( 'pending' === $compare( str_replace( 'Beschreibung', 'Description', $text ) ), 'Unknown layout' );
pdf_check( 'pending' === $compare( str_replace( '100,00', '?', $text ) ), 'Unreadable amount' );

// Read the local reference documents before shadowing the tables for write tests.
global $wpdb;
$refs = Documents::find( array( 'document_type' => 'invoice' ) );
pdf_check( count( $refs ) >= 4, 'Reference count' );
foreach ( $refs as $ref ) {
	$positions = DocumentLines::read( $ref['id'] );
	$result = PdfVerification::verify( $ref, $positions );
	pdf_check( 'verified' === $result[0], 'Original PDF' );
	pdf_check( 3 === count( $result[2] ), 'Original dates' );
}
$bad = $ref;
$bad['file_hash'] = str_repeat( '0', 64 );
pdf_check( 'pending' === PdfVerification::verify( $bad, $positions )[0], 'Integrity failure' );

Database::install_lines( true );
Database::install_documents( true );
try {
	$verify = new \ReflectionMethod( Documents::class, 'verify_positions' );
	foreach ( array( 'rollback', 'mismatch', 'verified' ) as $case ) {
		$doc = array(
			'document_key' => hash( 'sha256', $case ), 'booking_id' => 1,
			'document_type' => 'invoice', 'invoice_number' => 'mismatch' === $case ? 'TEST' : $ref['invoice_number'],
			'storage_reference' => $ref['storage_reference'], 'file_hash' => $ref['file_hash'],
			'file_size' => $ref['file_size'], 'archived_at' => gmdate( 'Y-m-d H:i:s' ),
			'status' => 'archived', 'details' => '{}',
		);
		pdf_check( 1 === $wpdb->insert( Database::documents(), $doc ), 'Temporary document' );
		$doc['id'] = (int) $wpdb->insert_id;
		DocumentLines::save( $doc, $positions );
		if ( 'rollback' === $case ) {
			$wpdb->update( Database::lines(), array( 'source' => 'test' ), array( 'document_id' => $doc['id'], 'line_number' => 1 ) );
		}
		try {
			$verify->invoke( null, $doc );
			pdf_check( 'rollback' !== $case, 'Commit' );
		} catch ( \RuntimeException $error ) {
			if ( 'rollback' !== $case || 'Positionsstatus nicht vollständig gespeichert.' !== $error->getMessage() ) {
				throw $error;
			}
		}
		$saved = Documents::find( array( 'id' => $doc['id'] ) )[0];
		$read = DocumentLines::read( $doc['id'] );
		if ( 'rollback' === $case ) {
			pdf_check( '{}' === $saved['details'] && null === $saved['gross_minor'] && array( 'pending' ) === array_unique( array_column( $read, 'verification_status' ) ), 'Rollback' );
		} elseif ( 'mismatch' === $case ) {
			pdf_check( 'Abweichung' === DocumentLines::status( $saved, $read ) && null === $saved['gross_minor'], 'No confirmation' );
		} else {
			pdf_check( 'Original geprüft' === DocumentLines::status( $saved, $read ) && 'steuer2027' === $read[0]['source'], 'Confirmed snapshot' );
			foreach ( $result[2] as $key => $date ) {
				pdf_check( $date === substr( $saved[ $key ], 0, 10 ), 'Stored ' . $key );
			}
		}
	}
} finally {
	$wpdb->query( 'DROP TEMPORARY TABLE ' . Database::lines() );
	$wpdb->query( 'DROP TEMPORARY TABLE ' . Database::documents() );
}
