<?php
if (!defined('ABSPATH')) die('No direct access allowed');

/**
 * Minify > Analytics tab, free version: Burst Statistics is the only usable option,
 * Google Analytics is shown as a locked Premium feature. The premium build replaces this
 * file with premium/templates/minify/analytics-settings-tab.php.
 *
 * @var array $state Output of WPO_Analytics_Provider::get_state()
 */
$burst_selected = true;
?>
<div class="wpo_section wpo_group wpo-analytics" id="wpo-analytics">

	<p class="wpo-analytics__intro">
		<?php esc_html_e('See how many people visit your site without slowing it down.', 'wp-optimize'); ?>
		<?php esc_html_e('Burst runs on your own site and needs no account.', 'wp-optimize'); ?>
		<?php esc_html_e('Google Analytics is available in WP-Optimize Premium.', 'wp-optimize'); ?>
	</p>

	<!-- Provider choice -->
	<div class="wpo-analytics__choice" id="wpo-analytics-choice" <?php echo $state['show_burst_success'] ? 'style="display:none"' : ''; ?>>
		<div class="wpo-analytics__cards">
			<!-- Google Analytics: Premium feature, locked in the free version -->
			<label class="wpo-analytics-card wpo-analytics-card--locked" for="wpo_analytics_provider_google">
				<input type="radio" name="enable_analytics" id="wpo_analytics_provider_google" value="true" disabled="disabled">
				<span class="wpo-analytics-card__body">
					<span class="wpo-analytics-card__title">
						<?php esc_html_e('Google Analytics', 'wp-optimize'); ?>
						<span class="menu-pill premium-only"><?php esc_html_e('Premium', 'wp-optimize'); ?></span>
					</span>
					<span class="wpo-analytics-card__subtitle"><?php esc_html_e('Connect your existing Google Analytics property', 'wp-optimize'); ?></span>
					<span class="wpo-analytics-card__lock"><span class="dashicons dashicons-lock"></span><?php esc_html_e('Available in WP-Optimize Premium', 'wp-optimize'); ?></span>
					<ul class="wpo-analytics-card__list">
						<li><?php esc_html_e('Requires a Google account and tracking ID', 'wp-optimize'); ?></li>
						<li><?php esc_html_e('Visitor data is processed by Google', 'wp-optimize'); ?></li>
						<li><?php esc_html_e('Serve Gtag.js locally, or use Minimal Analytics', 'wp-optimize'); ?></li>
						<li><?php esc_html_e('Usually needs a cookie consent banner', 'wp-optimize'); ?></li>
					</ul>
					<a class="button wpo-analytics-card__upgrade" href="<?php echo esc_url($state['upgrade_url']); ?>" target="_blank" rel="noopener"><span class="dashicons dashicons-lock"></span><?php esc_html_e('Upgrade to Premium', 'wp-optimize'); ?></a>
				</span>
			</label>

			<?php WP_Optimize()->include_template('minify/analytics/burst-card.php', false, array('state' => $state, 'burst_selected' => $burst_selected)); ?>
		</div>

		<?php WP_Optimize()->include_template('minify/analytics/burst-panel.php', false, array('state' => $state, 'burst_selected' => $burst_selected)); ?>
	</div>

	<?php WP_Optimize()->include_template('minify/analytics/burst-success.php', false, array('state' => $state, 'show_switch_to_google' => false)); ?>
</div>
