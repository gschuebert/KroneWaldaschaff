<?php
namespace Krone\Finance;

if ( 'cli' !== PHP_SAPI || ! defined( 'ABSPATH' ) || 'local' !== wp_get_environment_type() ) {
	exit( 1 );
}
require_once __DIR__ . '/../vendor/autoload.php';

$check = static function ( bool $condition, string $test ): void {
	if ( ! $condition ) {
		throw new \RuntimeException( $test );
	}
	echo $test . " OK\n";
};

// Read-only against a local test archive. Use the latest available invoice month.
global $wpdb;
$table = Database::documents();
$date = $wpdb->get_var( "SELECT MAX(issued_at) FROM $table" );
$check( ! empty( $date ), 'Local test archive' );
$month = new \DateTimeImmutable( $date );
$from = $month->format( 'Y-m-01' );
$to = $month->format( 'Y-m-t' );
$report = Reports::load( $from, $to, true );
$check( ! empty( $report['rows'] ), 'Counted documents' );
$build = static fn( $format, $data ) => ReportExport::build( $format, $data, $from, $to );

$json = $build( 'json', $report );
$data = json_decode( $json, true, 512, JSON_THROW_ON_ERROR );
$check( $from === $data['from'] && $to === $data['to'] && $data['currencies'] === $report['currencies'], 'JSON period and totals' );
$check( ! preg_match( '/"(storage_reference|details|transaction_reference|file_hash)"\s*:/', $json ), 'No internal archive fields' );
$check( $report['balances'] === $data['balances'] && $report['open'] === $data['open'], 'Current balances separate' );

$csv = $build( 'csv', $report );
$check( str_starts_with( $csv, "\xef\xbb\xbf" ), 'Excel UTF-8' );
$file = fopen( 'php://memory', 'w+b' );
fwrite( $file, $csv );
rewind( $file );
$columns = fgetcsv( $file, 0, ';', '"', '' );
$sum = array();
$counts = array();
while ( false !== ( $cells = fgetcsv( $file, 0, ';', '"', '' ) ) ) {
	if ( count( $cells ) !== count( $columns ) ) {
		throw new \RuntimeException( 'CSV field count' );
	}
	$counts[ $cells[2] ] = ( $counts[ $cells[2] ] ?? 0 ) + 1;
	foreach ( array( 9 => 'net', 10 => 'tax', 11 => 'gross', 12 => 'paid', 13 => 'refund' ) as $index => $key ) {
		if ( '' !== $cells[ $index ] ) {
			$sum[ $cells[8] ][ $key ] = ( $sum[ $cells[8] ][ $key ] ?? 0 ) + (int) str_replace( ',', '', $cells[ $index ] );
		}
	}
}
fclose( $file );
$check( count( $report['rows'] ) === $counts['Beleg'], 'CSV document count' );
$check( count( $report['excluded'] ) + count( array_filter( array_column( $report['payments']['entries'], 'reason' ) ) ) === ( $counts['Ausgeschlossen'] ?? 0 ), 'CSV exceptions' );
$fixture = $report;
$fixture['rows'][0]['invoice_number'] = '=1+2';
$check( str_contains( $build( 'csv', $fixture ), "'=1+2" ), 'CSV spreadsheet formula escaped' );

$pdf = $build( 'pdf', $report );
$text = ( new \Smalot\PdfParser\Parser() )->parseContent( $pdf )->getText();
$check( str_starts_with( $pdf, '%PDF-' ) && str_contains( $text, 'Finanzbericht' ), 'PDF readable' );
foreach ( $report['currencies'] as $currency => $group ) {
	foreach ( $group['total'] as $key => $amount ) {
		$check( $amount === $sum[ $currency ][ $key ], 'CSV ' . $key );
		$check( str_contains( $text, number_format( $amount / 100, 2, ',', '.' ) ), 'PDF ' . $key );
	}
}
foreach ( $report['payments']['totals'] as $currency => $values ) {
	$net = $values['P0'] + $values['PN'] - $values['RF'];
	$check( $net === $data['payments']['totals'][ $currency ]['net'] &&
		$net === ( $sum[ $currency ]['paid'] ?? 0 ) - ( $sum[ $currency ]['refund'] ?? 0 ) &&
		str_contains( $text, 'Saldo ' . number_format( $net / 100, 2, ',', '.' ) ), 'Payment balance across formats' );
}

$path = tempnam( sys_get_temp_dir(), 'kf-test-' );
$zip = new \ZipArchive();
try {
	file_put_contents( $path, $build( 'zip', $report ) );
	$check( true === $zip->open( $path, \ZipArchive::CHECKCONS ), 'ZIP readable' );
	try {
		$check( count( $report['rows'] ) === $zip->numFiles, 'ZIP document count' );
		foreach ( $report['rows'] as $index => $doc ) {
			$check( str_starts_with( $zip->getNameIndex( $index ), $doc['id'] . '-' ) &&
				$zip->getFromIndex( $index ) === Archive::verified( $doc ), 'ZIP original #' . $doc['id'] );
		}
	} finally {
		$zip->close();
	}
} finally {
	unlink( $path );
}
$fixture['rows'][0]['file_hash'] = str_repeat( '0', 64 );
foreach ( array( $fixture, array( 'rows' => array() ) ) as $invalid ) {
	try {
		$build( 'zip', $invalid );
	} catch ( \RuntimeException $error ) {
		$check( true, 'Invalid ZIP input rejected' );
		continue;
	}
	throw new \RuntimeException( 'Unexpected ZIP success' );
}
