<?php
namespace Krone\Finance;

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap krone-finance">
<h1>Finanzjournal</h1>
<p>Neueste Ereignisse zuerst. Zeiten und Beträge stammen aus der lokalen Historie. Zahlungsreferenzen sind kein Bankabgleich. Ein Strich bedeutet, dass kein Wert belegt ist.</p>
<?php if ( ! $entries ) : ?>
<p>Keine Einträge auf dieser Seite.</p>
<?php endif; ?>
<?php foreach ( array_slice( $entries, 0, 25 ) as $entry ) : ?>
	<section class="kf-event">
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=vikbooking&task=editorder&cid[]=' . (int) $entry['booking_id'] ) ); ?>">Buchung #<?php echo (int) $entry['booking_id']; ?></a>
		<?php self::event( $entry ); ?>
	</section>
<?php endforeach; ?>
<?php
foreach ( array( -1 => 'Zurück', 1 => 'Weiter' ) as $step => $label ) {
	if ( $page + $step > 0 && ( $step < 0 || count( $entries ) > 25 ) ) {
		echo '<a class="button" href="' . esc_url( admin_url( 'admin.php?page=krone-finance-journal&paged=' . ( $page + $step ) ) ) . '">' . esc_html( $label ) . '</a> ';
	}
}
?>
</div>
