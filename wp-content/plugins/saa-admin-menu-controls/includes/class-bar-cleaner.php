<?php
/**
 * Admin bar cleaner for SAA Admin Menu Controls.
 *
 * @package SAA_Admin_Menu_Controls
 */

if ( ! defined( 'ABSPATH' ) ) {
        exit;
}

/**
 * Class SAAMC_Bar_Cleaner
 *
 * Removes selected admin bar nodes for affected users.
 */
class SAAMC_Bar_Cleaner {

        /**
         * Constructor: register hooks.
         */
        public function __construct() {
                // Priority 999 so all nodes are added before we remove any.
                add_action( 'wp_before_admin_bar_render', array( $this, 'remove_bar_nodes' ), 999 );
        }

        /**
         * Remove the configured admin bar nodes for affected users.
         *
         * @return void
         */
        public function remove_bar_nodes() {
                $config = saamc_get_active_role_config();
                if ( null === $config ) {
                        return;
                }

                global $wp_admin_bar;

                if ( ! is_object( $wp_admin_bar ) || ! method_exists( $wp_admin_bar, 'remove_node' ) ) {
                        return;
                }

                $hidden = isset( $config['hidden_bar_items'] ) ? (array) $config['hidden_bar_items'] : array();

                foreach ( $hidden as $node_id ) {
                        $node_id = sanitize_key( $node_id );
                        if ( '' === $node_id ) {
                                continue;
                        }
                        $wp_admin_bar->remove_node( $node_id );
                }
        }
}
