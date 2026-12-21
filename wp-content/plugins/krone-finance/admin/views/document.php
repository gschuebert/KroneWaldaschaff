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
$issued = ! empty( $doc['original_document_id'] );
$calendar_date = static fn( $value ) => $value ? gmdate( 'd.m.Y', strtotime( substr( $value, 0, 10 ) . ' UTC' ) ) : '—';
?>
<div class="wrap krone-finance">
<h1>Archivdokument #<?php echo (int) $doc['id']; ?></h1>
<div class="kf-document-actions">
	<a class="button" href="<?php echo esc_url( $base ); ?>">Zur Übersicht</a>
	<?php if ( $issued ) : ?>
	<a class="button" href="<?php echo esc_url( add_query_arg( 'document', $doc['original_document_id'], $base ) ); ?>">Originalrechnung #<?php echo (int) $doc['original_document_id']; ?></a>
	<?php endif; ?>
	<?php if ( $doc['booking_id'] ) : ?>
	<a class="button" href="<?php echo esc_url( self::booking_url( (int) $doc['booking_id'] ) ); ?>">Buchung #<?php echo (int) $doc['booking_id']; ?> öffnen</a>
	<?php endif; ?>
	<?php if ( $valid ) { self::download_link( (int) $doc['id'] ); } ?>
</div>
<?php if ( $issued && in_array( $doc['document_type'], array( 'correction', 'replacement' ), true ) ) : ?>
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
		<p>Testversand an die aktuelle E-Mail-Adresse der Buchung. Anhang: <?php echo esc_html( sanitize_file_name( $doc['invoice_number'] . '.pdf' ) ); ?></p>
		<?php foreach ( array( 'de' => 'Deutsch', 'en' => 'Englisch' ) as $lang => $label ) : ?>
			<?php $message = DocumentMail::message( $doc, $lang ); ?>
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
	<h3>Versandhistorie</h3>
	<?php $history = DocumentMail::history( (int) $doc['id'] ); ?>
	<?php if ( ! $history ) : ?><p>Noch kein Versandversuch.</p><?php endif; ?>
	<?php foreach ( array_reverse( $history ) as $entry ) : ?>
		<p><?php echo esc_html( wp_date( 'd.m.Y H:i:s', $entry['time'] ) . ' · Benutzer #' . $entry['user'] . ( empty( $entry['automatic'] ) ? ' · Manuell · ' : ' · Automatisch · ' ) . strtoupper( $entry['lang'] ) . ' · ' . DocumentMail::RESULTS[ $entry['result'] ] ); ?></p>
	<?php endforeach; ?>
	</section>
<?php endif; ?>
<table class="widefat striped">
<?php foreach ( array(
	'Rechnungsnummer' => $doc['invoice_number'] ?? 'Ungeklärter Altbestand',
	'Dokumentart' => Documents::TYPES[ $doc['document_type'] ] ?? 'Altbestand',
	( $issued ? 'Erstellt von' : 'Archiviert von' ) => $author ? $author->display_name : ( $doc['created_by'] ? 'Benutzer #' . (int) $doc['created_by'] : '—' ),
	'Rechnungsdatum' => $calendar_date( $doc['issued_at'] ),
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
<?php if ( $issued ) : ?>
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
if ( isset( Documents::TYPES[ $doc['document_type'] ] ) ) {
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
		if ( $pending ) :
			?>
			<div class="kf-issue">
				<p><strong>Ausstellung unterbrochen.</strong> Vorgang #<?php echo (int) $pending['id']; ?> vom <?php echo esc_html( $pending['approved_at'] ); ?> ist noch offen.</p>
				<?php if ( current_user_can( 'manage_options' ) && current_user_can( self::CAP ) ) : ?>
					<?php foreach ( json_decode( $pending['pending'], true )['drafts'] as $type => $draft ) : ?>
					<p>Noch auszustellen: <?php echo esc_html( Documents::TYPES[ $type ] . ' · ' . self::money( array_sum( array_column( $draft[1], 'gross' ) ), $doc['currency'] ) ); ?></p>
					<?php endforeach; ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php?action=krone_finance_issue' ) ); ?>">
					<?php wp_nonce_field( 'kf_issue_' . $root . '_' . $pending['id'], 'kf_issue_nonce' ); ?>
					<input type="hidden" name="kf_document" value="<?php echo $root; ?>">
					<input type="hidden" name="kf_resume" value="<?php echo (int) $pending['id']; ?>">
					<label><input type="checkbox" name="kf_confirm" value="1" required> Ich bestätige die Fortsetzung mit den bereits freigegebenen Daten.</label>
					<button class="button button-primary" type="submit">Ausstellung fortsetzen</button>
				</form>
				<?php endif; ?>
			</div>
			<?php
		elseif ( 'invoice' === $doc['document_type'] && ( $remaining || 1 === count( $chain ) || 'correction' === end( $chain )['document_type'] ) ) :
			self::correction_preview( $doc, $remaining, $status, $next );
		endif;
	} catch ( \DomainException | \RuntimeException $error ) {
		echo '<p>Dokumentenkette nicht eindeutig prüfbar. Bitte Archiv und Positionsbezüge prüfen.</p>';
	}
}
?>
</div>
