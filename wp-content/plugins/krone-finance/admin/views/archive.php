<?php
namespace Krone\Finance;
defined( 'ABSPATH' ) || exit;
?>
<div class="wrap krone-finance">
<h1>Dokumentenarchiv</h1>
<p>Der Zeitraum bezieht sich auf die Archivierung (UTC). Altbestand ohne Zuordnung ist kein Rechnungsnachweis.</p>
<form method="get" class="kf-filters">
<input type="hidden" name="page" value="krone-finance-archive">
<?php foreach ( $fields as $key => $label ) : ?>
<label><?php echo esc_html( $label ); ?><br>
<?php if ( 'document_type' === $key ) : ?>
<select name="document_type"><option value="">Alle</option>
<?php foreach ( array( 'invoice' => 'Buchungsrechnung', 'legacy' => 'Ungeklärter Altbestand' ) as $value => $title ) : ?>
<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $filters[ $key ], $value ); ?>><?php echo esc_html( $title ); ?></option>
<?php endforeach; ?>
</select>
<?php else : ?>
<input name="<?php echo esc_attr( $key ); ?>" type="<?php echo in_array( $key, array( 'from', 'to' ), true ) ? 'date' : 'text'; ?>" value="<?php echo esc_attr( $filters[ $key ] ); ?>">
<?php endif; ?>
</label>
<?php endforeach; ?>
<button class="button button-primary">Filtern</button>
<a class="button" href="<?php echo esc_url( $base ); ?>">Zurücksetzen</a>
</form>
<table class="widefat striped">
<thead><tr><th>Archiv-ID</th><th>Rechnung</th><th>Buchung</th><th>Kunden-ID</th><th>Quelle</th><th>Archiviert (UTC)</th><th>SHA-256-Abgleich</th><th>PDF</th></tr></thead>
<tbody>
<?php foreach ( array_slice( $docs, 0, 25 ) as $doc ) :
	$valid = self::intact( $doc );
	$lines = array();
	$status = self::line_status( $doc, $valid, $lines );
	?>
<tr><td><a href="<?php echo esc_url( add_query_arg( 'document', $doc['id'], $base ) ); ?>">#<?php echo (int) $doc['id']; ?></a></td>
<td><?php echo esc_html( $doc['invoice_number'] ?? 'Ungeklärter Altbestand' ); ?>
	<br><small><?php echo esc_html( $status ); ?></small>
	<?php if ( 'review' === $doc['status'] ) : ?><strong>Geänderte Fassung prüfen</strong><?php endif; ?></td>
<td><?php echo esc_html( $doc['booking_id'] ?? '—' ); ?></td>
<td><?php echo esc_html( $doc['customer_id'] ?? '—' ); ?></td>
<td><?php echo esc_html( $doc['booking_source'] ?: '—' ); ?></td>
<td><?php echo esc_html( $doc['archived_at'] ); ?></td>
<td><?php echo $valid ? 'Übereinstimmung' : '<strong class="kf-note">Prüfung fehlgeschlagen</strong>'; ?></td>
<td><?php if ( $valid ) { self::download_link( (int) $doc['id'] ); } ?></td></tr>
<?php endforeach; ?>
</tbody></table>
<?php
if ( ! $docs ) {
	echo '<p>Keine Dokumente gefunden.</p>';
}
foreach ( array( -1 => 'Zurück', 1 => 'Weiter' ) as $step => $label ) {
	if ( $page + $step > 0 && ( $step < 0 || count( $docs ) > 25 ) ) {
		echo '<a class="button" href="' . esc_url( add_query_arg( array_map( 'rawurlencode', $filters ) + array( 'paged' => $page + $step ), $base ) ) . '">' . esc_html( $label ) . '</a> ';
	}
}
?>
</div>
