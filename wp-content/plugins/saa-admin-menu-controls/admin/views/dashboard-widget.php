<?php
/**
 * Client dashboard widget view for SAA Admin Menu Controls.
 *
 * @var array $dashboard Dashboard config for the active role.
 *
 * @package SAA_Admin_Menu_Controls
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$saamc_user    = wp_get_current_user();
$saamc_name    = ( $saamc_user instanceof WP_User && $saamc_user->display_name ) ? $saamc_user->display_name : '';
$saamc_title   = isset( $dashboard['welcome_title'] ) ? $dashboard['welcome_title'] : '';
$saamc_message = isset( $dashboard['welcome_message'] ) ? $dashboard['welcome_message'] : '';
$saamc_links   = isset( $dashboard['quick_links'] ) ? (array) $dashboard['quick_links'] : array();
$saamc_help    = ! empty( $dashboard['show_help_box'] );
$saamc_helptxt = isset( $dashboard['help_box_text'] ) ? $dashboard['help_box_text'] : '';

// Keep only links that have both a label and a URL.
$saamc_valid_links = array();
foreach ( $saamc_links as $saamc_link ) {
	$saamc_label = isset( $saamc_link['label'] ) ? trim( (string) $saamc_link['label'] ) : '';
	$saamc_url   = isset( $saamc_link['url'] ) ? trim( (string) $saamc_link['url'] ) : '';
	if ( '' !== $saamc_label && '' !== $saamc_url ) {
		$saamc_valid_links[] = array(
			'label'  => $saamc_label,
			'url'    => $saamc_url,
			'target' => ( isset( $saamc_link['target'] ) && '_blank' === $saamc_link['target'] ) ? '_blank' : '_self',
		);
	}
}
?>
<div class="saamc-client-widget">
	<div class="saamc-cw-hero">
		<span class="saamc-cw-hero__icon dashicons dashicons-admin-home" aria-hidden="true"></span>
		<div>
			<h2 class="saamc-cw-hero__title"><?php echo esc_html( $saamc_title ); ?></h2>
			<?php if ( '' !== $saamc_name ) : ?>
				<p class="saamc-cw-hero__greeting"><?php
					printf(
						/* translators: %s: user display name. */
						esc_html__( 'Hello, %s 👋', 'saa-admin-menu-controls' ),
						esc_html( $saamc_name )
					);
				?></p>
			<?php endif; ?>
		</div>
	</div>

	<?php if ( '' !== trim( wp_strip_all_tags( $saamc_message ) ) ) : ?>
		<div class="saamc-cw-message"><?php echo wp_kses_post( wpautop( $saamc_message ) ); ?></div>
	<?php endif; ?>

	<?php if ( ! empty( $saamc_valid_links ) ) : ?>
		<div class="saamc-cw-links">
			<?php foreach ( $saamc_valid_links as $saamc_link ) : ?>
				<a
					class="saamc-cw-link"
					href="<?php echo esc_url( $saamc_link['url'] ); ?>"
					<?php if ( '_blank' === $saamc_link['target'] ) : ?>target="_blank" rel="noopener noreferrer"<?php endif; ?>
				>
					<span class="saamc-cw-link__label"><?php echo esc_html( $saamc_link['label'] ); ?></span>
					<span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span>
				</a>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>

	<?php if ( $saamc_help && '' !== trim( $saamc_helptxt ) ) : ?>
		<div class="saamc-cw-help">
			<span class="dashicons dashicons-editor-help" aria-hidden="true"></span>
			<p><?php echo esc_html( $saamc_helptxt ); ?></p>
		</div>
	<?php endif; ?>
</div>
