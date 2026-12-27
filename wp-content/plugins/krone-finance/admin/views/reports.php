<?php
namespace Krone\Finance;

defined( 'ABSPATH' ) || exit;

$periods = array( 'year' => 'Gesamtes Jahr', 'custom' => 'Eigener Zeitraum' );
for ( $i = 1; $i <= 4; $i++ ) {
	$periods[ 'q' . $i ] = $i . '. Quartal';
}
for ( $i = 1; $i <= 12; $i++ ) {
	$periods[ 'm' . $i ] = $GLOBALS['wp_locale']->get_month( $i );
}
$link = static function ( array $row ): void {
	$url = add_query_arg( 'document', (int) $row['id'], admin_url( 'admin.php?page=krone-finance-archive' ) );
	echo '<a href="' . esc_url( $url ) . '">' . esc_html( trim( $row['invoice_number'] . ' #' . $row['id'] ) ) . '</a>';
};
$amounts = static function ( array $values, string $currency ): void {
	foreach ( array( 'net', 'tax', 'gross' ) as $field ) {
		echo '<td style="text-align:right">' . esc_html( self::money( (int) ( $values[ $field ] ?? $values[ $field . '_minor' ] ), $currency ) ) . '</td>';
	}
};
$columns = static function (): void {
	foreach ( array( 'Netto', 'Steuer', 'Brutto' ) as $heading ) {
		echo '<th scope="col" style="text-align:right">' . esc_html( $heading ) . '</th>';
	}
};
?>
<div class="wrap krone-finance">
<h1>Finanzberichte</h1>
<p>Der Zeitraum gilt für das Rechnungsdatum und für den Zeitpunkt der Zahlung oder Erstattung im Finanzjournal. Korrekturen und Stornos zählen mit ihrem Vorzeichen.</p>
<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
	<input type="hidden" name="page" value="krone-finance-reports">
	<label>Zeitraum
		<select name="period">
		<?php foreach ( $periods as $value => $title ) : ?>
			<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $filters['period'], $value ); ?>><?php echo esc_html( $title ); ?></option>
		<?php endforeach; ?>
		</select>
	</label>
	<label>Jahr <input type="number" name="year" min="1000" max="9999" value="<?php echo esc_attr( $filters['year'] ); ?>"></label>
	<label>Eigener Zeitraum von <input type="date" name="from" value="<?php echo esc_attr( $filters['from'] ); ?>"></label>
	<label>bis <input type="date" name="to" value="<?php echo esc_attr( $filters['to'] ); ?>"></label>
	<button type="submit" class="button button-primary">Bericht anzeigen</button>
</form>
<?php if ( isset( $error ) ) : ?>
	<p role="alert"><?php echo esc_html( $error ); ?></p>
<?php else : ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:12px">
		<input type="hidden" name="action" value="krone_finance_export">
		<input type="hidden" name="from" value="<?php echo esc_attr( $from ); ?>">
		<input type="hidden" name="to" value="<?php echo esc_attr( $to ); ?>">
		<?php wp_nonce_field( 'kf_export' ); ?>
		<?php foreach ( array( 'csv' => 'CSV für Excel', 'pdf' => 'PDF-Bericht', 'zip' => 'Archivbelege (ZIP)', 'json' => 'JSON-Daten' ) as $format => $label ) : ?>
			<button class="button" type="submit" name="format" value="<?php echo esc_attr( $format ); ?>" <?php disabled( 'zip' === $format && ! $report['rows'] ); ?>><?php echo esc_html( $label ); ?></button>
		<?php endforeach; ?>
		<p class="description">Der Export lädt die Daten für den angezeigten Zeitraum neu. Nach einer Filteränderung zuerst „Bericht anzeigen“ wählen. Das ZIP enthält nur berücksichtigte Belege.</p>
	</form>
	<p><a href="#kf-payments">Zahlungen im Zeitraum</a> · <a href="#kf-balances">Aktueller Buchungsabgleich</a></p>
	<h2><?php echo esc_html( implode( ' bis ', array_map( static fn( $day ) => ( new \DateTimeImmutable( $day ) )->format( 'd.m.Y' ), array( $from, $to ) ) ) ); ?></h2>
	<p><?php echo count( $report['rows'] ); ?> Belege berücksichtigt · <?php echo count( $report['excluded'] ); ?> ausgeschlossen · <?php echo count( $report['undated'] ); ?> ohne Rechnungsdatum im gesamten Archiv</p>
	<?php if ( ! $report['rows'] ) : ?>
		<p>Für diesen Zeitraum liegen keine auswertbaren Belege vor.</p>
	<?php endif; ?>
	<?php foreach ( $report['currencies'] as $currency => $group ) : ?>
		<?php ksort( $group['rates'], SORT_NUMERIC ); ?>
		<?php foreach ( array( 'types' => 'Finanzübersicht', 'rates' => 'Umsatzsteuer nach Steuersatz', 'services' => 'Leistungsarten' ) as $section => $heading ) : ?>
			<h3><?php echo esc_html( $heading . ' · ' . $currency ); ?></h3>
			<table class="widefat striped">
			<thead><tr><th scope="col"><?php echo esc_html( array( 'types' => 'Dokumentart', 'rates' => 'Steuersatz', 'services' => 'Leistung' )[ $section ] ); ?></th><?php $columns(); ?></tr></thead>
			<tbody>
			<?php foreach ( $group[ $section ] as $key => $values ) : ?>
				<?php
				$label = match ( $section ) {
					'types' => Documents::TYPES[ $key ],
					'rates' => rtrim( rtrim( number_format( $key / 1000, 3, ',', '' ), '0' ), ',' ) . ' %',
					'services' => $key,
				};
				?>
				<tr><th scope="row"><?php echo esc_html( $label ); ?></th><?php $amounts( $values, $currency ); ?></tr>
			<?php endforeach; ?>
			</tbody>
			<tfoot><tr><th scope="row"><strong>Gesamt</strong></th><?php $amounts( $group['total'], $currency ); ?></tr></tfoot>
			</table>
		<?php endforeach; ?>
	<?php endforeach; ?>
	<h2 id="kf-payments">Zahlungen im Zeitraum</h2>
	<p>Lokales Finanzjournal · Keine Live-Abfrage beim Zahlungsanbieter. Ungeklärte Vorgänge und wiederholte Zahlungsreferenzen sind aus den Summen ausgeschlossen.</p>
	<?php if ( $report['payments']['totals'] ) : ?>
		<table class="widefat striped">
		<thead><tr><th>Währung</th><th>Erstzahlungen</th><th>Nachzahlungen</th><th>Eingänge gesamt</th><th>Erstattungen</th><th>Nettozahlungsstand im Zeitraum</th></tr></thead>
		<tbody>
		<?php foreach ( $report['payments']['totals'] as $currency => $sums ) : ?>
			<?php $received = $sums['P0'] + $sums['PN']; ?>
			<tr><th scope="row"><?php echo esc_html( $currency ); ?></th>
			<?php foreach ( array( $sums['P0'], $sums['PN'], $received, -$sums['RF'], $received - $sums['RF'] ) as $amount ) : ?>
				<td><?php echo esc_html( self::money( $amount, $currency ) ); ?></td>
			<?php endforeach; ?>
			</tr>
		<?php endforeach; ?>
		</tbody></table>
	<?php else : ?>
		<p>Keine eindeutig zugeordneten Zahlungen oder Erstattungen im Zeitraum.</p>
	<?php endif; ?>
	<?php foreach ( array( true => 'Nicht eingerechnete Vorgänge', false => 'Berücksichtigte Zahlungen und Erstattungen' ) as $excluded => $heading ) : ?>
		<?php $entries = array_filter( $report['payments']['entries'], static fn( $entry ) => (bool) $excluded === ( '' !== $entry['reason'] ) ); ?>
		<?php if ( ! $entries ) { continue; } ?>
		<details <?php echo $excluded ? 'open' : ''; ?>>
			<summary><strong><?php echo esc_html( $heading ); ?> (<?php echo count( $entries ); ?>)</strong></summary>
			<table class="widefat striped">
			<thead><tr><th>Journal</th><th>Zeitpunkt</th><th>Buchung</th><th>Vorgang</th><th>Betrag</th><?php if ( $excluded ) : ?><th>Hinweis</th><?php endif; ?></tr></thead>
			<tbody>
			<?php foreach ( $entries as $entry ) : ?>
				<tr><td>#<?php echo (int) $entry['id']; ?></td>
				<td><?php echo esc_html( $entry['occurred_at'] ); ?></td>
				<td><a href="<?php echo esc_url( self::booking_url( (int) $entry['booking_id'] ) ); ?>"><?php echo (int) $entry['booking_id']; ?></a></td>
				<td><?php echo esc_html( Events::TYPES[ $entry['event_type'] ] ); ?></td>
				<td><?php echo esc_html( self::money( null === $entry['amount_minor'] ? null : (int) $entry['amount_minor'], (string) $entry['currency'] ) ); ?></td>
				<?php if ( $excluded ) : ?><td><?php echo esc_html( $entry['reason'] ); ?></td><?php endif; ?></tr>
			<?php endforeach; ?>
			</tbody></table>
		</details>
	<?php endforeach; ?>
	<h2 id="kf-balances">Aktueller Buchungsabgleich · alle Zeiträume</h2>
	<p>Der Abgleich berücksichtigt alle Buchungen unabhängig vom Datumsfilter. Für die Rechnungsdifferenz werden Rechnungswert und Gebühr laut Beleg vom zahlbaren Betrag abgezogen. Eine positive Zahlungsdifferenz bedeutet Überzahlung, eine negative bedeutet Nachzahlungsbedarf.</p>
	<?php foreach ( $report['open'] as $currency => $open ) : ?>
		<p><strong>Offene Forderungen <?php echo esc_html( self::money( $open['due'], $currency ) ); ?> · Offene Erstattungen <?php echo esc_html( self::money( $open['refund'], $currency ) ); ?></strong></p>
	<?php endforeach; ?>
	<p>Ein Strich kennzeichnet einen ungeklärten Betrag. Ungeklärte Zahlungsdifferenzen und laufende Erstattungen sind aus den offenen Summen ausgenommen.</p>
	<div style="overflow-x:auto">
	<table class="widefat striped">
	<thead><tr><th>Buchung</th><th>Buchungswert</th><th>Zahlbar</th><th>Rechnungswert</th><th>Gebühr laut Beleg</th><th>Zahlungsstand</th><th>Rechnungsdifferenz</th><th>Zahlungsdifferenz</th><th>Status</th></tr></thead>
	<tbody>
	<?php foreach ( $report['balances'] as $booking => $balance ) : ?>
		<tr><th scope="row"><a href="<?php echo esc_url( self::booking_url( (int) $booking ) ); ?>"><?php echo (int) $booking; ?></a></th>
		<?php foreach ( array( 'total', 'due', 'invoice', 'fee', 'net', 'difference', 'open' ) as $field ) : ?>
			<td style="text-align:right;white-space:nowrap"><?php echo esc_html( self::money( $balance[ $field ], $balance['currency'] ) ); ?></td>
		<?php endforeach; ?>
		<td><?php if ( $balance['hints'] ) : ?><strong>Prüfen</strong><br><?php echo esc_html( implode( ' ', $balance['hints'] ) ); ?><?php elseif ( $balance['notices'] ) : ?>Hinweis<br><?php echo esc_html( implode( ' ', $balance['notices'] ) ); ?><?php else : ?>Ausgeglichen<?php endif; ?></td></tr>
	<?php endforeach; ?>
	</tbody></table>
	</div>
	<?php if ( $report['rows'] ) : ?>
		<h2>Berücksichtigte Belege</h2>
		<table class="widefat striped">
		<thead><tr><th>Rechnungsdatum</th><th>Beleg im Archiv</th><th>Dokumentart</th><th>Buchung</th><?php $columns(); ?></tr></thead>
		<tbody>
		<?php foreach ( $report['rows'] as $row ) : ?>
			<tr>
				<td><?php echo esc_html( ( new \DateTimeImmutable( $row['issued_at'] ) )->format( 'd.m.Y' ) ); ?></td>
				<td><?php $link( $row ); ?></td>
				<td><?php echo esc_html( Documents::TYPES[ $row['document_type'] ] ); ?></td>
				<td><?php echo (int) $row['booking_id']; ?></td>
				<?php $amounts( $row, $row['currency'] ); ?>
			</tr>
		<?php endforeach; ?>
		</tbody></table>
	<?php endif; ?>
	<?php if ( $report['excluded'] ) : ?>
		<h2>Ausgeschlossene Belege im Zeitraum</h2>
		<?php foreach ( $report['excluded'] as $row ) : ?>
			<p><?php $link( $row ); ?> · <?php echo esc_html( $row['reason'] ); ?></p>
		<?php endforeach; ?>
	<?php endif; ?>
	<?php if ( $report['undated'] ) : ?>
		<details style="margin-top:1em">
			<summary>Ohne Rechnungsdatum im gesamten Archiv · in keiner Summe enthalten</summary>
			<ul>
			<?php foreach ( $report['undated'] as $row ) : ?>
				<li><?php $link( $row ); ?></li>
			<?php endforeach; ?>
			</ul>
		</details>
	<?php endif; ?>
<?php endif; ?>
</div>
