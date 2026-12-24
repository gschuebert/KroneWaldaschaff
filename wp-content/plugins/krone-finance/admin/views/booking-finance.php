<?php
namespace Krone\Finance;
defined( 'ABSPATH' ) || exit;
$f = $row['finance'];
$currency = (string) $row['currency'];
?>
<div class="krone-finance">
<div class="kf-summary <?php echo $summary['hints'] ? 'kf-review' : 'kf-balanced'; ?>">
	<strong>Finanzstatus · <?php echo $summary['hints'] ? 'Handlungsbedarf' : 'Ausgeglichen'; ?></strong>
	<?php foreach ( $summary['hints'] as $index => $hint ) : ?>
	<p><?php echo esc_html( $hint ); ?></p>
	<?php if ( isset( $finance_links[ $index ] ) ) : ?>
		<a class="button kf-finance-link" href="<?php echo esc_url( $finance_links[ $index ][1] ); ?>"><?php echo esc_html( $finance_links[ $index ][0] ); ?></a>
	<?php endif; ?>
	<?php endforeach; ?>
</div>
<table class="widefat striped"><tbody>
<?php foreach ( array(
	'Aktueller Buchungswert' => $f['total'],
	'Zahlbarer Betrag'       => $f['due'],
	'Originalrechnung'       => $summary['original'],
	'Änderungen laut Belegen' => $summary['changes'],
	'Aktueller Rechnungswert' => $summary['invoice'],
	'Gebühr laut Beleg'       => $summary['fee'],
	'Zahlungseingänge'       => $f['paid'],
	'Rückerstattungen'       => $f['refund'],
	'Zahlungsstand'          => $f['net'],
	'Rechnungsdifferenz'     => $summary['difference'],
	'Zahlungsdifferenz'      => $f['balance'],
) as $label => $value ) :
	if ( 'Gebühr laut Beleg' === $label && 0 === $value && ! $summary['cancellation'] ) {
		continue;
	}
	if ( 'Zahlbarer Betrag' === $label && $f['due'] === $f['total'] ) {
		continue;
	}
	?>
<tr><td><?php echo esc_html( $label ); ?></td><td class="kf-amount"><?php echo esc_html( self::money( $value, $currency ) ); ?></td></tr>
<?php endforeach; ?>
</tbody></table>
<small>Die Rechnungsdifferenz berücksichtigt Rechnungswert und Gebührenbeleg. Positive Zahlungsdifferenz bedeutet zu viel bezahlt. Ein Strich steht für einen ungeklärten Betrag.</small>
<p class="kf-note"><?php echo esc_html( implode( ' · ', $f['issues'] ) ); ?></p>
<?php if ( $balance ) : ?>
<div id="kf-payment" class="kf-payment">
	<strong><?php echo $balance['url'] ? 'Nachzahlung erforderlich' : 'Offener Betrag'; ?> · <?php echo esc_html( self::money( $balance['amount'], $currency ) ); ?></strong>
	<?php if ( $balance['url'] ) : ?>
		<p>Der persönliche Link führt zur Buchung des Gastes. Nur an den zugehörigen Gast weitergeben.</p>
		<a class="button kf-booking-link" href="<?php echo esc_url( $balance['url'] ); ?>" target="_blank" rel="noopener noreferrer">Buchungsseite öffnen</a>
		<button type="button" class="button kf-copy-link">Buchungslink kopieren</button>
		<span class="kf-copy-status" role="status"></span>
	<?php else : ?>
		<p><?php echo esc_html( $balance['notice'] ); ?></p>
	<?php endif; ?>
</div>
<?php endif; ?>
<details><summary>Zahlungsdetails · <?php echo esc_html( $f['status'] ); ?></summary>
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
</details>
<p>Quelle: <?php echo esc_html( $row['channel'] ?: ( $row['idorderota'] ? 'OTA' : 'Ohne Kanal' ) ); ?><br>
Zahlungsart: <?php echo esc_html( $row['idpayment'] ?: 'Nicht hinterlegt' ); ?><br>
Rechnungseinträge: <?php echo esc_html( implode( ', ', $row['invoices'] ) ?: 'Keine' ); ?></p>
<details id="kf-refunds" class="kf-refunds" <?php if ( $pending || isset( $_GET['kf_refund'] ) || $refunds['need'] > 0 || $refunds['review'] || $stripe_results ) : ?>open<?php endif; ?>>
	<summary>Rückerstattungsübersicht</summary>
	<?php $notices = get_option( 'kf_notice_history_' . $id, array() ); ?>
	<?php if ( $notices ) : ?>
		<details>
			<summary>Benachrichtigungen zur Buchung · Mailpit</summary>
			<?php foreach ( array_reverse( $notices ) as $notice ) : ?>
				<p><?php echo esc_html( wp_date( 'd.m.Y H:i:s', $notice['time'] ) . ' · ' . DocumentMail::LABELS[ $notice['type'] ] . ' · ' . DocumentMail::RESULTS[ $notice['result'] ] ); ?></p>
			<?php endforeach; ?>
		</details>
	<?php endif; ?>
	<?php if ( $pending ) : ?>
	<p><strong>Offener Sandbox-Vorgang · Zahlung #<?php echo (int) $pending['payment_id']; ?> ·
		<?php echo esc_html( self::money( (int) $pending['amount_minor'], $pending['currency'] ) ); ?></strong><br>
		<?php echo $pending['refund_id'] ? 'Stripe hat bestätigt. Die lokale Verbuchung ist offen.' : 'Die Bestätigung von Stripe steht aus.'; ?>
		Bitte keine weitere Erstattung veranlassen.</p>
	<button type="submit" class="button" form="kf-refund-form" name="kf_confirm" value="reconcile">Erstattungsstatus erneut prüfen</button>
	<p>Bei bestätigtem Erfolg wird die Erstattung lokal verbucht. Es wird keine neue Erstattung angefordert.</p>
	<?php elseif ( is_string( $_GET['kf_refund'] ?? null ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['kf_refund'] ) ), 'kf_refund_posted_' . $id ) ) : ?>
	<p><strong>Sandbox-Erstattung bestätigt und verbucht.</strong></p>
	<?php elseif ( 'check' === ( $_GET['kf_refund'] ?? '' ) ) : ?>
	<p class="kf-note">Keine neue Verbuchung bestätigt. Bitte Zahlungsstand und Stripe-Abgleich prüfen.</p>
	<?php endif; ?>
	<p>Rechnerischer Erstattungsbedarf<br>
		<strong><?php echo null === $refunds['need'] ? 'Ungeklärt' : esc_html( self::money( $refunds['need'], $currency ) ); ?></strong>
	</p>
	<?php if ( $refunds['payments'] ) : ?>
	<table class="widefat striped">
		<thead><tr><th>Zahlung</th><th>Eingang</th><th>Zugeordnete Erstattung</th></tr></thead>
		<tbody>
		<?php foreach ( $refunds['payments'] as $entry_id => $payment ) : ?>
			<tr><td><?php echo esc_html( Events::TYPES[ $payment['type'] ] . ' #' . $entry_id ); ?><br>
				<small><?php echo esc_html( $payment['date'] ); ?></small></td>
				<td><?php echo esc_html( self::money( $payment['amount'], $currency ) ); ?></td>
				<td><?php echo esc_html( self::money( $payment['refund'], $currency ) ); ?></td></tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php endif; ?>
	<?php if ( $refunds['unassigned'] ) : ?>
	<p class="kf-note">Erstattung ohne eindeutige Zuordnung: <strong><?php echo esc_html( self::money( $refunds['unassigned'], $currency ) ); ?></strong></p>
	<?php endif; ?>
	<?php if ( $refunds['review'] ) : ?>
	<p class="kf-note">Bitte Buchungsstand und Zahlungszuordnung manuell prüfen.</p>
	<?php endif; ?>
	<small>Die Nummern verweisen auf das lokale Finanzjournal.</small>
	<?php if ( $stripe_payments ) : ?>
	<p><button type="submit" class="button" form="kf-stripe-check">Stripe-Sandbox abgleichen</button></p>
	<?php foreach ( $stripe_results as $entry_id => $result ) : ?>
	<p><strong>Stripe-Sandbox · #<?php echo (int) $entry_id; ?></strong><br>
		<?php if ( null === $result ) : ?>
			Kein eindeutiges Ergebnis. Bitte Testkonfiguration und Zahlung prüfen.
		<?php else : ?>
			Eingang bei Stripe: <?php echo esc_html( self::money( $result['amount'], $currency ) ); ?><br>
			Erstattet laut Stripe: <?php echo esc_html( self::money( $result['refund'], $currency ) ); ?><br>
			Rechnerischer Rest: <?php echo esc_html( self::money( $result['remaining'], $currency ) ); ?>
			<?php if ( $result['differs'] ) : ?><br><strong>Abweichung vom lokalen Journal. Bitte prüfen.</strong><?php endif; ?>
		<?php endif; ?>
	</p>
	<?php foreach ( $result['imports'] ?? array() as $refund_id => $import ) : ?>
		<p><strong>Externe Erstattung für Zahlung #<?php echo (int) $entry_id; ?> erkannt</strong><br>
			Stripe hat <?php echo esc_html( self::money( $import['amount'], $currency ) ); ?> bereits erstattet.<br>
			<small><?php echo esc_html( $refund_id ); ?></small></p>
		<p><label><input type="checkbox" required form="<?php echo esc_attr( $import['form'] ); ?>" name="kf_confirm" value="import">
			Ich bestätige die lokale Verbuchung. Es wird kein Geld überwiesen und keine E-Mail versendet.</label></p>
		<p><button type="submit" class="button" form="<?php echo esc_attr( $import['form'] ); ?>">Erstattung lokal übernehmen</button></p>
	<?php endforeach; ?>
	<?php endforeach; ?>
	<?php if ( $stripe_results && ! $pending ) : ?>
	<h4>Rückerstattungsvorschau</h4>
	<?php if ( isset( $preview['error'] ) ) : ?>
	<p class="kf-note"><?php echo esc_html( $preview['error'] ); ?></p>
	<?php endif; ?>
	<?php if ( isset( $preview['limits'] ) ) : ?>
	<p><label>Ursprüngliche Zahlung<br>
	<select form="kf-stripe-check" name="kf_payment">
		<?php if ( ! isset( $preview['selection'] ) ) : ?><option value="">Bitte auswählen</option><?php endif; ?>
		<?php foreach ( $preview['limits'] as $entry_id => $limit ) : ?>
		<option value="<?php echo (int) $entry_id; ?>" <?php selected( $preview['selection'] ?? '', $entry_id ); ?>>
			<?php echo esc_html( '#' . $entry_id . ' · ' . $refunds['payments'][ $entry_id ]['date'] . ' · bis ' . self::money( $limit, $currency ) ); ?>
		</option>
		<?php endforeach; ?>
	</select></label></p>
	<?php if ( count( $stripe_results ) > 1 ) : ?>
	<button type="submit" class="button" form="kf-stripe-check" name="kf_action" value="suggest">Betrag vorschlagen</button>
	<?php endif; ?>
	<?php if ( isset( $preview['selection'] ) ) : ?>
	<p>Vorschlag für #<?php echo (int) $preview['selection']; ?>: <strong><?php echo esc_html( self::money( $preview['limit'], $currency ) ); ?></strong></p>
	<p><label>Erstattungsbetrag (<?php echo esc_html( $currency ); ?>)
	<input form="kf-stripe-check" name="kf_amount" inputmode="decimal" type="text"
		value="<?php echo esc_attr( number_format( ( $preview['amount'] ?? $preview['limit'] ) / 100, 2, ',', '' ) ); ?>"></label></p>
	<button type="submit" class="button" form="kf-stripe-check" name="kf_action" value="check">Rückerstattung prüfen</button>
	<?php if ( isset( $preview['amount'] ) ) : ?>
	<p><strong>Vorschau für #<?php echo (int) $preview['selection']; ?> bei <?php echo esc_html( self::money( $preview['amount'], $currency ) ); ?> Erstattung</strong><br>
	Rest dieser Zahlung: <?php echo esc_html( self::money( $preview['remaining'], $currency ) ); ?><br>
	Zahlungsstand danach: <?php echo esc_html( self::money( $f['net'] - $preview['amount'], $currency ) ); ?><br>
	Verbleibende Überzahlung: <?php echo esc_html( self::money( $preview['need'], $currency ) ); ?></p>
	<?php if ( $confirm ) : ?>
	<details>
		<summary>Rückerstattung bestätigen</summary>
		<p><strong>Buchung <?php echo (int) $id; ?> · Zahlung #<?php echo (int) $preview['selection']; ?><br>
			<?php echo esc_html( self::money( $preview['amount'], $currency ) ); ?> über Stripe erstatten?</strong></p>
		<p>Es gilt der hier bestätigte Betrag. Änderungen oben bitte zuerst erneut prüfen.</p>
		<button type="submit" class="button button-primary" form="kf-refund-form" name="kf_confirm" value="execute">Rückerstattung verbindlich ausführen – Sandbox</button>
	</details>
	<?php endif; ?>
	<?php endif; ?>
	<?php endif; ?>
	<?php endif; ?>
	<?php endif; ?>
	<?php endif; ?>
	<small>Abgleich und Vorschau lösen keine Erstattung aus.</small>
</details>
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
	$label = 'fee' === $doc['document_type'] ? 'Gebührenbeleg ' : 'Rechnung ';
	echo '<p><a href="' . esc_url( $url ) . '">' . esc_html( $label . $doc['invoice_number'] . ' · Archiv #' . $doc['id'] ) . '</a></p>';
	$status = $checks[ $doc['id'] ];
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
