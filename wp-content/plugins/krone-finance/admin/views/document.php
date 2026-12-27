<?php
namespace Krone\Finance;
defined( 'ABSPATH' ) || exit;
$meta = json_decode( $doc['details'], true );
$valid = self::intact( $doc );
$lines = array();
$status = self::line_status( $doc, $valid, $lines );
$next = Documents::next_version( $doc );
$previous = $doc['previous_document_id'] ?? $meta['prior_copy'] ?? null;
$author = $doc['created_by'] ? get_userdata( (int) $doc['created_by'] ) : false;
$is_fee = 'fee' === $doc['document_type'];
$root_fee = $is_fee && empty( $doc['original_document_id'] ) && empty( $doc['previous_document_id'] );
$issued = ! empty( $doc['original_document_id'] ) || $root_fee;
$calendar_date = static fn( $value ) => $value ? gmdate( 'd.m.Y', strtotime( substr( $value, 0, 10 ) . ' UTC' ) ) : '—';
?>
<div class="wrap krone-finance">
<h1>Archivdokument #<?php echo (int) $doc['id']; ?></h1>
<div class="kf-document-actions">
	<a class="button" href="<?php echo esc_url( $base ); ?>">Zur Übersicht</a>
	<?php if ( $issued && ! $root_fee ) : ?>
	<a class="button" href="<?php echo esc_url( add_query_arg( 'document', $doc['original_document_id'], $base ) ); ?>">Originalrechnung #<?php echo (int) $doc['original_document_id']; ?></a>
	<?php endif; ?>
	<?php if ( $doc['booking_id'] ) : ?>
	<a class="button" href="<?php echo esc_url( self::booking_url( (int) $doc['booking_id'] ) ); ?>">Buchung #<?php echo (int) $doc['booking_id']; ?> öffnen</a>
	<?php endif; ?>
	<?php if ( $valid ) { self::download_link( (int) $doc['id'] ); } ?>
</div>
<?php if ( $issued && in_array( $doc['document_type'], array( 'correction', 'replacement', 'cancellation' ), true ) ) : ?>
	<section id="kf-mail">
	<h2>Dokumentenversand · Mailpit</h2>
	<?php if ( isset( $_GET['kf_auto'] ) && is_string( $_GET['kf_auto'] ) ) : ?>
		<?php if ( 'ok' === $_GET['kf_auto'] ) : ?>
			<p role="status"><strong>Mailpit hat alle automatisch versendeten Belege angenommen.</strong></p>
		<?php else : ?>
			<p role="alert"><strong>Ausstellung abgeschlossen. Automatischen Versand prüfen.</strong>
			<?php foreach ( wp_parse_id_list( wp_unslash( $_GET['kf_auto'] ) ) as $failed_id ) : ?>
				<?php if ( $failed_id ) : ?>
					<a href="<?php echo esc_url( add_query_arg( 'document', $failed_id, $base ) . '#kf-mail' ); ?>">Archivbeleg #<?php echo (int) $failed_id; ?></a>
				<?php endif; ?>
			<?php endforeach; ?>
			</p>
		<?php endif; ?>
	<?php endif; ?>
	<?php $mail_result = sanitize_key( $_GET['kf_mail'] ?? '' ); ?>
	<?php if ( isset( DocumentMail::RESULTS[ $mail_result ] ) ) : ?>
		<p role="status"><strong><?php echo esc_html( DocumentMail::RESULTS[ $mail_result ] ); ?></strong></p>
	<?php endif; ?>
	<?php if ( $valid && ! empty( $doc['booking_id'] ) && 'local' === wp_get_environment_type() ) : ?>
		<?php
		try {
			$bundle = DocumentMail::bundle( $doc );
		} catch ( \Throwable $error ) {
			$bundle = array();
		}
		?>
		<?php if ( ! $bundle ) : ?>
			<p>Vorgang unvollständig oder Belegzuordnung ungeklärt. Versand bitte prüfen.</p>
		<?php else : ?>
		<p>Testversand an die aktuelle E-Mail-Adresse der Buchung mit
			<?php echo esc_html( implode( ', ', array_map( static fn( $part ) => sanitize_file_name( $part['invoice_number'] . '.pdf' ), $bundle ) ) ); ?></p>
		<?php foreach ( array( 'de' => 'Deutsch', 'en' => 'Englisch' ) as $lang => $label ) : ?>
			<?php $message = DocumentMail::message( $doc, $lang, $bundle ); ?>
			<details>
				<summary>Vorschau und Versand · <?php echo esc_html( $label ); ?></summary>
				<p><strong><?php echo esc_html( $message['subject'] ); ?></strong></p>
				<p><?php echo nl2br( esc_html( $message['body'] ) ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'kf_mail_' . (int) $doc['id'] ); ?>
					<input type="hidden" name="action" value="krone_finance_mail">
					<input type="hidden" name="document" value="<?php echo (int) $doc['id']; ?>">
					<input type="hidden" name="language" value="<?php echo esc_attr( $lang ); ?>">
					<button class="button button-primary">Testmail an Mailpit senden</button>
				</form>
			</details>
		<?php endforeach; ?>
		<?php endif; ?>
	<?php endif; ?>
	<h3>Versandhistorie</h3>
	<?php $history = DocumentMail::history( (int) $doc['id'] ); ?>
	<?php if ( ! $history ) : ?><p>Noch kein Versandversuch.</p><?php endif; ?>
	<?php foreach ( array_reverse( $history ) as $entry ) : ?>
		<?php if ( count( $entry['documents'] ?? array() ) > 1 ) : ?>
			<strong>Gemeinsamer Versand von Storno und Ersatzrechnung</strong>
		<?php endif; ?>
		<p><?php echo esc_html( wp_date( 'd.m.Y H:i:s', $entry['time'] ) . ' · Benutzer #' . $entry['user'] . ( empty( $entry['automatic'] ) ? ' · Manuell · ' : ' · Automatisch · ' ) . strtoupper( $entry['lang'] ) . ' · ' . DocumentMail::RESULTS[ $entry['result'] ] ); ?></p>
	<?php endforeach; ?>
	</section>
<?php endif; ?>
<table class="widefat striped">
<?php foreach ( array(
	( $is_fee ? 'Belegnummer' : 'Rechnungsnummer' ) => $doc['invoice_number'] ?? 'Ungeklärter Altbestand',
	'Dokumentart' => Documents::TYPES[ $doc['document_type'] ] ?? 'Altbestand',
	( $issued ? 'Erstellt von' : 'Archiviert von' ) => $author ? $author->display_name : ( $doc['created_by'] ? 'Benutzer #' . (int) $doc['created_by'] : '—' ),
	( $is_fee ? 'Belegdatum' : 'Rechnungsdatum' ) => $calendar_date( $doc['issued_at'] ),
) + ( isset( $meta['periods'] ) ? DocumentPdf::stay_labels( $meta['periods'] ) : array(
	'Aufenthaltszeitraum laut PDF' => $doc['service_from'] && $doc['service_to'] ? $calendar_date( $doc['service_from'] ) . ' bis ' . $calendar_date( $doc['service_to'] ) : '—',
) ) + array(
	'Archivversion' => null === $next ? '—' : ( $next ? 'Frühere Version' : 'Aktuelle Version' ),
	'VikBooking-Rechnungs-ID' => $doc['native_invoice_id'],
	'Buchung' => $doc['booking_id'],
	'Kunden-ID' => $doc['customer_id'],
	'Buchungskanal bei Erfassung' => $doc['booking_source'],
	'Historien-ID' => $meta['history_id'] ?? null,
	'Archiviert (UTC)' => $doc['archived_at'],
	'Dateigröße in Bytes' => $doc['file_size'],
	'SHA-256' => $doc['file_hash'],
	'Integrität' => $valid ? 'Übereinstimmung' : 'Prüfung fehlgeschlagen',
) as $name => $value ) : ?>
<tr><th><?php echo esc_html( $name ); ?></th><td><?php echo esc_html( $value ?: '—' ); ?></td></tr>
<?php endforeach; ?>
<?php if ( $is_fee ) : ?>
<?php if ( $previous ) : ?>
<tr><th>Stornorechnung</th><td><a href="<?php echo esc_url( add_query_arg( 'document', $previous, $base ) ); ?>">Archiv #<?php echo (int) $previous; ?></a></td></tr>
<?php else : ?>
<tr><th>Belegart</th><td>Gebührenbeleg ohne Rechnungskette</td></tr>
<?php endif; ?>
<tr><th>Gebühr</th><td><?php echo esc_html( self::money( (int) $doc['gross_minor'], $doc['currency'] ) ); ?> · Echter Schadensersatz, nicht umsatzsteuerbar</td></tr>
<?php if ( ! empty( $meta['decision'] ) ) : ?>
<tr><th>Steuerliche Einordnung</th><td>Echter Schadensersatz, nicht umsatzsteuerbar bei Ausstellung bestätigt<br>
	Begründung: <?php echo esc_html( (string) ( $meta['decision']['reason'] ?? '—' ) ); ?><br>
	Bestätigt: <?php echo esc_html( (string) ( $meta['decision']['at'] ?? '—' ) ); ?> · Benutzer #<?php echo (int) ( $meta['decision']['by'] ?? 0 ); ?>
	<?php if ( isset( $meta['decision']['snapshot'] ) ) : ?><br>Historische Zuordnung beim Buchungszeitpunkt: <?php echo esc_html( CancellationPolicy::TAX_TYPES[ (string) $meta['decision']['snapshot'] ] ?? 'Nicht festgelegt' ); ?><?php endif; ?>
	<?php if ( ! empty( $meta['decision']['origin'] ) ) : ?><br>Herkunft: Stornogebühr laut Kanal <?php echo esc_html( (string) $meta['decision']['origin'] ); ?> übernommen<?php if ( isset( $meta['decision']['reported'] ) ) : ?> (VikBooking-Betrag <?php echo esc_html( (string) $meta['decision']['reported'] ); ?>)<?php endif; ?><?php endif; ?></td></tr>
<?php endif; ?>
<?php elseif ( $issued ) : ?>
<tr><th>Korrekturgrund</th><td><?php echo nl2br( esc_html( $meta['reason'] ?? '—' ) ); ?></td></tr>
<?php endif; ?>
</table>
<?php if ( $previous && 'invoice' === $doc['document_type'] ) : ?>
<p>Abweichender Dateiinhalt zur gleichen Rechnungs-ID. <a href="<?php echo esc_url( add_query_arg( 'document', $previous, $base ) ); ?>">Vorherige Archivkopie #<?php echo (int) $previous; ?> prüfen</a></p>
<?php endif; ?>
<?php if ( $next ) : ?>
<p><a href="<?php echo esc_url( add_query_arg( 'document', $next, $base ) ); ?>">Nachfolgende Archivkopie #<?php echo (int) $next; ?></a></p>
<?php endif; ?>
<?php
if ( 'invoice' === $doc['document_type'] ) {
	require __DIR__ . '/document-lines.php';
}
if ( ! $is_fee && isset( Documents::TYPES[ $doc['document_type'] ] ) ) {
	try {
		$chain = Documents::chain( $doc );
		$remaining = $lines;
		if ( count( $chain ) > 1 ) {
			foreach ( $chain as $member ) {
				if ( ! self::intact( $member ) ) {
					throw new \DomainException( 'Archivkopie nicht prüfbar.' );
				}
			}
			$remaining = Corrections::remaining( $chain );
		}
		$states = self::chain_states( $chain );
		self::archive_badge( $doc, $status, $states );
		if ( $issued ) {
			require __DIR__ . '/document-lines.php';
		}
		require __DIR__ . '/document-chain.php';
		$root = (int) $chain[0]['id'];
		$pending = DocumentIssue::pending( $root );
		$last = end( $chain );
		$archived_fee = 'cancellation' === $last['document_type'] ? Documents::fee_for( (int) $last['id'] ) : null;
		if ( $archived_fee ) :
			?>
			<p>Gebührenbeleg <a href="<?php echo esc_url( add_query_arg( 'document', $archived_fee['id'], $base ) ); ?>"><?php echo esc_html( $archived_fee['invoice_number'] ); ?></a> archiviert.</p>
			<?php
		elseif ( $pending ) :
			?>
			<div class="kf-issue">
				<p><strong>Ausstellung unterbrochen.</strong> Vorgang #<?php echo (int) $pending['id']; ?> vom <?php echo esc_html( $pending['approved_at'] ); ?> ist noch offen.</p>
				<?php if ( current_user_can( 'manage_options' ) && current_user_can( self::CAP ) ) : ?>
					<?php foreach ( json_decode( $pending['pending'], true )['drafts'] as $type => $draft ) : ?>
					<p>Noch auszustellen: <?php echo esc_html( Documents::TYPES[ $type ] . ' · ' . self::money( 'fee' === $type ? $draft[1]['total'] : array_sum( array_column( $draft[1], 'gross' ) ), $doc['currency'] ) ); ?></p>
					<?php endforeach; ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php?action=krone_finance_issue' ) ); ?>">
					<?php wp_nonce_field( 'kf_issue_' . $root . '_' . $pending['id'], 'kf_issue_nonce' ); ?>
					<input type="hidden" name="kf_document" value="<?php echo $root; ?>">
					<input type="hidden" name="kf_resume" value="<?php echo (int) $pending['id']; ?>">
					<?php if ( 'fee' === $type ) : ?>
						<input type="hidden" name="kf_kind" value="fee">
					<?php endif; ?>
					<label><input type="checkbox" name="kf_confirm" value="1" required> Ich bestätige die Fortsetzung mit den bereits freigegebenen Daten.</label>
					<button class="button button-primary" type="submit">Ausstellung fortsetzen</button>
				</form>
				<?php endif; ?>
			</div>
			<?php
		elseif ( 'cancellation' === $doc['document_type'] && ! $remaining && $doc['id'] === end( $chain )['id'] ) :
			try {
				$fee = self::fee_context( $chain );
				if ( $fee ) :
					$details = $fee['details'];
					$paid = $fee['data']['paid'];
					?>
					<h3><?php echo $details['no_show'] ? 'No-Show-Gebühr' : 'Stornierungsgebühr'; ?> · Entwurf</h3>
					<?php if ( 'channel' === ( $details['source'] ?? '' ) ) : ?>
						<p>Stornogebühr laut Kanal <?php echo esc_html( (string) $details['origin'] ); ?> übernommen. Keine eigene Berechnung.</p>
					<?php else : ?>
					<?php foreach ( $details['lines'] as $line ) : ?>
						<p>Zimmer <?php echo (int) $line['room']; ?> · Erste Nacht abzüglich Frühstück
							<?php echo esc_html( self::money( $line['base'], $doc['currency'] ) . ' × ' . str_replace( '.', ',', $details['percent'] ) . ' % = ' . self::money( $line['fee'], $doc['currency'] ) ); ?></p>
					<?php endforeach; ?>
					<?php endif; ?>
					<p>Gebühr <?php echo esc_html( self::money( $details['total'], $doc['currency'] ) ); ?> ·
						Zahlungsstand <?php echo esc_html( self::money( $paid, $doc['currency'] ) ); ?> ·
						Erstattungsbedarf <?php echo esc_html( self::money( max( 0, $paid - $details['total'] ), $doc['currency'] ) ); ?></p>
					<form method="post" target="_blank" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'kf_fee_' . $doc['id'], 'kf_nonce' ); ?>
						<input type="hidden" name="action" value="krone_finance_preview">
						<input type="hidden" name="kf_document" value="<?php echo (int) $doc['id']; ?>">
						<button class="button" name="kf_pdf" value="fee_preview">PDF-Vorschau der Gebühr öffnen</button>
					</form>
					<?php if ( current_user_can( 'manage_options' ) && current_user_can( self::CAP ) ) : ?>
					<form class="kf-issue" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php?action=krone_finance_issue' ) ); ?>">
						<?php wp_nonce_field( 'kf_issue_' . $root . '_0', 'kf_issue_nonce' ); ?>
						<?php wp_nonce_field( $fee['action'], 'kf_fee_nonce', false ); ?>
						<input type="hidden" name="kf_document" value="<?php echo $root; ?>">
						<input type="hidden" name="kf_kind" value="fee">
						<label><input type="checkbox" name="kf_confirm" value="1" required> Ich bestätige die verbindliche Ausstellung mit Nummernvergabe und Archivierung.</label>
						<button class="button button-primary" type="submit">Gebührenbeleg verbindlich erstellen</button>
						<p>Kein Versand und keine Zahlung oder Erstattung.</p>
					</form>
					<?php endif; ?>
					<?php
				endif;
			} catch ( \DomainException $error ) {
				echo '<p>' . esc_html( $error->getMessage() ) . '</p>';
			}
		elseif ( 'invoice' === $doc['document_type'] && ( $remaining || 1 === count( $chain ) || 'correction' === end( $chain )['document_type'] ) ) :
			self::correction_preview( $doc, $remaining, $status, $next );
		endif;
	} catch ( \DomainException | \RuntimeException $error ) {
		echo '<p>Dokumentenkette nicht eindeutig prüfbar. Bitte Archiv und Positionsbezüge prüfen.</p>';
	}
}
?>
</div>
