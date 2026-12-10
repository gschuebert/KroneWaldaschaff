<?php
/**
 * Admin menu cleaner for SAA Admin Menu Controls.
 *
 * @package SAA_Admin_Menu_Controls
 */

if ( ! defined( 'ABSPATH' ) ) {
        exit;
}

/**
 * Class SAAMC_Menu_Cleaner
 *
 * Removes selected admin menu items for affected users.
 */
class SAAMC_Menu_Cleaner {

        /**
         * Constructor: register hooks.
         */
        public function __construct() {
                // Priority 999 so all menus are registered before we remove any.
                add_action( 'admin_menu', array( $this, 'remove_menu_items' ), 999 );
        }

        /**
         * Remove the configured menu items for affected users.
         *
         * @return void
         */
        public function remove_menu_items() {
                $config = saamc_get_active_role_config();
                if ( null === $config ) {
                        return;
                }

                $selected = isset( $config['hidden_menu_items'] ) ? (array) $config['hidden_menu_items'] : array();
                $mode     = ( isset( $config['menu_mode'] ) && 'show' === $config['menu_mode'] ) ? 'show' : 'hide';

                if ( 'show' === $mode ) {
                        $this->keep_only_menu_items( $selected );
                        return;
                }

                // Hide mode (default): remove each selected item.
                foreach ( $selected as $slug ) {
                        $this->remove_single_menu( (string) $slug );
                }
        }

        /**
         * Remove a single top-level menu by its stored slug.
         *
         * @param string $slug Stored menu slug.
         * @return void
         */
        protected function remove_single_menu( $slug ) {
                $slug = $this->normalize_slug( $slug );
                if ( '' === $slug ) {
                        return;
                }

                // remove_menu_page expects the menu_slug the item was registered with.
                // Core CPT menus register under their full "edit.php?post_type=x" slug,
                // while plugin pages register under a bare slug (e.g. "elementor").
                remove_menu_page( $slug );
        }

        /**
         * Whitelist mode: remove every top-level menu except the selected ones.
         *
         * The Dashboard (index.php) is always kept so affected users still land
         * on the branded client dashboard widget and are never left without a
         * home screen.
         *
         * @param array $selected Slugs the role is allowed to keep.
         * @return void
         */
        protected function keep_only_menu_items( $selected ) {
                if ( empty( $GLOBALS['menu'] ) || ! is_array( $GLOBALS['menu'] ) ) {
                        return;
                }

                // Build the keep-list; the Dashboard is always preserved.
                $keep = array( 'index.php' );
                foreach ( (array) $selected as $slug ) {
                        $slug = $this->normalize_slug( (string) $slug );
                        if ( '' !== $slug ) {
                                $keep[] = $slug;
                        }
                }
                $keep = array_unique( $keep );

                // Snapshot the current slugs first: remove_menu_page mutates $menu.
                $slugs = array();
                foreach ( $GLOBALS['menu'] as $entry ) {
                        if ( is_array( $entry ) && isset( $entry[2] ) ) {
                                $slugs[] = (string) $entry[2];
                        }
                }

                foreach ( $slugs as $slug ) {
                        if ( '' === $slug || false !== strpos( $slug, 'separator' ) ) {
                                continue;
                        }
                        if ( in_array( $slug, $keep, true ) ) {
                                continue;
                        }
                        remove_menu_page( $slug );
                }
        }

        /**
         * Normalise a stored slug into the value remove_menu_page expects.
         *
         * Users often paste the URL form "admin.php?page=elementor"; the actual
         * menu_slug registered by such plugins is just "elementor". We strip the
         * admin.php?page= wrapper so those entries match. Other query-string
         * slugs (e.g. "edit.php?post_type=product") are left intact because they
         * are registered under that full slug.
         *
         * @param string $slug Raw stored slug.
         * @return string
         */
        protected function normalize_slug( $slug ) {
                $slug = trim( $slug );
                if ( 0 === strpos( $slug, 'admin.php?page=' ) ) {
                        $slug = substr( $slug, strlen( 'admin.php?page=' ) );
                }
                return $slug;
        }
}
