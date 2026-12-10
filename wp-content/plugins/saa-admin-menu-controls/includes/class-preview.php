<?php
/**
 * Preview mode handler for SAA Admin Menu Controls.
 *
 * @package SAA_Admin_Menu_Controls
 */

if ( ! defined( 'ABSPATH' ) ) {
        exit;
}

/**
 * Class SAAMC_Preview
 *
 * Adds an "Exit Preview Mode" admin bar node while previewing and clears
 * preview state when the safe-mode bypass is used.
 */
class SAAMC_Preview {

        /**
         * Constructor: register hooks.
         */
        public function __construct() {
                add_action( 'admin_bar_menu', array( $this, 'add_preview_exit_node' ), 999 );
                add_action( 'admin_init', array( $this, 'maybe_clear_safe_mode' ) );
                // Enqueue the preview exit node highlight style (admin and front-end).
                add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_node_style' ) );
                add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_node_style' ) );
        }

        /**
         * Enqueue the bright highlight style for the exit-preview admin bar node.
         *
         * Attaches inline CSS to the admin-bar handle for high-visibility warning.
         *
         * @return void
         */
        public function enqueue_node_style() {
                if ( ! saamc_is_preview_mode() ) {
                        return;
                }

                // Ensure the admin-bar style is enqueued (it usually is, but be explicit).
                wp_enqueue_style( 'admin-bar' );

                // Add the preview node highlight as inline CSS.
                $css = '#wpadminbar #wp-admin-bar-saamc-exit-preview > .ab-item{background:#d63638;color:#fff;font-weight:600;}#wpadminbar #wp-admin-bar-saamc-exit-preview:hover > .ab-item{background:#b32d2e;color:#fff;}';
                wp_add_inline_style( 'admin-bar', $css );
        }

        /**
         * Add a prominent "Exit Preview Mode" node to the admin bar.
         *
         * @param WP_Admin_Bar $wp_admin_bar The admin bar instance.
         * @return void
         */
        public function add_preview_exit_node( $wp_admin_bar ) {
                if ( ! saamc_is_preview_mode() ) {
                        return;
                }

                if ( ! is_object( $wp_admin_bar ) || ! method_exists( $wp_admin_bar, 'add_node' ) ) {
                        return;
                }

                $toggle_url = wp_nonce_url(
                        add_query_arg(
                                array( 'action' => 'saamc_toggle_preview' ),
                                admin_url( 'admin-post.php' )
                        ),
                        'saamc_toggle_preview',
                        'saamc_preview_nonce'
                );

                // Show which role is currently being simulated.
                $preview_role = saamc_get_preview_role();
                $roles        = saamc_get_selectable_roles();
                $role_label   = isset( $roles[ $preview_role ] ) ? $roles[ $preview_role ] : $preview_role;

                /* translators: %s: role display name being previewed. */
                $title = sprintf( __( 'Exit Preview (%s)', 'saa-admin-menu-controls' ), $role_label );

                $wp_admin_bar->add_node(
                        array(
                                'id'    => 'saamc-exit-preview',
                                'title' => '👁 ' . esc_html( $title ),
                                'href'  => esc_url( $toggle_url ),
                                'meta'  => array(
                                        'class' => 'saamc-exit-preview-node',
                                        'title' => esc_attr__( 'You are viewing the admin as an affected role. Click to exit.', 'saa-admin-menu-controls' ),
                                ),
                        )
                );
        }

        /**
         * Clear preview meta when the safe-mode bypass parameter is present.
         *
         * @return void
         */
        public function maybe_clear_safe_mode() {
                // saamc_is_safe_mode() already clears the preview meta as a side effect.
                if ( saamc_is_safe_mode() ) {
                        update_user_meta( get_current_user_id(), 'saamc_preview', '0' );
                }
        }
}
