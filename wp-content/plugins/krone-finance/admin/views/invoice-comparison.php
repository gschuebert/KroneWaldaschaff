<?php
namespace Krone\Finance;
defined( 'ABSPATH' ) || exit;
$labels = array(
	'invoice_number' => 'Rechnungsnummer', 'native_invoice_id' => 'VikBooking-Rechnungs-ID',
	'issued_at' => 'Rechnungsdatum', 'service_from' => 'Leistung ab', 'service_to' => 'Leistung bis',
	'currency' => 'Währung', 'net_minor' => 'Netto', 'tax_minor' => 'Steuer', 'gross_minor' => 'Brutto',
);
?>
<section id="kf-comparison">
<h2>Rechnungsvergleich · Buchung <?php echo (int) $booking; ?></h2>
<p>Der Vergleich umfasst alle Originale dieser Buchung. Abweichungen sind markiert. Die Auswahl gilt ausschließlich für die interne Finanzübersicht. Sie ändert keine Belege und ersetzt keine Rechnungskorrektur.</p>
<div class="kf-compare-scroll">
<table class="widefat striped">
<thead><tr><th>Merkmal</th>
<?php foreach ( $comparison['roots'] as $number => $version ) : ?>
<th scope="col">Archiv #<?php echo (int) $number; ?>
	<?php if ( $comparison['valid'][ $number ] ) { self::download_link( $number ); } else { echo ' · PDF prüfen'; } ?>
	<?php if ( $comparison['selected'] === $number ) : ?><strong> · Intern maßgeblich</strong><?php endif; ?>
</th>
<?php endforeach; ?>
</tr></thead><tbody>
<?php foreach ( $comparison['fields'] as $field => $values ) : ?>
<tr class="<?php echo $comparison['differences'][ $field ] ? 'kf-different' : ''; ?>">
<th scope="row"><?php echo esc_html( $labels[ $field ] ?? 'Position ' . substr( $field, 5 ) ); ?>
<?php if ( $comparison['differences'][ $field ] ) : ?><strong> · abweichend</strong><?php endif; ?></th>
<?php foreach ( $comparison['roots'] as $number => $version ) :
	$value = $values[ $number ] ?? null;
	$currency = (string) $version['currency'];
	if ( is_array( $value ) ) {
		$value = sprintf( 'Zimmer %s · %s · %s %% · Netto %s · Steuer %s · Brutto %s',
			$value['room'], $value['label'], rtrim( rtrim( number_format( $value['rate'] / 1000, 3, ',', '' ), '0' ), ',' ),
			self::money( $value['net'], $currency ), self::money( $value['tax'], $currency ), self::money( $value['gross'], $currency ) );
	} elseif ( null !== $value && str_ends_with( $field, '_minor' ) ) {
		$value = self::money( (int) $value, $currency );
	} elseif ( $value && in_array( $field, array( 'issued_at', 'service_from', 'service_to' ), true ) ) {
		$value = gmdate( 'd.m.Y', strtotime( substr( $value, 0, 10 ) . ' UTC' ) );
	}
	?>
<td><?php echo esc_html( $value ?? '—' ); ?></td>
<?php endforeach; ?>
</tr>
<?php endforeach; ?>
<tr><th scope="row">Aktuell in VikBooking</th>
<?php foreach ( $comparison['roots'] as $version ) :
	$current = $comparison['numbers'][ $version['native_invoice_id'] ] ?? null;
	?>
<td><?php echo esc_html( null === $current ? 'Nicht zugeordnet' : ( $current === $version['invoice_number'] ? 'Nummer stimmt überein' : 'Aktuelle Nummer ' . $current ) ); ?></td>
<?php endforeach; ?>
</tr></tbody></table>
</div>
<?php if ( $comparison['history'] ) : ?>
<h3>Zuordnungen · neueste zuerst</h3>
<?php foreach ( $comparison['history'] as $decision ) : ?>
<p><?php echo esc_html( $decision['created_at'] . ' UTC · Benutzer #' . $decision['user_id'] . ' · Archiv #' . $decision['document_id'] . ' · ' . $decision['reason'] ); ?></p>
<?php endforeach; ?>
<?php if ( ! $comparison['selected'] ) : ?><p>Die frühere Zuordnung gilt für diesen Stand nicht mehr.</p><?php endif; ?>
<?php endif; ?>
<?php $choices = array_diff( $comparison['choices'], array( $comparison['selected'] ) ); ?>
<?php if ( $choices ) : ?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<input type="hidden" name="action" value="krone_finance_select_invoice">
	<input type="hidden" name="kf_booking" value="<?php echo (int) $booking; ?>">
	<?php wp_nonce_field( self::selection_action( $booking, $comparison ), 'kf_selection_nonce' ); ?>
	<fieldset><legend><strong>Maßgebliche Fassung auswählen</strong></legend>
	<?php foreach ( $choices as $number ) : ?>
	<label><input type="radio" name="kf_document" required value="<?php echo (int) $number; ?>">
		<?php echo esc_html( $comparison['roots'][ $number ]['invoice_number'] . ' · Archiv #' . $number ); ?></label>
	<?php endforeach; ?>
	</fieldset>
	<label>Begründung<textarea name="kf_reason" rows="2" required></textarea></label>
	<label><input type="checkbox" name="kf_confirm" value="1" required> Ich bestätige die Zuordnung für die interne Finanzübersicht.</label>
	<button class="button button-primary" type="submit">Zuordnung speichern</button>
</form>
<?php elseif ( ! $comparison['selected'] ) : ?>
<p class="kf-note">Keine eindeutige Auswahl möglich. Rechnungs-IDs, Dokumentenketten und Belegprüfung kontrollieren.</p>
<?php endif; ?>
<p><a href="<?php echo esc_url( self::booking_url( $booking ) ); ?>">Zur Buchung</a></p>
</section>
