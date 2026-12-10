<?php
/**
 * Settings page view for SAA Admin Menu Controls.
 *
 * Expects the following variables from SAAMC_Settings::render_settings_page():
 *
 * @var array  $settings     Full settings array (schema v2).
 * @var array  $roles        slug => display name (selectable roles).
 * @var array  $menu_items   slug => label (hardcoded menu items).
 * @var array  $bar_items    node id => label (hardcoded admin bar items).
 * @var string $preview_role Role currently being previewed ('' if none).
 * @var bool   $is_preview   Whether preview mode is active.
 *
 * @package SAA_Admin_Menu_Controls
 */

if ( ! defined( 'ABSPATH' ) ) {
        exit;
}

$saamc_save_url    = admin_url( 'admin-post.php' );
$saamc_enabled     = ! empty( $settings['enabled'] );
$saamc_role_slugs  = array_keys( $roles );
$saamc_settings_obj = SAAMC_Loader::get( 'SAAMC_Settings' );
?>
<div class="wrap saamc-wrap<?php echo $saamc_enabled ? '' : ' saamc-is-disabled'; ?>">
        <h1 class="screen-reader-text"><?php esc_html_e( 'SAA Admin Menu Controls Settings', 'saa-admin-menu-controls' ); ?></h1>

        <form method="post" action="<?php echo esc_url( $saamc_save_url ); ?>" class="saamc-form" id="saamc-settings-form">
                <input type="hidden" name="action" value="saamc_save_settings" />
                <?php wp_nonce_field( 'saamc_save_settings', 'saamc_nonce' ); ?>

                <!-- Hero header -->
                <header class="saamc-hero">
                        <div class="saamc-hero__brand">
                                <img src="<?php echo esc_url( SAAMC_PLUGIN_URL . 'admin/images/logo.png' ); ?>" alt="" class="saamc-hero__logo" aria-hidden="true" width="48" height="48" />
                                <div class="saamc-hero__titles">
                                        <h2 class="saamc-hero__title">
                                                <?php esc_html_e( 'SAA Admin Menu Controls', 'saa-admin-menu-controls' ); ?>
                                                <span class="saamc-badge">v<?php echo esc_html( SAAMC_VERSION ); ?></span>
                                        </h2>
                                        <p class="saamc-hero__tagline"><?php esc_html_e( 'Give every client role a calm, focused, tailor-made WordPress admin.', 'saa-admin-menu-controls' ); ?></p>
                                </div>
                        </div>
                        <div class="saamc-hero__actions">
                                <label class="saamc-switch" title="<?php esc_attr_e( 'Master on/off switch', 'saa-admin-menu-controls' ); ?>">
                                        <input type="checkbox" name="saamc[enabled]" value="1" id="saamc-master-toggle" <?php checked( $saamc_enabled ); ?> />
                                        <span class="saamc-slider" aria-hidden="true"></span>
                                        <span class="saamc-switch__label"><?php esc_html_e( 'Plugin enabled', 'saa-admin-menu-controls' ); ?></span>
                                </label>
                                <button type="submit" class="button button-primary button-hero saamc-save-btn"><?php esc_html_e( 'Save Changes', 'saa-admin-menu-controls' ); ?></button>
                        </div>
                </header>

                <!-- Tab navigation -->
                <nav class="saamc-tabs" role="tablist" aria-label="<?php esc_attr_e( 'SAA Admin Menu Controls sections', 'saa-admin-menu-controls' ); ?>">
                        <button type="button" class="saamc-tab" role="tab" data-saamc-tab="general" id="saamc-tab-general" aria-controls="saamc-panel-general" aria-selected="true">
                                <span class="dashicons dashicons-admin-settings" aria-hidden="true"></span>
                                <?php esc_html_e( 'General', 'saa-admin-menu-controls' ); ?>
                        </button>
                        <?php foreach ( $roles as $slug => $label ) : ?>
                                <?php $saamc_role_enabled = ! empty( $settings['roles'][ $slug ]['enabled'] ); ?>
                                <button type="button" class="saamc-tab" role="tab" data-saamc-tab="role-<?php echo esc_attr( $slug ); ?>" id="saamc-tab-role-<?php echo esc_attr( $slug ); ?>" aria-controls="saamc-panel-role-<?php echo esc_attr( $slug ); ?>" aria-selected="false">
                                        <span class="saamc-dot<?php echo $saamc_role_enabled ? ' is-on' : ''; ?>" data-saamc-dot-for="<?php echo esc_attr( $slug ); ?>" aria-hidden="true"></span>
                                        <?php echo esc_html( $label ); ?>
                                </button>
                        <?php endforeach; ?>
                        <button type="button" class="saamc-tab" role="tab" data-saamc-tab="preview" id="saamc-tab-preview" aria-controls="saamc-panel-preview" aria-selected="false">
                                <span class="dashicons dashicons-visibility" aria-hidden="true"></span>
                                <?php esc_html_e( 'Preview', 'saa-admin-menu-controls' ); ?>
                        </button>
                </nav>

                <div class="saamc-panels">

                        <!-- ============ GENERAL PANEL ============ -->
                        <section class="saamc-panel is-active" id="saamc-panel-general" role="tabpanel" aria-labelledby="saamc-tab-general" data-saamc-panel="general">
                                <div class="saamc-card">
                                        <h3 class="saamc-card__title"><span class="dashicons dashicons-admin-generic" aria-hidden="true"></span> <?php esc_html_e( 'How it works', 'saa-admin-menu-controls' ); ?></h3>
                                        <p class="saamc-muted"><?php esc_html_e( 'Pick a role tab above and switch on “simplified admin” for that role. Each role gets its own independent set of hidden menus, hidden toolbar items, and its own client dashboard. Administrators are never affected unless they use Preview.', 'saa-admin-menu-controls' ); ?></p>

                                        <div class="saamc-callout saamc-callout--info">
                                                <span class="dashicons dashicons-shield-alt" aria-hidden="true"></span>
                                                <div>
                                                        <strong><?php esc_html_e( 'Lockout protection', 'saa-admin-menu-controls' ); ?></strong>
                                                        <p><?php
                                                                printf(
                                                                        /* translators: %s: safe-mode query string. */
                                                                        esc_html__( 'If a setting ever hides something you need, add %s to any admin URL. Safe mode instantly disables all effects and exits preview for administrators.', 'saa-admin-menu-controls' ),
                                                                        '<code>?saamc_safe=1</code>'
                                                                );
                                                        ?></p>
                                                </div>
                                        </div>
                                </div>

                                <div class="saamc-card">
                                        <h3 class="saamc-card__title"><span class="dashicons dashicons-groups" aria-hidden="true"></span> <?php esc_html_e( 'Role overview', 'saa-admin-menu-controls' ); ?></h3>
                                        <div class="saamc-role-grid">
                                                <?php foreach ( $roles as $slug => $label ) : ?>
                                                        <?php $saamc_role_enabled = ! empty( $settings['roles'][ $slug ]['enabled'] ); ?>
                                                        <button type="button" class="saamc-role-chip<?php echo $saamc_role_enabled ? ' is-on' : ''; ?>" data-saamc-goto="role-<?php echo esc_attr( $slug ); ?>">
                                                                <span class="saamc-dot<?php echo $saamc_role_enabled ? ' is-on' : ''; ?>" aria-hidden="true"></span>
                                                                <span class="saamc-role-chip__name"><?php echo esc_html( $label ); ?></span>
                                                                <span class="saamc-role-chip__state"><?php echo $saamc_role_enabled ? esc_html__( 'Simplified', 'saa-admin-menu-controls' ) : esc_html__( 'Default admin', 'saa-admin-menu-controls' ); ?></span>
                                                        </button>
                                                <?php endforeach; ?>
                                        </div>
                                </div>
                        </section>

                        <!-- ============ PER-ROLE PANELS ============ -->
                        <?php
                        foreach ( $roles as $slug => $label ) :
                                $saamc_role     = isset( $settings['roles'][ $slug ] ) ? saamc_normalize_role_config( $settings['roles'][ $slug ] ) : saamc_get_default_role_config();
                                $saamc_base     = 'saamc[roles][' . $slug . ']';
                                $saamc_dash     = $saamc_role['dashboard'];
                                $saamc_custom   = $saamc_settings_obj ? $saamc_settings_obj->extract_custom_menu_slugs( $saamc_role['hidden_menu_items'], $menu_items ) : array();
                                $saamc_menu_mode = ( isset( $saamc_role['menu_mode'] ) && 'show' === $saamc_role['menu_mode'] ) ? 'show' : 'hide';
                                ?>
                                <section class="saamc-panel" id="saamc-panel-role-<?php echo esc_attr( $slug ); ?>" role="tabpanel" aria-labelledby="saamc-tab-role-<?php echo esc_attr( $slug ); ?>" data-saamc-panel="role-<?php echo esc_attr( $slug ); ?>">

                                        <div class="saamc-card saamc-card--accent">
                                                <div class="saamc-role-header">
                                                        <div>
                                                                <h3 class="saamc-card__title"><?php echo esc_html( $label ); ?></h3>
                                                                <p class="saamc-muted"><?php esc_html_e( 'These rules apply only to users with this role.', 'saa-admin-menu-controls' ); ?></p>
                                                        </div>
                                                        <label class="saamc-switch saamc-switch--lg">
                                                                <input type="checkbox" name="<?php echo esc_attr( $saamc_base ); ?>[enabled]" value="1" data-saamc-role-toggle="<?php echo esc_attr( $slug ); ?>" <?php checked( ! empty( $saamc_role['enabled'] ) ); ?> />
                                                                <span class="saamc-slider" aria-hidden="true"></span>
                                                                <span class="saamc-switch__label"><?php esc_html_e( 'Enable simplified admin', 'saa-admin-menu-controls' ); ?></span>
                                                        </label>
                                                </div>
                                        </div>

                                        <!-- Admin Menu -->
                                        <div class="saamc-card">
                                                <h3 class="saamc-card__title"><span class="dashicons dashicons-menu" aria-hidden="true"></span> <?php esc_html_e( 'Admin Menu', 'saa-admin-menu-controls' ); ?></h3>

                                                <div class="saamc-segmented" role="radiogroup" aria-label="<?php esc_attr_e( 'Menu selection mode', 'saa-admin-menu-controls' ); ?>">
                                                        <label class="saamc-seg<?php echo 'hide' === $saamc_menu_mode ? ' is-active' : ''; ?>">
                                                                <input type="radio" name="<?php echo esc_attr( $saamc_base ); ?>[menu_mode]" value="hide" <?php checked( $saamc_menu_mode, 'hide' ); ?> />
                                                                <span class="dashicons dashicons-hidden" aria-hidden="true"></span>
                                                                <span class="saamc-seg__label"><?php esc_html_e( 'Hide selected', 'saa-admin-menu-controls' ); ?></span>
                                                        </label>
                                                        <label class="saamc-seg<?php echo 'show' === $saamc_menu_mode ? ' is-active' : ''; ?>">
                                                                <input type="radio" name="<?php echo esc_attr( $saamc_base ); ?>[menu_mode]" value="show" <?php checked( $saamc_menu_mode, 'show' ); ?> />
                                                                <span class="dashicons dashicons-visibility" aria-hidden="true"></span>
                                                                <span class="saamc-seg__label"><?php esc_html_e( 'Show only selected', 'saa-admin-menu-controls' ); ?></span>
                                                        </label>
                                                </div>

                                                <p class="saamc-muted"><?php esc_html_e( 'Tick the menu items below. In “Hide selected” mode the ticked items are removed; in “Show only selected” mode everything except the ticked items is removed. The Dashboard always stays visible in “Show only” mode.', 'saa-admin-menu-controls' ); ?></p>
                                                <div class="saamc-chip-grid">
                                                        <?php foreach ( $menu_items as $item_slug => $item_label ) : ?>
                                                                <?php $saamc_checked = in_array( $item_slug, $saamc_role['hidden_menu_items'], true ); ?>
                                                                <label class="saamc-optchip<?php echo $saamc_checked ? ' is-checked' : ''; ?>">
                                                                        <input type="checkbox" name="<?php echo esc_attr( $saamc_base ); ?>[hidden_menu_items][]" value="<?php echo esc_attr( $item_slug ); ?>" <?php checked( $saamc_checked ); ?> />
                                                                        <span class="saamc-optchip__name"><?php echo esc_html( $item_label ); ?></span>
                                                                </label>
                                                        <?php endforeach; ?>
                                                </div>
                                                <details class="saamc-details">
                                                        <summary><?php esc_html_e( 'Advanced: custom menu slugs', 'saa-admin-menu-controls' ); ?></summary>
                                                        <p class="saamc-muted"><?php esc_html_e( 'One slug per line, e.g. edit.php?post_type=product or a plugin page slug. Useful for custom post types and third-party menus.', 'saa-admin-menu-controls' ); ?></p>
                                                        <textarea name="<?php echo esc_attr( $saamc_base ); ?>[custom_menu_slugs]" rows="3" class="large-text code" placeholder="edit.php?post_type=product"><?php echo esc_textarea( implode( "\n", $saamc_custom ) ); ?></textarea>
                                                </details>
                                                <p class="saamc-warning"><span class="dashicons dashicons-warning" aria-hidden="true"></span> <?php esc_html_e( 'Hiding “Settings” also hides this page from the menu for that role, but you can always reach it via its direct URL.', 'saa-admin-menu-controls' ); ?></p>
                                        </div>

                                        <!-- Admin Bar -->
                                        <div class="saamc-card">
                                                <h3 class="saamc-card__title"><span class="dashicons dashicons-admin-tools" aria-hidden="true"></span> <?php esc_html_e( 'Admin Bar', 'saa-admin-menu-controls' ); ?></h3>
                                                <p class="saamc-muted"><?php esc_html_e( 'Tick the top toolbar items to hide for this role.', 'saa-admin-menu-controls' ); ?></p>
                                                <div class="saamc-chip-grid">
                                                        <?php foreach ( $bar_items as $node_id => $node_label ) : ?>
                                                                <?php $saamc_checked = in_array( $node_id, $saamc_role['hidden_bar_items'], true ); ?>
                                                                <label class="saamc-optchip<?php echo $saamc_checked ? ' is-checked' : ''; ?>">
                                                                        <input type="checkbox" name="<?php echo esc_attr( $saamc_base ); ?>[hidden_bar_items][]" value="<?php echo esc_attr( $node_id ); ?>" <?php checked( $saamc_checked ); ?> />
                                                                        <span class="saamc-optchip__name"><?php echo esc_html( $node_label ); ?></span>
                                                                </label>
                                                        <?php endforeach; ?>
                                                </div>
                                        </div>

                                        <!-- Client Dashboard -->
                                        <div class="saamc-card">
                                                <h3 class="saamc-card__title"><span class="dashicons dashicons-welcome-widgets-menus" aria-hidden="true"></span> <?php esc_html_e( 'Client Dashboard', 'saa-admin-menu-controls' ); ?></h3>

                                                <label class="saamc-switch saamc-field-row">
                                                        <input type="checkbox" name="<?php echo esc_attr( $saamc_base ); ?>[dashboard][hide_default_widgets]" value="1" <?php checked( ! empty( $saamc_dash['hide_default_widgets'] ) ); ?> />
                                                        <span class="saamc-slider" aria-hidden="true"></span>
                                                        <span class="saamc-switch__label"><?php esc_html_e( 'Hide the default WordPress dashboard widgets', 'saa-admin-menu-controls' ); ?></span>
                                                </label>

                                                <div class="saamc-field">
                                                        <label class="saamc-label" for="saamc-<?php echo esc_attr( $slug ); ?>-title"><?php esc_html_e( 'Welcome title', 'saa-admin-menu-controls' ); ?></label>
                                                        <input type="text" class="regular-text" id="saamc-<?php echo esc_attr( $slug ); ?>-title" name="<?php echo esc_attr( $saamc_base ); ?>[dashboard][welcome_title]" value="<?php echo esc_attr( $saamc_dash['welcome_title'] ); ?>" />
                                                </div>

                                                <div class="saamc-field">
                                                        <label class="saamc-label" for="saamc-<?php echo esc_attr( $slug ); ?>-msg"><?php esc_html_e( 'Welcome message', 'saa-admin-menu-controls' ); ?></label>
                                                        <textarea class="large-text" rows="3" id="saamc-<?php echo esc_attr( $slug ); ?>-msg" name="<?php echo esc_attr( $saamc_base ); ?>[dashboard][welcome_message]"><?php echo esc_textarea( $saamc_dash['welcome_message'] ); ?></textarea>
                                                        <p class="saamc-muted"><?php esc_html_e( 'Basic HTML is allowed (links, bold, lists).', 'saa-admin-menu-controls' ); ?></p>
                                                </div>

                                                <div class="saamc-field">
                                                        <span class="saamc-label"><?php esc_html_e( 'Quick links (up to 4)', 'saa-admin-menu-controls' ); ?></span>
                                                        <div class="saamc-links">
                                                                <?php for ( $i = 0; $i < 4; $i++ ) : ?>
                                                                        <?php
                                                                        $saamc_link = isset( $saamc_dash['quick_links'][ $i ] ) ? $saamc_dash['quick_links'][ $i ] : array(
                                                                                'label'  => '',
                                                                                'url'    => '',
                                                                                'target' => '_self',
                                                                        );
                                                                        $saamc_link_base = $saamc_base . '[dashboard][quick_links][' . $i . ']';
                                                                        ?>
                                                                        <div class="saamc-link-row">
                                                                                <span class="saamc-link-row__num"><?php echo esc_html( $i + 1 ); ?></span>
                                                                                <input type="text" class="saamc-link-label" name="<?php echo esc_attr( $saamc_link_base ); ?>[label]" value="<?php echo esc_attr( $saamc_link['label'] ); ?>" placeholder="<?php esc_attr_e( 'Link label', 'saa-admin-menu-controls' ); ?>" />
                                                                                <input type="url" class="saamc-link-url" name="<?php echo esc_attr( $saamc_link_base ); ?>[url]" value="<?php echo esc_attr( $saamc_link['url'] ); ?>" placeholder="https://example.com/page" />
                                                                                <select class="saamc-link-target" name="<?php echo esc_attr( $saamc_link_base ); ?>[target]">
                                                                                        <option value="_self" <?php selected( $saamc_link['target'], '_self' ); ?>><?php esc_html_e( 'Same tab', 'saa-admin-menu-controls' ); ?></option>
                                                                                        <option value="_blank" <?php selected( $saamc_link['target'], '_blank' ); ?>><?php esc_html_e( 'New tab', 'saa-admin-menu-controls' ); ?></option>
                                                                                </select>
                                                                        </div>
                                                                <?php endfor; ?>
                                                        </div>
                                                </div>

                                                <label class="saamc-switch saamc-field-row">
                                                        <input type="checkbox" name="<?php echo esc_attr( $saamc_base ); ?>[dashboard][show_help_box]" value="1" <?php checked( ! empty( $saamc_dash['show_help_box'] ) ); ?> />
                                                        <span class="saamc-slider" aria-hidden="true"></span>
                                                        <span class="saamc-switch__label"><?php esc_html_e( 'Show a help / support box', 'saa-admin-menu-controls' ); ?></span>
                                                </label>

                                                <div class="saamc-field">
                                                        <label class="saamc-label" for="saamc-<?php echo esc_attr( $slug ); ?>-help"><?php esc_html_e( 'Help box text', 'saa-admin-menu-controls' ); ?></label>
                                                        <textarea class="large-text" rows="2" id="saamc-<?php echo esc_attr( $slug ); ?>-help" name="<?php echo esc_attr( $saamc_base ); ?>[dashboard][help_box_text]"><?php echo esc_textarea( $saamc_dash['help_box_text'] ); ?></textarea>
                                                </div>
                                        </div>
                                </section>
                        <?php endforeach; ?>

                </div><!-- .saamc-panels -->

                <!-- Sticky save bar -->
                <div class="saamc-savebar">
                        <span class="saamc-savebar__hint dashicons dashicons-saved" aria-hidden="true"></span>
                        <span class="saamc-savebar__text"><?php esc_html_e( 'Changes apply to every role once you save.', 'saa-admin-menu-controls' ); ?></span>
                        <button type="submit" class="button button-primary saamc-save-btn"><?php esc_html_e( 'Save Changes', 'saa-admin-menu-controls' ); ?></button>
                </div>
        </form>

        <!-- ============ PREVIEW PANEL (separate form / action) ============ -->
        <section class="saamc-panel" id="saamc-panel-preview" role="tabpanel" aria-labelledby="saamc-tab-preview" data-saamc-panel="preview">
                <div class="saamc-card saamc-card--preview">
                        <h3 class="saamc-card__title"><span class="dashicons dashicons-visibility" aria-hidden="true"></span> <?php esc_html_e( 'Preview a role', 'saa-admin-menu-controls' ); ?></h3>

                        <?php if ( $is_preview ) : ?>
                                <?php $saamc_prev_label = isset( $roles[ $preview_role ] ) ? $roles[ $preview_role ] : $preview_role; ?>
                                <div class="saamc-callout saamc-callout--active">
                                        <span class="dashicons dashicons-visibility" aria-hidden="true"></span>
                                        <div>
                                                <strong><?php
                                                        printf(
                                                                /* translators: %s: role display name. */
                                                                esc_html__( 'You are previewing as: %s', 'saa-admin-menu-controls' ),
                                                                esc_html( $saamc_prev_label )
                                                        );
                                                ?></strong>
                                                <p><?php esc_html_e( 'The whole admin is now simplified using this role’s rules. Your real role is unchanged.', 'saa-admin-menu-controls' ); ?></p>
                                        </div>
                                </div>
                                <form method="post" action="<?php echo esc_url( $saamc_save_url ); ?>">
                                        <input type="hidden" name="action" value="saamc_toggle_preview" />
                                        <?php wp_nonce_field( 'saamc_toggle_preview', 'saamc_preview_nonce' ); ?>
                                        <button type="submit" class="button button-primary button-hero"><?php esc_html_e( 'Exit Preview Mode', 'saa-admin-menu-controls' ); ?></button>
                                </form>
                        <?php else : ?>
                                <p class="saamc-muted"><?php esc_html_e( 'Simulate the simplified admin exactly as a client role would see it — without changing your real role. A bright “Exit Preview” button stays in the toolbar the whole time.', 'saa-admin-menu-controls' ); ?></p>
                                <form method="post" action="<?php echo esc_url( $saamc_save_url ); ?>" class="saamc-preview-form">
                                        <input type="hidden" name="action" value="saamc_toggle_preview" />
                                        <?php wp_nonce_field( 'saamc_toggle_preview', 'saamc_preview_nonce' ); ?>
                                        <label class="saamc-label" for="saamc-preview-role"><?php esc_html_e( 'Choose a role to preview', 'saa-admin-menu-controls' ); ?></label>
                                        <div class="saamc-preview-controls">
                                                <select id="saamc-preview-role" name="saamc_role">
                                                        <?php foreach ( $roles as $slug => $label ) : ?>
                                                                <?php $saamc_role_enabled = ! empty( $settings['roles'][ $slug ]['enabled'] ); ?>
                                                                <option value="<?php echo esc_attr( $slug ); ?>">
                                                                        <?php
                                                                        echo esc_html( $label );
                                                                        echo $saamc_role_enabled ? '' : ' ' . esc_html__( '(not enabled yet)', 'saa-admin-menu-controls' );
                                                                        ?>
                                                                </option>
                                                        <?php endforeach; ?>
                                                </select>
                                                <button type="submit" class="button button-primary"><?php esc_html_e( 'Enter Preview', 'saa-admin-menu-controls' ); ?></button>
                                        </div>
                                        <p class="saamc-muted"><?php
                                                printf(
                                                        /* translators: %s: safe-mode query string. */
                                                        esc_html__( 'Stuck in preview? Add %s to any admin URL to exit instantly.', 'saa-admin-menu-controls' ),
                                                        '<code>?saamc_safe=1</code>'
                                                );
                                        ?></p>
                                </form>
                        <?php endif; ?>
                </div>
        </section>
</div>
