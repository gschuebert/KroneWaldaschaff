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

// include defines
require_once dirname(__FILE__) . DIRECTORY_SEPARATOR . 'defines.php';

// make sure the installed PHP version is compatible with the minimum required one
if (version_compare(PHP_VERSION, E4JCONNECTTRIAL_MINIMUM_PHP, '<'))
{
    throw new RuntimeException(
        sprintf(
            'The currently installed version of PHP (%s) is not compatible with the minimum required one by <strong>E4jConnect Trial</strong>! You need to have at least the <strong>%s</strong> version installed. You should contact your hosting provider and ask them to upgrade your PHP version.',
            PHP_VERSION,
            E4JCONNECTTRIAL_MINIMUM_PHP
        ),
        505 // version not supported
    );
}

/**
 * Detect whether we are under localhost. Since we are activating a trial for a channel manager, it
 * doesn't make any sense to go ahead as E4jConnect wouldn't be able to communicate with this website.
 * 
 * @since 1.1.3
 */
if (E4JCONNECTTRIAL_LOCALHOST)
{
    throw new RuntimeException(
        'It looks like you are on a localhost... It is not possible to proceed as the channel manager requires a valid website to properly establish a communication for the data exchange. Please install the <strong>E4jConnect Trial</strong> plugin on a valid website.',
        406 // not acceptable
    );
}

$adapters = WP_PLUGIN_DIR . DIRECTORY_SEPARATOR . 'vikbooking' . DIRECTORY_SEPARATOR . 'autoload.php';

if (!is_file($adapters))
{
    throw new RuntimeException(
        '<span>VikBooking must be installed on your website!</span>&nbsp;<a href="plugin-install.php?s=vikbooking&tab=search&type=term">Install VikBooking</a>',
        404 // not found
    );
}

require_once ABSPATH . 'wp-admin/includes/plugin.php';

// make sure VikBooking is active too
if (!is_plugin_active('vikbooking/vikbooking.php'))
{
    throw new RuntimeException(
        '<span>VikBooking must be active!</span>&nbsp;<a href="plugins.php?plugin_status=all&paged=1&s=vikbooking">Activate VikBooking</a>',
        423 // locked
    );
}

// include VikBooking's autoloader
require_once $adapters;

// make sure the installed PHP version is compatible with the minimum required one
if (version_compare(VIKBOOKING_SOFTWARE_VERSION, VBO_MINIMUM_REQUIRED_VERSION, '<'))
{
    throw new RuntimeException(
        sprintf(
            'The currently installed version of <strong>VikBooking</strong> (%s) is not compatible with the minimum required one by <strong>E4jConnect Trial</strong>! You need to have at least the <strong>%s</strong> version installed. Please update it to the latest version.',
            VIKBOOKING_SOFTWARE_VERSION,
            VBO_MINIMUM_REQUIRED_VERSION
        ),
        505 // version not supported
    );
}

// always load JControllerAdmin
JLoader::import('adapter.mvc.controllers.admin');

// register custom namespace for this plugin
JLoader::registerNamespace('E4JConnect\\Trial', dirname(__FILE__) . '/libraries', false, false, 'psr4');
