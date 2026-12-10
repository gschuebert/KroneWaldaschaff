<?php
/**
 * Plugin Name:       SAA Admin Menu Controls
 * Plugin URI:        https://wpplugins.saadigital.com/saa-admin-menu-controls/
 * Description:       Simplify the WordPress admin for clients by hiding menu items, admin bar nodes, and default dashboard widgets. Configure independent rules per role, add a friendly client dashboard, and preview safely.
 * Version:           1.0.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            SAA Digital
 * Author URI:        https://saadigital.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       saa-admin-menu-controls
 * Domain Path:       /languages
 *
 * @package SAA_Admin_Menu_Controls
 */

if ( ! defined( 'ABSPATH' ) ) {
        exit;
}

// Plugin constants.
define( 'SAAMC_VERSION', '1.0.1' );
define( 'SAAMC_PLUGIN_FILE', __FILE__ );
define( 'SAAMC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SAAMC_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'SAAMC_OPTION_KEY', 'saamc_settings' );
define( 'SAAMC_SLUG', 'saa-admin-menu-controls' );

/**
 * Activation callback: store default settings if none exist.
 *
 * @return void
 */
function saamc_activate() {
        if ( false === get_option( SAAMC_OPTION_KEY, false ) ) {
                // Schema v2: master enabled, no per-role rules configured yet.
                $defaults = array(
                        'enabled'        => true,
                        'schema_version' => 2,
                        'affected_roles' => array(),
                        'roles'          => array(),
                );

                update_option( SAAMC_OPTION_KEY, $defaults );
        }
}
register_activation_hook( __FILE__, 'saamc_activate' );

// Bootstrap the plugin once all plugins are loaded.
require_once SAAMC_PLUGIN_DIR . 'includes/class-loader.php';
add_action( 'plugins_loaded', array( 'SAAMC_Loader', 'init' ) );
