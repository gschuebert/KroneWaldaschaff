<?php
namespace Krone\Finance;
defined( 'ABSPATH' ) || exit;
$f = $row['finance'];
$currency = (string) $row['currency'];
?>
<div class="krone-finance">
<strong><?php echo esc_html( $f['status'] ); ?></strong>
<p class="kf-note"><?php echo esc_html( implode( ' · ', $f['issues'] ) ); ?></p>
<table class="widefat striped"><tbody>
<?php foreach ( array(
	'original' => 'Ursprünglicher Wert',
	'total'    => 'Aktueller Buchungswert',
	'due'      => 'Zahlbarer Betrag',
	'recorded' => 'Bezahlt laut VikBooking',
	'returned' => 'Erstattung laut VikBooking',
	'paid'     => 'Referenzierte Zahlungseingänge',
	'refund'   => 'Erstattungen laut Historie',
	'net'      => 'Netto laut Historie',
	'balance'  => 'Saldo',
) as $key => $label ) : ?>
<tr><td><?php echo esc_html( $label ); ?></td><td class="kf-amount"><?php echo esc_html( self::money( $f[ $key ], $currency ) ); ?></td></tr>
<?php endforeach; ?>
</tbody></table>
<p>Quelle: <?php echo esc_html( $row['channel'] ?: ( $row['idorderota'] ? 'OTA' : 'Ohne Kanal' ) ); ?><br>
Zahlungsart: <?php echo esc_html( $row['idpayment'] ?: 'Nicht hinterlegt' ); ?><br>
Rechnungseinträge: <?php echo esc_html( implode( ', ', $row['invoices'] ) ?: 'Keine' ); ?></p>
<details><summary>Historie im Zeitverlauf</summary>
<?php foreach ( $f['timeline'] as list( $date, $type, $amount, $value ) ) : ?>
<p><?php echo esc_html( $date . ' · ' . $type . ' · Buchungswert ' . self::money( $value, $currency ) . ( null !== $amount ? ' · Vorgang ' . self::money( $amount, $currency ) : '' ) ); ?></p>
<?php endforeach; ?>
</details>
<small>Lokaler Datenstand. Keine Bestätigung durch den Zahlungsanbieter.</small>
<details><summary>Dokumentenarchiv</summary>
<?php
if ( ! $docs ) {
	echo null === $docs ? 'Archiv nicht verfügbar.' : 'Keine zugeordneten Dokumente.';
}
foreach ( (array) $docs as $doc ) {
	$url = admin_url( 'admin.php?page=krone-finance-archive&document=' . (int) $doc['id'] );
	echo '<p><a href="' . esc_url( $url ) . '">' . esc_html( 'Rechnung ' . $doc['invoice_number'] . ' · Archiv #' . $doc['id'] ) . '</a></p>';
	$lines = array();
	$status = self::line_status( $doc, self::intact( $doc ), $lines );
	echo '<p>' . esc_html( $status );
	if ( 'Original geprüft' === $status ) {
		echo '<br>' . esc_html( 'Historisch brutto ' . self::money( (int) $doc['gross_minor'], $doc['currency'] ) . ' · USt. ' . self::money( (int) $doc['tax_minor'], $doc['currency'] ) );
	}
	echo '</p>';
}
?>
</details>
<details><summary>Finanzjournal</summary>
<?php
if ( ! $entries ) {
	echo null === $entries ? 'Journal nicht verfügbar.' : 'Noch keine Einträge.';
}
foreach ( (array) $entries as $entry ) {
	echo '<div class="kf-event">';
	self::event( $entry );
	echo '</div>';
}
?>
</details>
</div>
