<?php
/**
 * Plugin Name: Krone Breakfast Manager
 * Description: Synchronisiert VikBooking-Frühstücksbuchungen als zusammengefasste Aufgaben im VikBooking-Aufgabenmanager.
 * Version: 1.1.0
 * Requires PHP: 7.4
 * Requires at least: 6.0
 * Author: Gasthaus Zur Krone
 * Text Domain: krone-breakfast
 */

defined('ABSPATH') || exit;

define('KRONE_BREAKFAST_VERSION', '1.1.0');
define('KRONE_BREAKFAST_FILE', __FILE__);
define('KRONE_BREAKFAST_PATH', plugin_dir_path(__FILE__));
define('KRONE_BREAKFAST_URL', plugin_dir_url(__FILE__));

require_once KRONE_BREAKFAST_PATH . 'includes/class-plugin.php';

Krone_Breakfast_Plugin::instance()->boot();
