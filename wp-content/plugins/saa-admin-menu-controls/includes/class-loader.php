<?php
/**
 * Bootstrap loader for SAA Admin Menu Controls.
 *
 * @package SAA_Admin_Menu_Controls
 */

if ( ! defined( 'ABSPATH' ) ) {
        exit;
}

/**
 * Class SAAMC_Loader
 *
 * Loads helper functions, requires class files, wires up translations, and
 * instantiates each feature class. Instantiated once on plugins_loaded.
 */
class SAAMC_Loader {

        /**
         * Whether the loader has already run.
         *
         * @var bool
         */
        protected static $booted = false;

        /**
         * Instantiated feature objects, keyed by class name.
         *
         * @var array
         */
        protected static $instances = array();

        /**
         * Initialise the plugin.
         *
         * @return void
         */
        public static function init() {
                if ( self::$booted ) {
                        return;
                }
                self::$booted = true;

                // Helpers must load before any class that depends on them.
                require_once SAAMC_PLUGIN_DIR . 'includes/functions-helpers.php';

                // Translations are loaded automatically by WordPress.org since WP 4.6,
                // so no manual text-domain loading call is required here.

                // Persist migrated settings once when the stored schema is out of date.
                add_action( 'admin_init', 'saamc_maybe_upgrade' );

                // Require feature classes.
                $classes = array(
                        'class-settings.php'     => 'SAAMC_Settings',
                        'class-menu-cleaner.php' => 'SAAMC_Menu_Cleaner',
                        'class-bar-cleaner.php'  => 'SAAMC_Bar_Cleaner',
                        'class-dashboard.php'    => 'SAAMC_Dashboard',
                        'class-preview.php'      => 'SAAMC_Preview',
                );

                foreach ( $classes as $file => $class_name ) {
                        require_once SAAMC_PLUGIN_DIR . 'includes/' . $file;

                        if ( class_exists( $class_name ) ) {
                                self::$instances[ $class_name ] = new $class_name();
                        }
                }
        }

        /**
         * Retrieve an instantiated feature object.
         *
         * @param string $class_name Fully-qualified class name.
         * @return object|null
         */
        public static function get( $class_name ) {
                return isset( self::$instances[ $class_name ] ) ? self::$instances[ $class_name ] : null;
        }
}
