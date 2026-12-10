<?php
/** 
 * @package     E4jConnect Trial
 * @subpackage  core
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2023 E4J s.r.l. All Rights Reserved.
 * @license     http://www.gnu.org/licenses/gpl-2.0.html GNU/GPL
 * @link        https://vikwp.com
 */

// No direct access
defined('ABSPATH') or die('No script kiddies please!');

// Software version
define('E4JCONNECTTRIAL_SOFTWARE_VERSION', '1.2.7');

// Base path
define('E4JCONNECTTRIAL_BASE', dirname(__FILE__));

// URI Constants for admin and site sections (with trailing slash)
define('E4JCT_ADMIN_URI', plugin_dir_url(__FILE__) . 'admin/');
define('E4JCT_SITE_URI', plugin_dir_url(__FILE__) . 'site/');

// Path Constants for admin and site sections (with NO trailing directory separator)
defined('E4JCT_ADMIN_PATH') or define('E4JCT_ADMIN_PATH', dirname(__FILE__) . DIRECTORY_SEPARATOR . 'admin');
defined('E4JCT_SITE_PATH') or define('E4JCT_SITE_PATH', dirname(__FILE__) . DIRECTORY_SEPARATOR . 'site');

// Define the minimum required version of the dependencies
define('VBO_MINIMUM_REQUIRED_VERSION', '1.8.0');
define('VCM_MINIMUM_REQUIRED_VERSION', '1.9.0');

// Define the minimum accepted PHP version
define('E4JCONNECTTRIAL_MINIMUM_PHP', '7.4');

// Define the tested up to version with WP
define('E4JCONNECTTRIAL_WP_CONFIRMED_VERSION', '6.9');

/**
 * Enable the constant below if you want to enter in debug mode.
 * When the debug mode is active, the system won't perform any
 * requests that might compromise the operability of the channel
 * manager, such as launching an auto-bulk on Booking.com
 * 
 * It is either possible to enable the debug mode through a specific
 * hook in order to preserve any previously set flag, even after
 * updating the plugin to a newer version.
 * 
 * @var bool
 */
define('E4JCONNECTTRIAL_DEBUG', (bool) apply_filters('e4jconnecttrial_enable_debug', false));

/**
 * Register in a constant if we are in localhost.
 * Check whether the hostname is equal to "localhost" or if we have a remote
 * address that starts with "127." (IPv4) or is equal to "::1" (IPv6).
 * 
 * @var bool
 * @since 1.1.3
 */
define('E4JCONNECTTRIAL_LOCALHOST', gethostname() === 'localhost' || preg_match("/^127\./", $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1') || $_SERVER['REMOTE_ADDR'] === '::1');
