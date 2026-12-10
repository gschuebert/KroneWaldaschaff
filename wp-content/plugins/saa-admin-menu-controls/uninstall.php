<?php
/**
 * Uninstall routine for SAA Admin Menu Controls.
 *
 * Removes the plugin option and all per-user preview meta.
 *
 * @package SAA_Admin_Menu_Controls
 */

// Exit if not called by WordPress during uninstall.
if ( ! defined( 'ABSPATH' ) ) {
        exit;
}

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
        exit;
}

// Remove the single settings option.
delete_option( 'saamc_settings' );

// Remove the preview meta for every user.
//
// A direct query is intentional here: this runs only once, during uninstall,
// to purge a single meta key across all users. There is no per-user loop and
// no cache to prime, so caching helpers do not apply.
global $wpdb;

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key
$wpdb->delete(
        $wpdb->usermeta,
        array( 'meta_key' => 'saamc_preview' )
);

// Clear any cached user meta so stale values are not served.
wp_cache_flush();
