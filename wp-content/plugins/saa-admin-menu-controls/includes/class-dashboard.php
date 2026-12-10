<?php
/**
 * Dashboard customiser for SAA Admin Menu Controls.
 *
 * @package SAA_Admin_Menu_Controls
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SAAMC_Dashboard
 *
 * Removes default dashboard widgets and adds a friendly client widget
 * for affected users, using each role's own dashboard configuration.
 */
class SAAMC_Dashboard {

	/**
	 * Constructor: register hooks.
	 */
	public function __construct() {
		add_action( 'wp_dashboard_setup', array( $this, 'setup_dashboard' ), 999 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_widget_styles' ) );
	}

	/**
	 * Enqueue the client widget styles on the dashboard for affected users.
	 *
	 * @param string $hook Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_widget_styles( $hook ) {
		if ( 'index.php' !== $hook ) {
			return;
		}

		if ( null === saamc_get_active_role_config() ) {
			return;
		}

		wp_enqueue_style( 'dashicons' );
		wp_enqueue_style(
			'saamc-admin',
			SAAMC_PLUGIN_URL . 'admin/css/admin.css',
			array( 'dashicons' ),
			SAAMC_VERSION
		);
	}

	/**
	 * Configure the dashboard for affected users.
	 *
	 * @return void
	 */
	public function setup_dashboard() {
		$config = saamc_get_active_role_config();
		if ( null === $config ) {
			return;
		}

		$dashboard = $config['dashboard'];

		if ( ! empty( $dashboard['hide_default_widgets'] ) ) {
			$this->remove_default_widgets();
		}

		wp_add_dashboard_widget(
			'saamc_client_dashboard',
			esc_html( $dashboard['welcome_title'] ),
			array( $this, 'render_widget' )
		);
	}

	/**
	 * Remove the known core dashboard widgets from all column contexts.
	 *
	 * @return void
	 */
	protected function remove_default_widgets() {
		$widgets = array(
			'dashboard_activity',
			'dashboard_right_now',
			'dashboard_quick_press',
			'dashboard_primary',
			'dashboard_secondary',
			'dashboard_site_health',
			'dashboard_php_nag',
			'dashboard_incoming_links',
			'dashboard_recent_comments',
			'dashboard_recent_drafts',
			'dashboard_plugins',
		);

		$contexts = array( 'normal', 'side', 'column3', 'column4' );

		foreach ( $widgets as $widget_id ) {
			foreach ( $contexts as $context ) {
				remove_meta_box( $widget_id, 'dashboard', $context );
			}
		}
	}

	/**
	 * Render the client dashboard widget via the view file.
	 *
	 * @return void
	 */
	public function render_widget() {
		$config = saamc_get_active_role_config();
		if ( null === $config ) {
			return;
		}

		$dashboard = $config['dashboard'];

		require SAAMC_PLUGIN_DIR . 'admin/views/dashboard-widget.php';
	}
}
