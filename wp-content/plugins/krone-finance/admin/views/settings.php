<?php
namespace Krone\Finance;
defined( 'ABSPATH' ) || exit;
?>
<div class="wrap krone-finance">
	<h1>Krone Finance – Einstellungen</h1>
	<?php settings_errors( 'general' ); ?>
	<a href="<?php echo esc_url( admin_url( 'admin.php?page=krone-finance' ) ); ?>">Zurück zu Krone Finance</a>
	<h2>Rechnungsaussteller</h2>
	<p>Firmenname, Anschrift und Logo kommen aus VikBooking. Die folgenden Angaben ergänzen die Belegvorschau von Krone Finance. Leere Felder werden ausgeblendet.</p>
	<form method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>">
		<?php settings_fields( 'krone_finance_settings' ); ?>
		<table class="form-table" role="presentation">
			<?php foreach ( array( 'operator' => 'Betreibername', 'vat_id' => 'Umsatzsteuer-ID' ) as $key => $label ) : ?>
				<tr>
					<th scope="row"><label for="kf-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
					<td><input type="text" class="regular-text" id="kf-<?php echo esc_attr( $key ); ?>" name="krone_finance_issuer[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $issuer[ $key ] ?? '' ); ?>"></td>
				</tr>
			<?php endforeach; ?>
		</table>
		<h2>E-Mail-Vorlagen für den Dokumentenversand</h2>
		<p>Platzhalter für Betreff und Nachricht: {invoice_number}, {booking_id}, {hotel_name}. Die Vorschau findest du am Archivbeleg.</p>
		<?php foreach ( DocumentMail::templates() as $key => $template ) : ?>
			<h3><?php echo esc_html( Documents::TYPES[ explode( '_', $key )[0] ] . ' · ' . strtoupper( substr( $key, -2 ) ) ); ?></h3>
			<label>Betreff <input required class="large-text" name="krone_finance_mail[<?php echo esc_attr( $key ); ?>][subject]" value="<?php echo esc_attr( $template['subject'] ); ?>"></label>
			<label>Nachricht <textarea required rows="6" class="large-text" name="krone_finance_mail[<?php echo esc_attr( $key ); ?>][body]"><?php echo esc_textarea( $template['body'] ); ?></textarea></label>
		<?php endforeach; ?>
		<?php submit_button(); ?>
	</form>
</div>
