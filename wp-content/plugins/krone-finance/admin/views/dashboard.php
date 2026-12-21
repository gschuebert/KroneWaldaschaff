<?php
namespace Krone\Finance;
defined( 'ABSPATH' ) || exit;
?>
<div class="wrap krone-finance">
<h1>Krone Finance</h1>
<?php if ( current_user_can( 'manage_options' ) ) : ?>
<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=krone-finance&tab=settings' ) ); ?>">Einstellungen</a>
<?php endif; ?>
<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=krone-finance-archive' ) ); ?>">Dokumentenarchiv</a>
<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=krone-finance-journal' ) ); ?>">Finanzjournal öffnen</a>
<p>Abgleich mit der lokalen VikBooking-Historie. Kein Live-Abgleich mit Zahlungsanbietern. Positive Salden bedeuten Überzahlungen, negative Salden offene Forderungen.</p>
<table class="widefat striped">
<thead><tr><th>Buchung</th><th>Quelle</th><th>Zahlbar</th><th>Bezahlt laut VikBooking</th><th>Erstattung erfasst</th><th>Saldo</th><th>Status</th></tr></thead>
<tbody>
<?php foreach ( array_slice( $rows, 0, 25 ) as $row ) :
	$f   = $row['finance'];
	$url = add_query_arg( array( 'page' => 'vikbooking', 'task' => 'editorder', 'cid' => array( $row['id'] ) ), admin_url( 'admin.php' ) );
	?>
<tr><td><a href="<?php echo esc_url( $url ); ?>">#<?php echo (int) $row['id']; ?></a></td>
<td><?php echo esc_html( $row['channel'] ?: ( $row['idorderota'] ? 'OTA' : 'Ohne Kanal' ) ); ?></td>
	<?php foreach ( array( 'due', 'recorded', 'returned', 'balance' ) as $key ) : ?>
<td class="kf-amount"><?php echo esc_html( self::money( $f[ $key ], (string) $row['currency'] ) ); ?></td>
	<?php endforeach; ?>
<td><strong<?php if ( $f['balance'] ) : ?> class="<?php echo $f['balance'] > 0 ? 'kf-overpaid' : 'kf-open-balance'; ?>"<?php endif; ?>><?php echo esc_html( $f['status'] ); ?></strong><div class="kf-note"><?php echo esc_html( implode( ' · ', $f['issues'] ) ); ?></div></td></tr>
<?php endforeach; ?>
</tbody></table>
<?php
if ( ! $rows ) {
	echo '<p>Keine Buchungen auf dieser Seite.</p>';
}
foreach ( array( -1 => 'Zurück', 1 => 'Weiter' ) as $step => $label ) {
	if ( $page + $step > 0 && ( $step < 0 || count( $rows ) > 25 ) ) {
		echo '<a class="button" href="' . esc_url( admin_url( 'admin.php?page=krone-finance&paged=' . ( $page + $step ) ) ) . '">' . esc_html( $label ) . '</a> ';
	}
}
?>
</div>
