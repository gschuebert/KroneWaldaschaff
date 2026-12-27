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
		<h2>Stornierung &amp; No-Show</h2>
		<p>Die Frist in Kalendertagen und der Wortlaut kommen aus dem jeweiligen VikBooking-Tarif.</p>
		<ul>
		<?php foreach ( CancellationPolicy::rates() as $rate ) : ?>
			<li><?php echo esc_html( $rate['name'] . ' – ' . ( $rate['free_cancellation'] ? 'kostenfreie Stornierung, Frist in Tagen ' . $rate['canc_deadline'] : 'nicht erstattbar' ) ); ?></li>
		<?php endforeach; ?>
		</ul>
		<p>Globale Mindestfrist für die Selbststornierung in Tagen <strong><?php echo esc_html( CancellationPolicy::minimum_days() ?? 'unbekannt' ); ?></strong></p>
		<p>Die Prozentsätze gelten für neue Direktbuchungen und werden je Zimmer angewendet. Die Einstellungen ändern weder die Gastansicht noch die Selbststornierung. Ausgelöst werden keine Erstattungen; der Beleg wird erst bei Bedarf manuell in der Buchung erstellt.</p>
		<?php $policy = get_option( CancellationPolicy::OPTION, array() ); ?>
		<?php foreach ( CancellationPolicy::FLAGS as $key => $label ) : ?>
			<p><label><input type="checkbox" name="krone_finance_cancellation[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( ! empty( $policy[ $key ] ) ); ?>> <?php echo esc_html( $label ); ?></label></p>
		<?php endforeach; ?>
		<p><label>Berechnungsgrundlage
			<select name="krone_finance_cancellation[base]">
			<?php foreach ( CancellationPolicy::BASES as $key => $label ) : ?>
				<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $policy['base'] ?? '', $key ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
			</select>
		</label></p>
		<?php foreach ( CancellationPolicy::PERCENT as $key => $label ) : ?>
			<p><label><?php echo esc_html( $label ); ?> <input type="number" min="0" max="100" step="any" name="krone_finance_cancellation[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $policy[ $key ] ?? '' ); ?>"></label></p>
		<?php endforeach; ?>
		<p><label>Wartezeit bis zur Nichtanreise (Stunden)
			<input type="number" min="0" max="720" step="1" name="krone_finance_cancellation[no_show_hours]" value="<?php echo esc_attr( $policy['no_show_hours'] ?? CancellationPolicy::NO_SHOW_HOURS_DEFAULT ); ?>"></label></p>
		<p><label>Vorbelegte Begründung zur steuerlichen Einordnung bei Nichtanreise
			<input type="text" class="large-text" name="krone_finance_cancellation[no_show_reason]" value="<?php echo esc_attr( $policy['no_show_reason'] ?? '' ); ?>"></label></p>
		<p>Die Wartezeit legt fest, ab wann nach der Anreise eine Nichtanreise im Backend erfasst werden darf. Die Begründung wird bei einem Gebührenbeleg für eine Nichtanreise vorgeschlagen und bleibt dort änderbar.</p>
		<?php foreach ( CancellationPolicy::TAX_FIELDS as $key => $label ) : ?>
			<p><label><?php echo esc_html( $label ); ?>
				<select name="krone_finance_cancellation[<?php echo esc_attr( $key ); ?>]">
					<?php foreach ( CancellationPolicy::TAX_TYPES as $value => $description ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $policy[ $key ] ?? '', $value ); ?>><?php echo esc_html( $description ); ?></option>
					<?php endforeach; ?>
				</select>
			</label></p>
		<?php endforeach; ?>
		<h2>E-Mail-Vorlagen für Dokumente und Benachrichtigungen</h2>
		<p>Verwende {booking_id} und {hotel_name}, bei Belegen zusätzlich {invoice_number} und bei Erstattungen {amount}. Die Verwaltung erhält Nachrichten an die in VikBooking hinterlegte Administratoradresse.</p>
		<?php foreach ( DocumentMail::templates() as $key => $template ) : ?>
			<?php $type = explode( '_', $key )[0]; ?>
			<h3><?php echo esc_html( ( DocumentMail::LABELS[ $type ] ?? Documents::TYPES[ $type ] ) . ' · ' . strtoupper( substr( $key, -2 ) ) ); ?></h3>
			<label>Betreff <input required class="large-text" name="krone_finance_mail[<?php echo esc_attr( $key ); ?>][subject]" value="<?php echo esc_attr( $template['subject'] ); ?>"></label>
			<label>Nachricht <textarea required rows="6" class="large-text" name="krone_finance_mail[<?php echo esc_attr( $key ); ?>][body]"><?php echo esc_textarea( $template['body'] ); ?></textarea></label>
		<?php endforeach; ?>
		<?php submit_button(); ?>
	</form>
</div>
