<?php
/**
 * Shared helper functions for SAA Admin Menu Controls.
 *
 * @package SAA_Admin_Menu_Controls
 */

if ( ! defined( 'ABSPATH' ) ) {
        exit;
}

/**
 * Current settings schema version.
 *
 * v1 stored a single global rule set. v2 stores an independent rule set per
 * role under settings['roles'][ $role_slug ].
 */
if ( ! defined( 'SAAMC_SCHEMA_VERSION' ) ) {
        define( 'SAAMC_SCHEMA_VERSION', 2 );
}

/**
 * Default configuration for a single role.
 *
 * @return array
 */
function saamc_get_default_role_config() {
        return array(
                'enabled'           => false,
                'menu_mode'         => 'hide', // 'hide' = hide the selected items; 'show' = keep only the selected items.
                'hidden_menu_items' => array(),
                'hidden_bar_items'  => array(),
                'dashboard'         => array(
                        'hide_default_widgets' => true,
                        'welcome_title'        => __( 'Welcome to Your Website', 'saa-admin-menu-controls' ),
                        'welcome_message'      => __( 'Use the links below to manage your site content.', 'saa-admin-menu-controls' ),
                        'quick_links'          => saamc_get_empty_quick_links(),
                        'show_help_box'        => true,
                        'help_box_text'        => __( 'Need help? Contact your website administrator.', 'saa-admin-menu-controls' ),
                ),
        );
}

/**
 * Return four empty, normalised quick-link rows.
 *
 * @return array
 */
function saamc_get_empty_quick_links() {
        $rows = array();
        for ( $i = 0; $i < 4; $i++ ) {
                $rows[] = array(
                        'label'  => '',
                        'url'    => '',
                        'target' => '_self',
                );
        }
        return $rows;
}

/**
 * Return the plugin default settings array (schema v2).
 *
 * @return array
 */
function saamc_get_default_settings() {
        return array(
                'enabled'        => true,
                'schema_version' => SAAMC_SCHEMA_VERSION,
                'affected_roles' => array(), // Derived: roles whose per-role config is enabled.
                'roles'          => array(), // slug => role config.
        );
}

/**
 * Normalise a single role config against the defaults.
 *
 * Ensures the dashboard sub-array and exactly four quick-link rows are present.
 *
 * @param array $config Raw role config.
 * @return array
 */
function saamc_normalize_role_config( $config ) {
        $defaults = saamc_get_default_role_config();
        $config   = is_array( $config ) ? $config : array();

        $out                      = wp_parse_args( $config, $defaults );
        $out['enabled']           = ! empty( $config['enabled'] );
        $out['menu_mode']         = ( isset( $config['menu_mode'] ) && 'show' === $config['menu_mode'] ) ? 'show' : 'hide';
        $out['hidden_menu_items'] = isset( $config['hidden_menu_items'] ) ? array_values( array_unique( (array) $config['hidden_menu_items'] ) ) : array();
        $out['hidden_bar_items']  = isset( $config['hidden_bar_items'] ) ? array_values( array_unique( (array) $config['hidden_bar_items'] ) ) : array();

        // Deep merge dashboard.
        $dash_saved      = ( isset( $config['dashboard'] ) && is_array( $config['dashboard'] ) ) ? $config['dashboard'] : array();
        $out['dashboard'] = wp_parse_args( $dash_saved, $defaults['dashboard'] );

        // Normalise quick links to exactly four rows.
        $saved_links = ( isset( $dash_saved['quick_links'] ) && is_array( $dash_saved['quick_links'] ) )
                ? array_values( $dash_saved['quick_links'] )
                : array();

        $quick_links = array();
        for ( $i = 0; $i < 4; $i++ ) {
                $link          = isset( $saved_links[ $i ] ) && is_array( $saved_links[ $i ] ) ? $saved_links[ $i ] : array();
                $quick_links[] = array(
                        'label'  => isset( $link['label'] ) ? (string) $link['label'] : '',
                        'url'    => isset( $link['url'] ) ? (string) $link['url'] : '',
                        'target' => ( isset( $link['target'] ) && '_blank' === $link['target'] ) ? '_blank' : '_self',
                );
        }
        $out['dashboard']['quick_links'] = $quick_links;

        $out['dashboard']['hide_default_widgets'] = ! empty( $out['dashboard']['hide_default_widgets'] );
        $out['dashboard']['show_help_box']        = ! empty( $out['dashboard']['show_help_box'] );

        return $out;
}

/**
 * Migrate a v1 (global) settings array to the v2 (per-role) shape.
 *
 * v1 stored hidden_menu_items / hidden_bar_items / dashboard globally and a
 * flat affected_roles list. We copy that single rule set into each affected
 * role so nothing is lost on upgrade.
 *
 * @param array $saved Raw saved option.
 * @return array Settings in v2 shape.
 */
function saamc_migrate_settings( $saved ) {
        $defaults = saamc_get_default_settings();
        $out      = $defaults;

        $out['enabled'] = isset( $saved['enabled'] ) ? ! empty( $saved['enabled'] ) : true;

        $old_roles     = isset( $saved['affected_roles'] ) ? (array) $saved['affected_roles'] : array();
        $old_menu      = isset( $saved['hidden_menu_items'] ) ? (array) $saved['hidden_menu_items'] : array();
        $old_bar       = isset( $saved['hidden_bar_items'] ) ? (array) $saved['hidden_bar_items'] : array();
        $old_dashboard = ( isset( $saved['dashboard'] ) && is_array( $saved['dashboard'] ) ) ? $saved['dashboard'] : array();

        foreach ( $old_roles as $slug ) {
                $slug = sanitize_key( $slug );
                if ( '' === $slug || 'administrator' === $slug ) {
                        continue;
                }

                $role_config = saamc_get_default_role_config();
                $role_config['enabled']           = true;
                $role_config['hidden_menu_items'] = $old_menu;
                $role_config['hidden_bar_items']  = $old_bar;
                if ( ! empty( $old_dashboard ) ) {
                        $role_config['dashboard'] = wp_parse_args( $old_dashboard, $role_config['dashboard'] );
                }

                $out['roles'][ $slug ] = saamc_normalize_role_config( $role_config );
        }

        $out['affected_roles'] = array_keys( $out['roles'] );
        $out['schema_version'] = SAAMC_SCHEMA_VERSION;

        return $out;
}

/**
 * Get the merged plugin settings (schema v2).
 *
 * Handles in-memory migration of legacy v1 data. Persisting the migrated shape
 * is done once by saamc_maybe_upgrade() on admin_init.
 *
 * @return array
 */
function saamc_get_settings() {
        $defaults = saamc_get_default_settings();
        $saved    = get_option( SAAMC_OPTION_KEY, array() );

        if ( ! is_array( $saved ) ) {
                $saved = array();
        }

        // Detect legacy v1 data (no schema_version, but has old global keys).
        $is_legacy = ( ! isset( $saved['schema_version'] ) )
                && ( isset( $saved['hidden_menu_items'] ) || isset( $saved['hidden_bar_items'] ) || isset( $saved['dashboard'] ) );

        if ( $is_legacy ) {
                return saamc_migrate_settings( $saved );
        }

        $settings                   = wp_parse_args( $saved, $defaults );
        $settings['enabled']        = ! empty( $settings['enabled'] );
        $settings['schema_version'] = SAAMC_SCHEMA_VERSION;

        // Normalise each stored role config.
        $roles_out   = array();
        $saved_roles = ( isset( $saved['roles'] ) && is_array( $saved['roles'] ) ) ? $saved['roles'] : array();
        foreach ( $saved_roles as $slug => $config ) {
                $slug = sanitize_key( $slug );
                if ( '' === $slug || 'administrator' === $slug ) {
                        continue;
                }
                $roles_out[ $slug ] = saamc_normalize_role_config( $config );
        }
        $settings['roles'] = $roles_out;

        // Derive affected_roles from the per-role enabled flag.
        $affected = array();
        foreach ( $roles_out as $slug => $config ) {
                if ( ! empty( $config['enabled'] ) ) {
                        $affected[] = $slug;
                }
        }
        $settings['affected_roles'] = $affected;

        return $settings;
}

/**
 * Get a single role's config, merged with defaults.
 *
 * @param string $role_slug Role slug.
 * @return array
 */
function saamc_get_role_config( $role_slug ) {
        $role_slug = sanitize_key( $role_slug );
        $settings  = saamc_get_settings();

        if ( isset( $settings['roles'][ $role_slug ] ) ) {
                return saamc_normalize_role_config( $settings['roles'][ $role_slug ] );
        }

        return saamc_get_default_role_config();
}

/**
 * Persist the migrated/normalised settings once if the stored copy is stale.
 *
 * Runs on admin_init. Idempotent: only writes when the stored schema_version
 * is missing or older than the current one.
 *
 * @return void
 */
function saamc_maybe_upgrade() {
        $saved = get_option( SAAMC_OPTION_KEY, null );

        if ( null === $saved ) {
                return;
        }

        $stored_version = ( is_array( $saved ) && isset( $saved['schema_version'] ) ) ? (int) $saved['schema_version'] : 0;

        if ( $stored_version >= SAAMC_SCHEMA_VERSION ) {
                return;
        }

        update_option( SAAMC_OPTION_KEY, saamc_get_settings() );
}

/**
 * Whether the plugin is globally enabled.
 *
 * @return bool
 */
function saamc_is_enabled() {
        $settings = saamc_get_settings();
        return ! empty( $settings['enabled'] );
}

/**
 * Whether the current user is an administrator (manage_options capability).
 *
 * @return bool
 */
function saamc_current_user_is_admin() {
        return current_user_can( 'manage_options' );
}

/**
 * Whether preview mode is active for the current admin user.
 *
 * Preview meta now stores the role slug being previewed (or '0'/'' when off).
 *
 * @return bool
 */
function saamc_is_preview_mode() {
        return '' !== saamc_get_preview_role();
}

/**
 * Return the role slug the current admin is previewing, or '' if none.
 *
 * Only meaningful for users who can manage options. The stored role must still
 * be a valid, selectable role.
 *
 * @return string
 */
function saamc_get_preview_role() {
        if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
                return '';
        }

        $value = (string) get_user_meta( get_current_user_id(), 'saamc_preview', true );

        if ( '' === $value || '0' === $value || '1' === $value ) {
                // '1' was the legacy "on" flag with no role; treat as not previewing.
                return '';
        }

        $value = sanitize_key( $value );

        $selectable = array_keys( saamc_get_selectable_roles() );
        if ( ! in_array( $value, $selectable, true ) ) {
                return '';
        }

        return $value;
}

/**
 * Whether the safe-mode bypass parameter is present for an admin.
 *
 * When safe mode is detected, the user's preview meta is cleared so admins
 * can never lock themselves out of the admin.
 *
 * @return bool
 */
function saamc_is_safe_mode() {
        if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
                return false;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only bypass switch, no data mutation beyond clearing preview.
        if ( isset( $_GET['saamc_safe'] ) && '1' === $_GET['saamc_safe'] ) {
                update_user_meta( get_current_user_id(), 'saamc_preview', '0' );
                return true;
        }

        return false;
}

/**
 * Determine the role config to apply to the current request.
 *
 * Returns the active role's config array, or null when no effects apply.
 *
 * Rules:
 * - Plugin must be enabled; user must be logged in; safe mode bypasses all.
 * - Administrators are protected UNLESS previewing a specific role.
 * - Non-admins get the config of the first of their roles that is enabled.
 *
 * @return array|null
 */
function saamc_get_active_role_config() {
        if ( ! saamc_is_enabled() || ! is_user_logged_in() ) {
                return null;
        }

        if ( saamc_is_safe_mode() ) {
                return null;
        }

        // Administrators: only affected while explicitly previewing a role.
        if ( current_user_can( 'manage_options' ) ) {
                $preview_role = saamc_get_preview_role();
                if ( '' === $preview_role ) {
                        return null;
                }
                return saamc_get_role_config( $preview_role );
        }

        // Non-admins: apply the first enabled role they hold.
        $settings   = saamc_get_settings();
        $user       = wp_get_current_user();
        $user_roles = (array) $user->roles;

        foreach ( $user_roles as $role ) {
                $role = sanitize_key( $role );
                if ( isset( $settings['roles'][ $role ] ) && ! empty( $settings['roles'][ $role ]['enabled'] ) ) {
                        return saamc_get_role_config( $role );
                }
        }

        return null;
}

/**
 * Whether the current user should have plugin effects applied.
 *
 * @return bool
 */
function saamc_is_affected_user() {
        return null !== saamc_get_active_role_config();
}

/**
 * Hardcoded list of common admin menu items (slug => label).
 *
 * @return array
 */
function saamc_get_menu_items_list() {
        return array(
                'index.php'               => __( 'Dashboard', 'saa-admin-menu-controls' ),
                'edit.php'                => __( 'Posts', 'saa-admin-menu-controls' ),
                'upload.php'              => __( 'Media', 'saa-admin-menu-controls' ),
                'edit.php?post_type=page' => __( 'Pages', 'saa-admin-menu-controls' ),
                'edit-comments.php'       => __( 'Comments', 'saa-admin-menu-controls' ),
                'themes.php'              => __( 'Appearance', 'saa-admin-menu-controls' ),
                'plugins.php'             => __( 'Plugins', 'saa-admin-menu-controls' ),
                'users.php'               => __( 'Users', 'saa-admin-menu-controls' ),
                'tools.php'               => __( 'Tools', 'saa-admin-menu-controls' ),
                'options-general.php'     => __( 'Settings', 'saa-admin-menu-controls' ),
        );
}

/**
 * Enumerate the top-level admin menu items actually registered right now.
 *
 * Reads the global $menu array, which WordPress populates during the
 * admin_menu hook. This captures menus added by third-party plugins and
 * themes (Elementor, WooCommerce, etc.) that the hardcoded list cannot know
 * about. Notification count bubbles are stripped from the labels.
 *
 * Because the settings page renders in an administrator context, this list
 * reflects the administrator's menu, which is a superset of what any client
 * role sees. Hiding an item a role never had is a harmless no-op.
 *
 * @return array slug => label map (menu_slug is the value remove_menu_page expects).
 */
function saamc_get_registered_menu_items() {
        $items = array();

        if ( empty( $GLOBALS['menu'] ) || ! is_array( $GLOBALS['menu'] ) ) {
                return $items;
        }

        foreach ( $GLOBALS['menu'] as $entry ) {
                if ( ! is_array( $entry ) || ! isset( $entry[2] ) ) {
                        continue;
                }

                $slug = (string) $entry[2];
                if ( '' === $slug || false !== strpos( $slug, 'separator' ) ) {
                        continue;
                }

                $title = isset( $entry[0] ) ? (string) $entry[0] : $slug;

                // Strip update/notification count bubbles such as
                // "Plugins <span class="update-plugins count-2">…</span>".
                $title = preg_replace( '/<span[^>]*>.*?<\/span>/s', '', $title );
                $title = trim( wp_strip_all_tags( $title ) );
                if ( '' === $title ) {
                        $title = $slug;
                }

                $items[ $slug ] = $title;
        }

        return $items;
}

/**
 * Merge the hardcoded core menu labels with the live registered menu items.
 *
 * The hardcoded map provides stable, translatable labels for core items and a
 * predictable ordering; any additional registered items (third-party plugins)
 * are appended with their real slugs so they appear as selectable choices.
 *
 * @return array slug => label map.
 */
function saamc_get_menu_choices() {
        $choices    = saamc_get_menu_items_list();
        $registered = saamc_get_registered_menu_items();

        foreach ( $registered as $slug => $label ) {
                if ( ! isset( $choices[ $slug ] ) ) {
                        $choices[ $slug ] = $label;
                }
        }

        return $choices;
}

/**
 * Hardcoded list of common admin bar nodes (node ID => label).
 *
 * @return array
 */
function saamc_get_bar_items_list() {
        return array(
                'wp-logo'     => __( 'WordPress Logo', 'saa-admin-menu-controls' ),
                'site-name'   => __( 'Site Name', 'saa-admin-menu-controls' ),
                'my-account'  => __( 'My Account', 'saa-admin-menu-controls' ),
                'updates'     => __( 'Updates', 'saa-admin-menu-controls' ),
                'comments'    => __( 'Comments', 'saa-admin-menu-controls' ),
                'new-content' => __( '+ New', 'saa-admin-menu-controls' ),
                'customize'   => __( 'Customize', 'saa-admin-menu-controls' ),
        );
}

/**
 * Return all editable roles except administrator.
 *
 * @return array Associative array of role slug => display name.
 */
function saamc_get_selectable_roles() {
        if ( ! function_exists( 'get_editable_roles' ) ) {
                require_once ABSPATH . 'wp-admin/includes/user.php';
        }

        $roles  = get_editable_roles();
        $output = array();

        foreach ( $roles as $slug => $details ) {
                if ( 'administrator' === $slug ) {
                        continue;
                }
                $output[ $slug ] = translate_user_role( $details['name'] );
        }

        return $output;
}
