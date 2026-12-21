<?php
namespace Krone\Finance;

defined( 'ABSPATH' ) || exit;
$money = static fn( int $value ) => self::money( $value, $doc['currency'] );
$rate_label = static fn( int $rate ) => rtrim( rtrim( sprintf( '%d,%03d', intdiv( $rate, 1000 ), $rate % 1000 ), '0' ), ',' ) . ' %';
$modes = $followup ? array( 'followup' => 'Ersatzrechnung laut aktueller Buchung' ) : array(
	'partial' => 'Teilkorrektur – ausgewählte Positionen vollständig zurücknehmen',
	'changes' => 'Teilkorrektur – Differenzen aus dem Buchungsvergleich übernehmen',
	'cancel'  => 'Vollständige Stornorechnung',
	'replace' => 'Stornorechnung mit Ersatzrechnung laut aktueller Buchung',
);
?>
<section class="kf-preview" id="kf-preview">
<h2><?php echo $followup ? 'Ersatzrechnung für ' : 'Korrekturvorschau für '; ?><?php echo esc_html( $doc['invoice_number'] ); ?></h2>
<p>Diese Berechnung erzeugt keine Belege und löst keine Zahlung aus.</p>
<?php if ( 'review' === $doc['status'] ) : ?>
<p><strong>Abweichende Archivversion. Bitte die vorherige Fassung prüfen.</strong></p>
<?php endif; ?>
<p><strong><?php echo esc_html( $comparison['notice'] ); ?></strong></p>
<p>Originalrechnung <strong><?php echo esc_html( $money( (int) $doc['gross_minor'] ) ); ?></strong>
<?php if ( $booking ) : ?>
	· <?php echo $booking['cancelled'] ? 'Stornoentgelt' : 'Aktueller Buchungswert'; ?>
	<strong><?php echo esc_html( $money( $booking['total'] ) ); ?></strong>
	· Differenz <strong><?php echo esc_html( $money( $comparison['delta'] ) ); ?></strong>
<?php endif; ?>
</p>
<form id="kf-calculation" method="post" action="#kf-preview" rel="noopener">
<?php wp_nonce_field( 'kf_preview_' . $doc['id'], 'kf_nonce' ); ?>
<input type="hidden" name="kf_document" value="<?php echo (int) $doc['id']; ?>">
<fieldset><legend>Korrekturverfahren</legend>
<?php foreach ( $modes as $key => $label ) : ?>
	<label><input type="radio" name="kf_mode" value="<?php echo esc_attr( $key ); ?>" <?php checked( $mode, $key ); ?>
		<?php disabled( in_array( $key, array( 'changes', 'replace' ), true ) && empty( $comparison['changes'] ) ); ?>>
		<?php echo esc_html( $label ); ?></label>
<?php endforeach; ?>
</fieldset>
<?php if ( ! $followup ) : ?>
<fieldset><legend>Originalpositionen für die manuelle Teilkorrektur</legend>
<?php foreach ( $lines as $line ) : ?>
	<label><input type="checkbox" name="kf_lines[]" value="<?php echo (int) $line['line_id']; ?>" <?php checked( in_array( $line['line_id'], $selected, true ) ); ?>>
		<?php echo esc_html( 'Zimmer ' . $line['room'] . ' · ' . $line['label'] . ' · ' . $money( $line['gross'] ) ); ?></label>
<?php endforeach; ?>
</fieldset>
<?php endif; ?>
<label for="kf-reason"><strong><?php echo $followup ? 'Begründung' : 'Korrekturgrund'; ?></strong> (optional)</label>
<textarea class="large-text" id="kf-reason" name="kf_reason" rows="2"><?php echo esc_textarea( $reason ); ?></textarea>
<button class="button button-primary" type="submit">Vorschau berechnen</button>
</form>
<?php if ( $error ) : ?>
<p role="alert"><?php echo esc_html( $error ); ?></p>
<?php elseif ( $preview ) : ?>
	<?php foreach ( array( 'rows' => 'Korrektur', 'replacement' => 'Ersatzrechnung' ) as $key => $heading ) :
		$items = $preview[ $key ];
		if ( ! $items ) {
			continue;
		}
		?>
<h3><?php echo esc_html( $heading ); ?></h3>
<table class="widefat striped kf-lines">
<thead><tr><th>Leistung</th><th>USt.</th><th>Netto</th><th>Steuer</th><th>Brutto</th></tr></thead>
<tbody>
		<?php foreach ( $items as $item ) : ?>
<tr><td><?php echo esc_html( 'Zimmer ' . $item['room'] . ' · ' . $item['label'] ); ?></td>
<td><?php echo esc_html( $rate_label( $item['rate'] ) ); ?></td>
			<?php foreach ( array( 'net', 'tax', 'gross' ) as $field ) : ?>
<td><?php echo esc_html( $money( $item[ $field ] ) ); ?></td>
			<?php endforeach; ?>
</tr>
		<?php endforeach; ?>
</tbody><tfoot>
		<?php foreach ( \Steuer2027\Split::totals( $items ) as $rate => $group ) : ?>
<tr><th>Summe</th><th><?php echo esc_html( $rate_label( $rate ) ); ?></th>
			<?php foreach ( $group as $amount ) : ?>
<th><?php echo esc_html( $money( $amount ) ); ?></th>
			<?php endforeach; ?>
</tr>
		<?php endforeach; ?>
</tfoot></table>
	<?php endforeach; ?>
<p class="kf-result">Korrektursumme <strong><?php echo esc_html( $money( $preview['correction'] ) ); ?></strong>
	<?php if ( $preview['replacement'] ) : ?>
	· Ersatzrechnung <strong><?php echo esc_html( $money( $booking['total'] ) ); ?></strong>
	<?php endif; ?>
	· Verbleibender Rechnungswert <strong><?php echo esc_html( $money( $preview['remaining'] ) ); ?></strong></p>
	<?php if ( $booking && $preview['remaining'] !== $booking['total'] ) : ?>
<p>Der verbleibende Rechnungswert weicht vom aktuellen Buchungswert oder Stornoentgelt ab.</p>
	<?php endif; ?>
	<?php if ( $context ) : ?>
<h3>PDF-Entwurf</h3>
		<?php foreach ( $context['drafts'] as $type => $draft ) :
			$periods = $draft[0]['periods'] ?? null;
			$labels = $periods ? DocumentPdf::stay_labels( $periods ) : array( 'Aufenthalt' => $draft[0]['stay'] );
			?>
<p><strong><?php echo esc_html( Documents::TYPES[ $type ] ); ?></strong>
			<?php foreach ( $labels as $label => $value ) : ?>
	<br><?php echo esc_html( $label . ' · ' . $value ); ?>
			<?php endforeach; ?>
</p>
		<?php endforeach; ?>
<div class="kf-addresses">
	<div><strong>Empfänger laut aktuellem Kundenprofil</strong><p><?php echo nl2br( esc_html( $context['recipient'] ) ); ?></p></div>
	<div><strong>Aussteller laut aktuellen Einstellungen</strong><p><?php echo nl2br( esc_html( $context['company'] ) ); ?></p></div>
</div>
<p>Die Anschriften können vom Original abweichen. Nach Änderungen bitte die Vorschau neu berechnen.</p>
<input type="hidden" form="kf-calculation" name="kf_draft" value="<?php echo esc_attr( wp_create_nonce( $context['action'] ) ); ?>">
<div class="kf-draft-actions">
		<?php foreach ( $context['drafts'] as $type => $draft ) : ?>
	<button type="submit" class="button button-secondary" form="kf-calculation" name="kf_pdf" value="<?php echo esc_attr( $type ); ?>"
		formaction="<?php echo esc_url( admin_url( 'admin-post.php?action=krone_finance_preview' ) ); ?>" formtarget="_blank">
		<?php echo esc_html( count( $context['drafts'] ) > 1 ? Documents::TYPES[ $type ] . ' als PDF ansehen' : 'PDF-Vorschau öffnen' ); ?>
	</button>
		<?php endforeach; ?>
</div>
<p class="description">Öffnet einen Entwurf in einem neuen Tab. Es wird keine Nummer reserviert.</p>
		<?php if ( current_user_can( 'manage_options' ) && current_user_can( self::CAP ) ) :
			$label = 'replace' === $mode ? 'Storno und Ersatzrechnung' : Documents::TYPES[ array_key_first( $context['drafts'] ) ];
			?>
<div class="kf-issue">
	<input type="hidden" form="kf-calculation" name="kf_issue_nonce" value="<?php echo esc_attr( wp_create_nonce( 'kf_issue_' . $doc['id'] . '_0' ) ); ?>">
	<label><input form="kf-calculation" type="checkbox" name="kf_confirm" value="1"> Ich bestätige die Angaben und die verbindliche Ausstellung mit Nummernvergabe und Archivierung.</label>
	<button type="submit" class="button button-primary" form="kf-calculation" formaction="<?php echo esc_url( admin_url( 'admin-post.php?action=krone_finance_issue' ) ); ?>"><?php echo esc_html( $label ); ?> verbindlich erstellen</button>
	<p class="description">Kein Versand und keine Zahlung oder Erstattung.</p>
</div>
		<?php endif; ?>
	<?php elseif ( $pdf_error ) : ?>
<p role="alert"><?php echo esc_html( $pdf_error ); ?></p>
	<?php endif; ?>
<?php endif; ?>
</section>
