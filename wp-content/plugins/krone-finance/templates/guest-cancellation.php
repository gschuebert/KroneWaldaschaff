<?php
namespace Krone\Finance;

defined( 'ABSPATH' ) || exit;

$money = static function ( int $cents ) use ( $preview ): string {
	return number_format( $cents / 100, 2, ',', '.' ) . ' ' . ( 'EUR' === $preview['currency'] ? '€' : $preview['currency'] );
};
?>
<section class="vbo-guest-cancellation-preview" style="margin:2rem 0;padding:clamp(1rem,3vw,2rem);border:1px solid #d8d1c5;border-radius:8px;background:#fff;color:#292722;max-width:42rem">
	<?php if ( ! $confirmable ) : ?>
	<p style="color:#785217;font-weight:600;margin:0 0 .4rem">Vorschau · Anreisetag</p>
	<?php endif; ?>
	<h2 style="margin:0 0 1rem">Reservierung stornieren</h2>
	<p>Die Frist für eine kostenfreie Stornierung ist abgelaufen. Die Stornierungsgebühr beträgt
		<?php echo esc_html( str_replace( '.', ',', (string) $preview['percent'] ) ); ?> % des Übernachtungspreises der ersten Nacht.
		<?php if ( ! $preview['breakfast'] ) : ?>
			Frühstück und Zusatzleistungen bleiben unberücksichtigt.
		<?php else : ?>
			Das Frühstück ist im Berechnungsbetrag enthalten. Zusatzleistungen bleiben unberücksichtigt.
		<?php endif; ?>
	</p>
	<table style="width:100%;margin:1rem 0;font-variant-numeric:tabular-nums">
		<tbody>
			<tr>
				<th scope="row" style="text-align:left;padding:.65rem">Bereits bezahlt</th>
				<td style="text-align:right;white-space:nowrap;padding:.65rem"><?php echo esc_html( $money( $preview['paid'] ) ); ?></td>
			</tr>
			<tr>
				<th scope="row" style="text-align:left;padding:.65rem">Stornierungsgebühr</th>
				<td style="text-align:right;white-space:nowrap;padding:.65rem">−<?php echo esc_html( $money( $preview['fee'] ) ); ?></td>
			</tr>
			<tr style="background:#f7f4ec">
				<th scope="row" style="text-align:left;padding:.65rem">Ihre Rückerstattung</th>
				<td style="text-align:right;white-space:nowrap;padding:.65rem"><strong><?php echo esc_html( $money( $preview['refund'] ) ); ?></strong></td>
			</tr>
		</tbody>
	</table>
	<?php if ( $preview['paid'] < $preview['fee'] ) : ?>
		<p>Bei einer Stornierung wären noch <?php echo esc_html( $money( $preview['fee'] - $preview['paid'] ) ); ?> zu zahlen.</p>
	<?php endif; ?>
	<?php if ( $confirmable ) : ?>
		<button type="button" onclick="this.nextElementSibling.showModal()">Kostenpflichtig stornieren</button>
		<dialog aria-label="Reservierung verbindlich stornieren" style="max-width:min(90vw,32rem);padding:1.5rem;border:1px solid #d8d1c5;border-radius:8px">
			<h3>Reservierung verbindlich stornieren?</h3>
			<p>Die Stornierungsgebühr beträgt <strong><?php echo esc_html( $money( $preview['fee'] ) ); ?></strong>.</p>
			<?php if ( $preview['paid'] < $preview['fee'] ) : ?>
				<p>Sie müssten noch <?php echo esc_html( $money( $preview['fee'] - $preview['paid'] ) ); ?> zahlen.</p>
			<?php else : ?>
				<p>Ihre Rückerstattung beträgt <strong><?php echo esc_html( $money( $preview['refund'] ) ); ?></strong>.</p>
			<?php endif; ?>
			<p>Die Stornierung kann nicht rückgängig gemacht werden.</p>
			<form method="post">
				<?php wp_nonce_field( $offer['action'], 'kf_cancel', false ); ?>
				<button type="submit">Verbindlich stornieren</button>
				<button type="button" onclick="this.closest('dialog').close()" autofocus>Abbrechen</button>
			</form>
		</dialog>
	<?php else : ?>
	<p>Ihre Reservierung bleibt bestehen. In dieser Vorschau können Sie keine Stornierung oder Rückerstattung auslösen.</p>
	<button type="button" disabled style="cursor:not-allowed;background:#635e56;color:white;padding:.75rem 1rem;border:0;border-radius:4px">Kostenpflichtig stornieren</button>
	<?php endif; ?>
</section>
