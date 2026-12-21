<?php
namespace Krone\Finance;

if ( PHP_SAPI !== 'cli' ) {
	exit;
}

require __DIR__ . '/vendor/autoload.php';

// Run from the local WordPress root. STDIN contains one JSON row per archived
// position (document fields plus line_number, room_number, description,
// tax_rate, net_minor, tax_minor and gross_minor), ordered by document and line.
function check_pdf( bool $ok, string $field ): void {
	if ( ! $ok ) {
		throw new \RuntimeException( $field );
	}
}

function pdf_amount( int $cents ): string {
	return sprintf( '%d,%02d €', intdiv( $cents, 100 ), $cents % 100 );
}

function pdf_rate( int $rate ): string {
	return rtrim( rtrim( sprintf( '%d,%03d', intdiv( $rate, 1000 ), $rate % 1000 ), '0' ), ',' ) . ' %';
}

function check_invoice( array $rows ): void {
	$doc = $rows[0];
	$ref = $doc['storage_reference'];
	check_pdf( (bool) preg_match( '~^assigned/\d{4}/\d{2}/[a-f0-9-]{36}/original\.pdf$~D', $ref ), 'Archivpfad' );
	$pdf = file_get_contents( dirname( __DIR__, 6 ) . '/krone-finance-archive/' . $ref );
	check_pdf( $pdf && strlen( $pdf ) === (int) $doc['file_size'] && hash_equals( $doc['file_hash'], hash( 'sha256', $pdf ) ), 'Archivintegrität' );
	$text = ( new \Smalot\PdfParser\Parser() )->parseContent( $pdf )->getText();
	$actual = array();
	foreach ( preg_split( '/\R/u', $text ) as $line ) {
		$line = trim( preg_replace( '/\h+/u', ' ', $line ) );
		if ( preg_match( '/^(Rechnungsnummer |Zimmer \d+ · |USt\. |Gesamt |Steuern |Gesamtsumme )/u', $line ) ) {
			$actual[] = str_starts_with( $line, 'Rechnungsnummer ' ) ? str_replace( ' /', '/', $line ) : $line;
		}
	}
	$expected = array( 'Rechnungsnummer ' . $doc['invoice_number'] );
	$groups = array();
	$totals = array( 'net' => 0, 'tax' => 0, 'gross' => 0 );
	foreach ( $rows as $index => $row ) {
		check_pdf( (int) $row['line_number'] === $index + 1 && 'EUR' === $row['currency'], 'Positionsfolge/Währung' );
		$rate = (int) $row['tax_rate'];
		$item = 'Zimmer ' . $row['room_number'] . ' · ' . $row['description'] . ' (' . pdf_rate( $rate ) . ')';
		foreach ( $totals as $key => $sum ) {
			$value = (int) $row[ $key . '_minor' ];
			$totals[ $key ] += $value;
			$item .= ' ' . pdf_amount( $value );
		}
		$expected[] = $item;
		$groups[ $rate ] = ( $groups[ $rate ] ?? 0 ) + (int) $row['tax_minor'];
	}
	foreach ( $groups as $rate => $tax ) {
		$expected[] = 'USt. ' . pdf_rate( $rate ) . ' ' . pdf_amount( $tax );
	}
	foreach ( array( 'net' => 'Gesamt', 'tax' => 'Steuern', 'gross' => 'Gesamtsumme' ) as $key => $label ) {
		check_pdf( (string) $totals[ $key ] === (string) $doc[ 'doc_' . $key ], 'Dokumentensumme' );
		$expected[] = $label . ' ' . pdf_amount( $totals[ $key ] );
	}
	check_pdf( count( $actual ) === count( $expected ), 'Zeilenanzahl' );
	foreach ( $expected as $index => $line ) {
		check_pdf( $line === $actual[ $index ], 'Abweichung Prüfzeile ' . ( $index + 1 ) );
	}
}

$documents = array();
while ( false !== ( $input = fgets( STDIN ) ) ) {
	$row = json_decode( $input, true, 512, JSON_THROW_ON_ERROR );
	$documents[ $row['document_id'] ][] = $row;
}
check_pdf( count( $documents ) === 2, 'Referenzbestand' );
foreach ( array_values( $documents ) as $index => $rows ) {
	if ( function_exists( 'memory_reset_peak_usage' ) ) {
		memory_reset_peak_usage();
	}
	$start = hrtime( true );
	try {
		check_invoice( $rows );
	} catch ( \Throwable $error ) {
		fwrite( STDERR, 'PDF ' . ( $index + 1 ) . ': ' . ( $error instanceof \RuntimeException ? $error->getMessage() : get_class( $error ) . ' ' . basename( $error->getFile() ) . ':' . $error->getLine() ) . PHP_EOL );
		exit( 1 );
	}
	printf( "PDF %d OK, %d Positionen, %.2f ms, PHP peak %.2f MiB\n", $index + 1, count( $rows ), ( hrtime( true ) - $start ) / 1e6, memory_get_peak_usage() / 1048576 );
}
