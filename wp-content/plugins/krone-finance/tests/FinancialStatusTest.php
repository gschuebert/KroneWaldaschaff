<?php
namespace Krone\Finance;

if ( 'cli' !== PHP_SAPI || defined( 'ABSPATH' ) ) {
	exit;
}
define( 'ABSPATH', dirname( __DIR__ ) );
require_once __DIR__ . '/../includes/FinancialStatus.php';

function status_check( bool $ok, string $test ): void {
	if ( ! $ok ) {
		throw new \RuntimeException( $test );
	}
	echo $test . " OK\n";
}

$original = array( 'id' => 1, 'document_type' => 'invoice', 'gross_minor' => '16000', 'currency' => 'EUR' );
$docs = array( array( 'id' => 2, 'document_type' => 'correction' ), $original );
$finance = array( 'due' => 32000, 'balance' => 0 );
$status = FinancialStatus::summary( $finance, $docs, 32000, false, false );
status_check( ! $status['hints'] && 16000 === $status['changes'] && 0 === $status['difference'], 'Balanced chain' );
$status = FinancialStatus::summary( $finance, $docs, 0, false, false );
status_check( -16000 === $status['changes'] && 32000 === $status['difference'] && 1 === count( $status['hints'] ), 'Full correction with payment settled' );
foreach ( array( null, array(), array( $original, $original ), array( $docs[0] ) ) as $index => $missing ) {
	$status = FinancialStatus::summary( $finance, $missing, null, false, false );
	status_check( $status['hints'] && null === $status['invoice'] && null === $status['difference'], "Unclear documents $index" );
}
status_check( null === FinancialStatus::invoice( array( $original ), array( 1 => 'Abweichung' ), 'EUR' ), 'Invalid archive' );
status_check( null === FinancialStatus::invoice( array( $original ), array( 1 => 'Original geprüft' ), 'USD' ), 'Wrong currency' );
foreach ( array( 1000 => 'Rückerstattung', -1000 => 'Nachzahlung' ) as $balance => $hint ) {
	$finance['balance'] = $balance;
	$status = FinancialStatus::summary( $finance, $docs, 33000, false, false );
	status_check( -1000 === $status['difference'] && str_contains( $status['hints'][0], 'Rechnungskorrektur' ) &&
		str_contains( $status['hints'][1], $hint ), "Independent payment hint $balance" );
}
$finance['balance'] = 1000;
$status = FinancialStatus::summary( $finance, $docs, 32000, false, true );
status_check( array( 'Offene Erstattung prüfen.' ) === $status['hints'], 'Pending operation' );
$status = FinancialStatus::summary( $finance, $docs, 32000, true, false );
status_check( array( 'Zahlungsstand und Zuordnung prüfen.' ) === $status['hints'], 'Journal review' );
$finance = array( 'total' => 33000, 'due' => 8000, 'balance' => 0 );
$status = FinancialStatus::summary( $finance, $docs, 8000, false, false );
status_check( ! $status['hints'] && 0 === $status['difference'], 'Cancellation fee' );
$finance['due'] = null;
$finance['balance'] = null;
$status = FinancialStatus::summary( $finance, $docs, 8000, false, false );
status_check( null === $status['difference'] && $status['hints'], 'Unknown amount due' );

$finance = array( 'due' => 32000, 'balance' => 0 );
$status = FinancialStatus::summary( $finance, $docs, 32000, false, false );
status_check( ! $status['actions'], 'No action when settled' );
$status = FinancialStatus::summary( $finance, $docs, 0, false, false );
status_check( array( 'followup' ) === $status['actions'] && 1 === $status['root']['id'], 'Fully corrected invoice offers replacement' );
$cancelled = FinancialStatus::summary( $finance, array( array( 'document_type' => 'cancellation' ), $original ), 0, false, false );
status_check( array( 'chain' ) === $cancelled['actions'] && 1 === $cancelled['root']['id'], 'Cancellation opens chain only' );
$status = FinancialStatus::summary( $finance, array( $original, $original ), null, false, false );
status_check( array( 'compare' ) === $status['actions'] && null === $status['root'], 'Compare ambiguous originals' );
$status = FinancialStatus::summary( $finance, array(), null, false, false );
status_check( ! $status['actions'] && str_contains( $status['hints'][0], 'Rechnung erstellen' ), 'Native invoice guidance only' );
foreach ( array( -1000 => 'payment', 1000 => 'refund' ) as $balance => $action ) {
	$finance['balance'] = $balance;
	$status = FinancialStatus::summary( $finance, $docs, 32000 + $balance, false, false );
	status_check( array( 'correction', $action ) === $status['actions'], "Separate links for correction and $action" );
	$status = FinancialStatus::summary( $finance, null, null, false, false );
	status_check( array( 1 => $action ) === $status['actions'], "Action stays with $action hint" );
}
status_check( ! FinancialStatus::summary( $finance, $docs, 32000, true, false )['actions'], 'No refund action during review' );
status_check( ! FinancialStatus::summary( $finance, $docs, 32000, false, true )['actions'], 'No new refund while pending' );

$other = array( 'id' => 3 ) + $original;
$versions = array( $other, $original );
$checks = array( 1 => 'Original geprüft', 3 => 'Original geprüft' );
status_check( $versions === FinancialStatus::effective( $versions, $checks, null ), 'No automatic selection' );
status_check( $versions === FinancialStatus::effective( $versions, $checks, 99 ), 'Unknown selection ignored' );
status_check( $versions === FinancialStatus::effective( $versions, array(), 3 ), 'Unverified documents remain unresolved' );
$chosen = FinancialStatus::effective( $versions, $checks, 3 );
status_check( array( $other ) === $chosen, 'Only selected original included' );
$settled = FinancialStatus::summary( array( 'due' => 16000, 'balance' => 0 ), $chosen, 16000, false, false );
status_check( ! $settled['hints'] && 3 === $settled['root']['id'], 'Selected document settles balance' );
$versions[] = array( 'document_type' => 'correction', 'original_document_id' => 1 );
status_check( $versions === FinancialStatus::effective( $versions, $checks, 3 ), 'Cannot omit another correction' );
status_check( 2 === count( FinancialStatus::effective( $versions, $checks, 1 ) ), 'Preserve selected chain' );

$chain = array(
	array( 'id' => 4, 'document_type' => 'cancellation', 'original_document_id' => 1, 'booking_id' => 9, 'currency' => 'EUR' ),
	$original,
);
$fee_doc = array(
	'id' => 5, 'document_type' => 'fee', 'original_document_id' => 1, 'previous_document_id' => 4,
	'booking_id' => 9, 'currency' => 'EUR', 'status' => 'archived', 'gross_minor' => '8000',
	'details' => '{"fee":{"booking":9,"tax":"damages","total":8000}}',
);
$checks = array( 5 => 'Gebührenbeleg archiviert' );
$finance = array( 'due' => 8000, 'balance' => 0 );
$missing = FinancialStatus::summary( $finance, $chain, 0, false, false, FinancialStatus::fee( $chain, $checks, $chain ) );
status_check( 8000 === $missing['difference'] && array( 'fee' ) === $missing['actions'] && 4 === $missing['cancellation'], 'Missing fee links to cancellation' );
$amount = FinancialStatus::fee( array( $fee_doc ), $checks, $chain );
$open = FinancialStatus::summary( array( 'due' => 8000, 'balance' => 25000 ), $chain, 0, false, false, $amount );
status_check( 0 === $open['difference'] && array( 'refund' ) === $open['actions'], 'Fee does not settle outstanding refund' );
$different = FinancialStatus::summary( array( 'due' => 7500, 'balance' => 0 ), $chain, 0, false, false, $amount );
status_check( -500 === $different['difference'] && $different['hints'] && ! $different['actions'], 'Fee mismatch needs review without correction' );
foreach ( array( 'currency' => 'USD', 'original_document_id' => 8, 'previous_document_id' => 7,
	'booking_id' => 2, 'gross_minor' => 123, 'status' => 'review', 'details' => '{}' ) as $field => $value ) {
	status_check( null === FinancialStatus::fee( array( array( $field => $value ) + $fee_doc ), $checks, $chain ), "Invalid fee $field" );
}
status_check( null === FinancialStatus::fee( array( $fee_doc, $fee_doc ), $checks, $chain ), 'Duplicate fees unresolved' );
$broken = FinancialStatus::fee( array( $fee_doc ), array( 5 => 'Abweichung' ), $chain );
$status = FinancialStatus::summary( $finance, $chain, 0, false, false, $broken );
status_check( null === $status['difference'] && $status['hints'] && ! $status['actions'], 'Broken fee cannot settle or trigger another issue' );
