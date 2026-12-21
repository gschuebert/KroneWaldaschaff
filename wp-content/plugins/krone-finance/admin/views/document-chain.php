<?php
namespace Krone\Finance;

defined( 'ABSPATH' ) || exit;
?>
<h2>Dokumentenkette</h2>
<table class="widefat striped kf-chain">
<thead><tr><th>Dokument</th><th>Art</th><th class="kf-amount">Brutto</th><th>Archivstatus</th></tr></thead>
<tbody>
<?php foreach ( $chain as $member ) :
	$amount = null === $member['gross_minor'] ? null : (int) $member['gross_minor'];
	$current = $doc['id'] === $member['id'];
	$label = array( 'archived' => 'Archiviert', 'review' => 'Prüfung erforderlich' )[ $member['status'] ] ?? $member['status'];
	?>
<tr class="<?php echo $current ? 'kf-current' : ''; ?>">
<td><a href="<?php echo esc_url( add_query_arg( 'document', $member['id'], $base ) ); ?>"><?php echo esc_html( $member['invoice_number'] . ' (#' . $member['id'] . ')' ); ?></a>
<?php if ( $current ) : ?><strong aria-current="page"> · Geöffnet</strong><?php endif; ?></td>
<td><?php echo esc_html( Documents::TYPES[ $member['document_type'] ] ); ?></td>
<td class="kf-amount"><?php echo esc_html( self::money( $amount, (string) $member['currency'] ) ); ?></td>
<td><?php echo esc_html( $label ); ?></td>
</tr>
<?php endforeach; ?>
</tbody>
<?php if ( count( $chain ) > 1 ) : ?>
<tfoot><tr><th colspan="2">Verbleibender Rechnungswert</th>
<th class="kf-amount"><?php echo esc_html( self::money( array_sum( array_column( $remaining, 'gross' ) ), $doc['currency'] ) ); ?></th><th></th></tr></tfoot>
<?php endif; ?>
</table>
