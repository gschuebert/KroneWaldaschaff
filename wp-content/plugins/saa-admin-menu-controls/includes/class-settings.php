<?php
/**
 * Settings page and save logic for SAA Admin Menu Controls.
 *
 * @package SAA_Admin_Menu_Controls
 */

if ( ! defined( 'ABSPATH' ) ) {
        exit;
}

/**
 * Class SAAMC_Settings
 *
 * Registers the settings page, enqueues admin assets, and handles the
 * nonce-protected save and preview-toggle actions. Rules are stored
 * independently per role (schema v2).
 */
class SAAMC_Settings {

        /**
         * Hook suffix for the settings page.
         *
         * @var string
         */
        protected $hook_suffix = '';

        /**
         * Constructor: register hooks.
         */
        public function __construct() {
                add_action( 'admin_menu', array( $this, 'register_settings_page' ) );
                add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
                add_action( 'admin_post_saamc_save_settings', array( $this, 'handle_save' ) );
                add_action( 'admin_post_saamc_toggle_preview', array( $this, 'handle_preview_toggle' ) );
                add_action( 'admin_notices', array( $this, 'maybe_show_notices' ) );
        }

        /**
         * Register the settings submenu page under Settings.
         *
         * @return void
         */
        public function register_settings_page() {
                $this->hook_suffix = add_submenu_page(
                        'options-general.php',
                        __( 'SAA Admin Menu Controls', 'saa-admin-menu-controls' ),
                        __( 'SAA Admin Menu Controls', 'saa-admin-menu-controls' ),
                        'manage_options',
                        'saa-admin-menu-controls',
                        array( $this, 'render_settings_page' )
                );
        }

        /**
         * Enqueue admin CSS and JS only on the settings page.
         *
         * @param string $hook Current admin page hook suffix.
         * @return void
         */
        public function enqueue_assets( $hook ) {
                if ( empty( $this->hook_suffix ) || $hook !== $this->hook_suffix ) {
                        return;
                }

                wp_enqueue_style( 'dashicons' );
                wp_enqueue_style(
                        'saamc-admin',
                        SAAMC_PLUGIN_URL . 'admin/css/admin.css',
                        array( 'dashicons' ),
                        SAAMC_VERSION
                );

                wp_enqueue_script(
                        'saamc-admin',
                        SAAMC_PLUGIN_URL . 'admin/js/admin.js',
                        array(),
                        SAAMC_VERSION,
                        true
                );
        }

        /**
         * Render the settings page via the view file.
         *
         * @return void
         */
        public function render_settings_page() {
                if ( ! current_user_can( 'manage_options' ) ) {
                        wp_die( esc_html__( 'You do not have permission to access this page.', 'saa-admin-menu-controls' ) );
                }

                $settings     = saamc_get_settings();
                $roles        = saamc_get_selectable_roles();
                $menu_items   = saamc_get_menu_choices();
                $bar_items    = saamc_get_bar_items_list();
                $preview_role = saamc_get_preview_role();
                $is_preview   = ( '' !== $preview_role );

                require SAAMC_PLUGIN_DIR . 'admin/views/settings-page.php';
        }

        /**
         * Separate custom (non-hardcoded) menu slugs for the textarea display.
         *
         * @param array $hidden     Saved hidden menu slugs for a role.
         * @param array $menu_items Hardcoded menu item map.
         * @return array
         */
        public function extract_custom_menu_slugs( $hidden, $menu_items ) {
                $known  = array_keys( $menu_items );
                $custom = array();

                foreach ( (array) $hidden as $slug ) {
                        if ( ! in_array( $slug, $known, true ) ) {
                                $custom[] = $slug;
                        }
                }

                return $custom;
        }

        /**
         * Handle the settings save request.
         *
         * @return void
         */
        public function handle_save() {
                check_admin_referer( 'saamc_save_settings', 'saamc_nonce' );

                if ( ! current_user_can( 'manage_options' ) ) {
                        wp_die( esc_html__( 'You do not have permission to perform this action.', 'saa-admin-menu-controls' ) );
                }

                $raw   = wp_unslash( $_POST );
                $clean = $this->sanitize_settings( $raw );

                update_option( SAAMC_OPTION_KEY, $clean );

                wp_safe_redirect(
                        add_query_arg(
                                array(
                                        'page'      => 'saa-admin-menu-controls',
                                        'saamc_saved' => '1',
                                ),
                                admin_url( 'options-general.php' )
                        )
                );
                exit;
        }

        /**
         * Sanitize the full per-role settings payload.
         *
         * Expected shape: $raw['saamc']['enabled'] and
         * $raw['saamc']['roles'][ $slug ][ ... ].
         *
         * @param array $raw Raw, unslashed POST data.
         * @return array
         */
        protected function sanitize_settings( $raw ) {
                $clean            = saamc_get_default_settings();
                $payload          = ( isset( $raw['saamc'] ) && is_array( $raw['saamc'] ) ) ? $raw['saamc'] : array();
                $selectable       = array_keys( saamc_get_selectable_roles() );
                $valid_bar_ids    = array_keys( saamc_get_bar_items_list() );

                // Master on/off toggle.
                $clean['enabled'] = ! empty( $payload['enabled'] );

                $roles_in  = ( isset( $payload['roles'] ) && is_array( $payload['roles'] ) ) ? $payload['roles'] : array();
                $roles_out = array();
                $affected  = array();

                foreach ( $roles_in as $slug => $role_raw ) {
                        $slug = sanitize_key( $slug );
                        if ( '' === $slug || 'administrator' === $slug || ! in_array( $slug, $selectable, true ) ) {
                                continue;
                        }
                        if ( ! is_array( $role_raw ) ) {
                                continue;
                        }

                        $role_clean            = saamc_get_default_role_config();
                        $role_clean['enabled'] = ! empty( $role_raw['enabled'] );

                        // Menu mode: 'show' keeps only the selected items, 'hide' (default) hides them.
                        $role_clean['menu_mode'] = ( isset( $role_raw['menu_mode'] ) && 'show' === $role_raw['menu_mode'] ) ? 'show' : 'hide';

                        // Selected menu items: checkbox slugs (core + dynamically registered) plus
                        // custom textarea slugs. Slugs are validated as plain text — they are only
                        // ever passed to remove_menu_page, so an unknown slug is a harmless no-op.
                        $hidden_menus  = array();
                        $checked_menus = isset( $role_raw['hidden_menu_items'] ) ? (array) $role_raw['hidden_menu_items'] : array();
                        foreach ( $checked_menus as $menu_slug ) {
                                $menu_slug = sanitize_text_field( $menu_slug );
                                if ( '' !== $menu_slug ) {
                                        $hidden_menus[] = $menu_slug;
                                }
                        }
                        if ( ! empty( $role_raw['custom_menu_slugs'] ) ) {
                                $lines = preg_split( '/[\r\n]+/', (string) $role_raw['custom_menu_slugs'] );
                                foreach ( $lines as $line ) {
                                        $line = sanitize_text_field( trim( $line ) );
                                        if ( '' !== $line ) {
                                                $hidden_menus[] = $line;
                                        }
                                }
                        }
                        $role_clean['hidden_menu_items'] = array_values( array_unique( $hidden_menus ) );

                        // Hidden admin bar nodes.
                        $hidden_bars  = array();
                        $checked_bars = isset( $role_raw['hidden_bar_items'] ) ? (array) $role_raw['hidden_bar_items'] : array();
                        foreach ( $checked_bars as $node ) {
                                $node = sanitize_key( $node );
                                if ( in_array( $node, $valid_bar_ids, true ) ) {
                                        $hidden_bars[] = $node;
                                }
                        }
                        $role_clean['hidden_bar_items'] = array_values( array_unique( $hidden_bars ) );

                        // Dashboard.
                        $dash_in = ( isset( $role_raw['dashboard'] ) && is_array( $role_raw['dashboard'] ) ) ? $role_raw['dashboard'] : array();

                        $role_clean['dashboard']['hide_default_widgets'] = ! empty( $dash_in['hide_default_widgets'] );
                        $role_clean['dashboard']['welcome_title']        = isset( $dash_in['welcome_title'] )
                                ? sanitize_text_field( $dash_in['welcome_title'] )
                                : $role_clean['dashboard']['welcome_title'];
                        $role_clean['dashboard']['welcome_message'] = isset( $dash_in['welcome_message'] )
                                ? wp_kses_post( $dash_in['welcome_message'] )
                                : $role_clean['dashboard']['welcome_message'];
                        $role_clean['dashboard']['show_help_box'] = ! empty( $dash_in['show_help_box'] );
                        $role_clean['dashboard']['help_box_text'] = isset( $dash_in['help_box_text'] )
                                ? sanitize_textarea_field( $dash_in['help_box_text'] )
                                : $role_clean['dashboard']['help_box_text'];

                        // Quick links: exactly four normalised rows.
                        $links_in    = ( isset( $dash_in['quick_links'] ) && is_array( $dash_in['quick_links'] ) )
                                ? array_values( $dash_in['quick_links'] )
                                : array();
                        $quick_links = array();
                        for ( $i = 0; $i < 4; $i++ ) {
                                $row           = isset( $links_in[ $i ] ) && is_array( $links_in[ $i ] ) ? $links_in[ $i ] : array();
                                $label         = isset( $row['label'] ) ? sanitize_text_field( $row['label'] ) : '';
                                $url           = isset( $row['url'] ) ? esc_url_raw( trim( $row['url'] ) ) : '';
                                $target        = ( isset( $row['target'] ) && '_blank' === $row['target'] ) ? '_blank' : '_self';
                                $quick_links[] = array(
                                        'label'  => $label,
                                        'url'    => $url,
                                        'target' => $target,
                                );
                        }
                        $role_clean['dashboard']['quick_links'] = $quick_links;

                        $roles_out[ $slug ] = $role_clean;

                        if ( $role_clean['enabled'] ) {
                                $affected[] = $slug;
                        }
                }

                $clean['roles']          = $roles_out;
                $clean['affected_roles'] = array_values( array_unique( $affected ) );
                $clean['schema_version'] = SAAMC_SCHEMA_VERSION;

                return $clean;
        }

        /**
         * Handle the preview-mode toggle request.
         *
         * Accepts an optional role to preview via saamc_role. Entering preview stores
         * the role slug in user meta; exiting stores '0'.
         *
         * @return void
         */
        public function handle_preview_toggle() {
                check_admin_referer( 'saamc_toggle_preview', 'saamc_preview_nonce' );

                if ( ! current_user_can( 'manage_options' ) ) {
                        wp_die( esc_html__( 'You do not have permission to perform this action.', 'saa-admin-menu-controls' ) );
                }

                $user_id = get_current_user_id();

                $requested_role = '';
                if ( isset( $_REQUEST['saamc_role'] ) ) {
                        $requested_role = sanitize_key( wp_unslash( $_REQUEST['saamc_role'] ) );
                }

                $selectable   = array_keys( saamc_get_selectable_roles() );
                $current_role = saamc_get_preview_role();

                if ( '' !== $requested_role && in_array( $requested_role, $selectable, true ) && $requested_role !== $current_role ) {
                        // Enter (or switch) preview for the requested role.
                        update_user_meta( $user_id, 'saamc_preview', $requested_role );
                } else {
                        // Exit preview.
                        update_user_meta( $user_id, 'saamc_preview', '0' );
                }

                wp_safe_redirect(
                        add_query_arg(
                                array( 'page' => 'saa-admin-menu-controls' ),
                                admin_url( 'options-general.php' )
                        )
                );
                exit;
        }

        /**
         * Show an admin notice after a successful save.
         *
         * @return void
         */
        public function maybe_show_notices() {
                if ( empty( $this->hook_suffix ) ) {
                        return;
                }

                $screen = get_current_screen();
                if ( ! $screen || $screen->id !== $this->hook_suffix ) {
                        return;
                }

                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display flag set by our own redirect.
                if ( isset( $_GET['saamc_saved'] ) && '1' === $_GET['saamc_saved'] ) {
                        printf(
                                '<div class="notice notice-success is-dismissible"><p>%s</p></div>',
                                esc_html__( 'Settings saved.', 'saa-admin-menu-controls' )
                        );
                }
        }
}
