<?php
namespace Krone\Finance;
defined( 'ABSPATH' ) || exit;
$meta = json_decode( $doc['details'], true );
$valid = self::intact( $doc );
$lines = array();
$status = self::line_status( $doc, $valid, $lines );
?>
<div class="wrap krone-finance">
<h1>Archivdokument #<?php echo (int) $doc['id']; ?></h1>
<a href="<?php echo esc_url( $base ); ?>">Zur Übersicht</a>
<table class="widefat striped">
<?php foreach ( array(
	'Rechnungsnummer' => $doc['invoice_number'] ?? 'Ungeklärter Altbestand',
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
</table>
<?php if ( ! empty( $meta['prior_copy'] ) ) : ?>
<p>Abweichender Dateiinhalt zur gleichen Rechnungs-ID. <a href="<?php echo esc_url( add_query_arg( 'document', $meta['prior_copy'], $base ) ); ?>">Vorherige Archivkopie prüfen</a></p>
<?php endif; ?>
<?php if ( $valid ) { self::download_link( (int) $doc['id'] ); } ?>
<?php require __DIR__ . '/document-lines.php'; ?>
</div>
