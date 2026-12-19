<?php
namespace Krone\Finance;
defined( 'ABSPATH' ) || exit;
?>
<h2>Leistungs- und Steuerpositionen</h2>
<p><?php echo esc_html( $status ); ?></p>
<?php if ( $lines && 'Abweichung' !== $status ) :
	$currency = $lines[0]['currency'];
	$sum = DocumentLines::totals( $lines );
	$rate_label = static fn( $rate ) => rtrim( rtrim( sprintf( '%d,%03d', intdiv( $rate, 1000 ), $rate % 1000 ), '0' ), ',' ) . ' %';
	?>
<p><?php echo 'original_pdf' === $lines[0]['source'] ? 'Quelle: archiviertes PDF' : 'Quelle: Steuer2027 bei Ausstellung. Der Abgleich mit dem PDF steht aus.'; ?></p>
<table class="widefat striped kf-lines">
<thead><tr><th>Leistung</th><th>USt.</th><th>Netto</th><th>Steuer</th><th>Brutto</th></tr></thead>
<tbody>
	<?php foreach ( $lines as $line ) : ?>
<tr><td><?php echo esc_html( 'Zimmer ' . $line['room'] . ' · ' . $line['label'] ); ?></td>
<td><?php echo esc_html( $rate_label( $line['rate'] ) ); ?></td>
		<?php foreach ( array( 'net', 'tax', 'gross' ) as $key ) : ?>
<td><?php echo esc_html( self::money( $line[ $key ], $currency ) ); ?></td>
		<?php endforeach; ?>
</tr>
	<?php endforeach; ?>
</tbody>
<tfoot><tr><th colspan="2">Gesamt</th>
	<?php foreach ( $sum as $amount ) : ?>
<th><?php echo esc_html( self::money( $amount, $currency ) ); ?></th>
	<?php endforeach; ?>
</tr></tfoot></table>
	<?php if ( is_callable( array( \Steuer2027\Split::class, 'totals' ) ) ) : ?>
<h2>Steuerübersicht</h2>
<table class="widefat striped kf-lines">
<thead><tr><th>Steuersatz</th><th>Netto</th><th>Steuer</th><th>Brutto</th></tr></thead>
<tbody>
		<?php foreach ( \Steuer2027\Split::totals( $lines ) as $rate => $group ) : ?>
<tr><td><?php echo esc_html( $rate_label( $rate ) ); ?></td>
			<?php foreach ( $group as $amount ) : ?>
<td><?php echo esc_html( self::money( $amount, $currency ) ); ?></td>
			<?php endforeach; ?>
</tr>
		<?php endforeach; ?>
</tbody></table>
	<?php else : ?>
<p>Steuergruppierung über Steuer2027 nicht verfügbar.</p>
	<?php endif; ?>
<?php endif; ?>
