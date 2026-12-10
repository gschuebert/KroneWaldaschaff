<?php
/*
Plugin Name:  VikStripe
Description:  Stripe integration to collect payments through the Vik plugins
Version:      2.2.7
Author:       E4J s.r.l.
Author URI:   https://vikwp.com
License:      GPL2
License URI:  https://www.gnu.org/licenses/gpl-2.0.html
Text Domain:  vikstripe
Domain Path:  /languages
*/

// No direct access
defined('ABSPATH') or die('No script kiddies please!');

// require utils functions
require_once dirname(__FILE__) . DIRECTORY_SEPARATOR . 'utils.php';
define('VIKSTRIPE_LANG', basename(dirname(__FILE__)) . DIRECTORY_SEPARATOR . 'languages');
 
define('VIKSTRIPEVERSION', '2.2.7');

add_action('init', function()
{
	if (class_exists('JFactory'))
	{
		JFactory::getLanguage()->load('vikstripe', VIKSTRIPE_LANG);

        /**
         * Auto-load the VikRestaurants Stripe version to properly register all
         * the custom hooks that might trigger outside the payment process.
         * 
         * @since 2.2
         */
        JLoader::import('vikrestaurants.stripe', dirname(__FILE__));
	}

	/**
	 * Prevents Stripe from breaking on some hosting environments where the php_uname function is disabled.
	 * Indeed, the Stripe library uses this function to obtain the server information and generate a unique
	 * identifier for the server, but if the function is disabled, it can cause errors.
	 */
	if (!function_exists('php_uname')) 
	{
		function php_uname($mode = 'a')
		{
			return PHP_OS;
		}
	}
}, 1);

/**
 * Added support to VikUpdater 2.0
 * 
 * @since 1.3
 */
add_filter('vikupdater_subscribe_plugins', function($subscribers) {
    $subscribers[] = [
        // this is the VirtueMart SKU
        'sku' => 'stripe',
        // this is the plugin name (supports i18n)
        'name' => 'VikStripe',
        // this is the base name of the plugin main file (without ".php")
        'slug' => 'vikstripe',
        // this is usually built as "[FOLDER_NAME]/[MAIN_FILE_NAME].php"
        'plugin' => 'wp-vikstripe/vikstripe.php',
        // the currently installed version of the plugin (possibly defined by a constant)
        'version' => VIKSTRIPEVERSION,
        // the minimum required version of WordPress (optional)
        'requires' => '4.0',
        // the minimum required version of PHP (optional)
        'requires_php' => '7.0',
        // the short description of the plugin (supports i18n)
        'description'  => __('Stripe integration to collect payments through the Vik plugins.', 'vikstripe'),
    ];

    return $subscribers;
});

/**
 * Added support to VikUpdater 2.0
 * 
 * @since 1.3
 */
add_filter('vikupdater_prepare_update_plugin_data', function($update, $manifest, $options) {
    // make sure we are observing our plugin
    if ($update->slug === 'vikstripe') {
        // register the plugin icons
        $update->icons = [
            '2x' => plugin_dir_url(__FILE__) . 'Stripe/logo-256x256.png',
            '1x' => plugin_dir_url(__FILE__) . 'Stripe/logo-128x128.png',
        ];
    }

    return $update;
}, 10, 3);

/**
 * Fixes the messed up code in VikUpdater 1.4.4 to make sure that it
 * is able to properly obtain the latest version of the plugin.
 */
add_action('plugins_loaded', function() {
	// check whether VikUpdater 1.4.4 or lower is installed
    if (!class_exists('VikUpdaterLibrary')) {
    	// nope, we are probably using the latest version
        return;
    }
    
    // detach the callback that checks the updates in a useless way
    remove_action('init', ['VikUpdaterLibrary', 'checkUpdates']);
    // force a cache in the past to immediately prompt the update
    update_option('vikupdater_update_lastcheck', strtotime('-1 year'));
});

/**
 * VIKRESTAURANTS HOOKS
 */

/**
 * Pushes the stripe gateway within the supported payments of VikRentCar plugin.
 *
 * @param 	array 	$drivers  The current list of supported drivers.
 *
 * @return 	array 	The updated drivers list.
 */
add_filter('get_supported_payments_vikrestaurants', function($drivers)
{
	$driver = vikstripe_get_payment_path('vikrestaurants');

	// make sure the driver exists
	if ($driver)
	{
		$drivers[] = $driver;
	}

	return $drivers;
});

/**
 * Loads stripe payment handler when dispatched by Vikrestaurants.
 *
 * @param 	array 	&$drivers 	A list of payment classnames.
 * @param 	string 	$payment 	The name of the invoked payment.
 *
 * @return 	void
 *
 * @see 	JPayment
 */
add_action('load_payment_gateway_vikrestaurants', function(&$drivers, $payment)
{
	// make sure the classname hasn't been generated yet by a different hook
	// and the request payment matches 'stripe' string
	if ($payment == 'stripe')
	{
		$classname = vikstripe_load_payment('vikrestaurants');

		if ($classname)
		{
			$drivers[] = $classname;
		}
	}
}, 10, 2);

/**
 * VIKRENTITEMS HOOKS
 */

/**
 * Pushes the stripe gateway within the supported payments of VikRentCar plugin.
 *
 * @param 	array 	$drivers  The current list of supported drivers.
 *
 * @return 	array 	The updated drivers list.
 */
add_filter('get_supported_payments_vikrentitems', function($drivers)
{
	$driver = vikstripe_get_payment_path('vikrentitems');

	// make sure the driver exists
	if ($driver)
	{
		$drivers[] = $driver;
	}

	return $drivers;
});

/**
 * Loads stripe payment handler when dispatched by vikrentitems.
 *
 * @param 	array 	&$drivers 	A list of payment classnames.
 * @param 	string 	$payment 	The name of the invoked payment.
 *
 * @return 	void
 *
 * @see 	JPayment
 */
add_action('load_payment_gateway_vikrentitems', function(&$drivers, $payment)
{
	// make sure the classname hasn't been generated yet by a different hook
	// and the request payment matches 'stripe' string
	if ($payment == 'stripe')
	{
		$classname = vikstripe_load_payment('vikrentitems');

		if ($classname)
		{
			$drivers[] = $classname;
		}
	}
}, 10, 2);

/**
 * VIKRENTCAR HOOKS
 */

/**
 * Pushes the stripe gateway within the supported payments of VikRentCar plugin.
 *
 * @param 	array 	$drivers  The current list of supported drivers.
 *
 * @return 	array 	The updated drivers list.
 */
add_filter('get_supported_payments_vikrentcar', function($drivers)
{
	$driver = vikstripe_get_payment_path('vikrentcar');

	// make sure the driver exists
	if ($driver)
	{
		$drivers[] = $driver;
	}

	return $drivers;
});

/**
 * Loads stripe payment handler when dispatched by Vikrentcar.
 *
 * @param 	array 	&$drivers 	A list of payment classnames.
 * @param 	string 	$payment 	The name of the invoked payment.
 *
 * @return 	void
 *
 * @see 	JPayment
 */
add_action('load_payment_gateway_vikrentcar', function(&$drivers, $payment)
{
	// make sure the classname hasn't been generated yet by a different hook
	// and the request payment matches 'stripe' string
	if ($payment == 'stripe')
	{
		$classname = vikstripe_load_payment('vikrentcar');

		if ($classname)
		{
			$drivers[] = $classname;
		}
	}
}, 10, 2);

/**
 * VIKAPPOINTMENTS HOOKS
 */

/**
 * Pushes the Stripe gateway within the supported payments of VikAppointments plugin.
 *
 * @param 	array 	$drivers  The current list of supported drivers.
 *
 * @return 	array 	The updated drivers list.
 */
add_filter('get_supported_payments_vikappointments', function($drivers)
{
	$driver = vikstripe_get_payment_path('vikappointments');

	// make sure the driver exists
	if ($driver)
	{
		$drivers[] = $driver;
	}

	return $drivers;
});

/**
 * Loads Stripe payment handler when dispatched by VikAppointments.
 *
 * @param 	array 	&$drivers 	A list of payment classnames.
 * @param 	string 	$payment 	The name of the invoked payment.
 *
 * @return 	void
 *
 * @see 	JPayment
 */
add_action('load_payment_gateway_vikappointments', function(&$drivers, $payment)
{
	// make sure the classname hasn't been generated yet by a different hook
	// and the request payment matches 'stripe' string
	if ($payment == 'stripe')
	{
		$classname = vikstripe_load_payment('vikappointments');

		if ($classname)
		{
			$drivers[] = $classname;
		}
	}
}, 10, 2);

/**
 * VIKBOOKING HOOKS
 */

/**
 * Pushes the Stripe gateway within the supported payments of VikBooking plugin.
 *
 * @param 	array 	$drivers  The current list of supported drivers.
 *
 * @return 	array 	The updated drivers list.
 */
add_filter('get_supported_payments_vikbooking', function($drivers)
{
	$driver = vikstripe_get_payment_path('vikbooking');

	// make sure the driver exists
	if ($driver)
	{
		$drivers[] = $driver;
	}

	return $drivers;
});

/**
 * Loads Stripe payment handler when dispatched by VikBooking.
 *
 * @param 	array 	&$drivers 	A list of payment instances.
 * @param 	string 	$payment 	The name of the invoked payment.
 *
 * @return 	void
 *
 * @see 	JPayment
 */
add_action('load_payment_gateway_vikbooking', function(&$drivers, $payment)
{
	// make sure the classname hasn't been generated yet by a different hook
	// and the request payment matches 'stripe' string
	if ($payment == 'stripe')
	{
		$classname = vikstripe_load_payment('vikbooking');

		if ($classname)
		{
			$drivers[] = $classname;
		}
	}
}, 10, 2);

/**
 * Filters the array containing the logo details to let VikBooking
 * retrieves the correct image.
 *
 * In order to change the image logo, it is needed to inject the
 * image path and URI within the $logo argument.
 *
 * @param 	array 	$logo 	An array containing the following information:
 * 							- name  The payment name;
 * 							- path  The payment logo base path;
 * 							- uri 	The payment logo base URI.
 *
 * @return 	array 	The updated logo information.
 */
add_filter('vikbooking_oconfirm_payment_logo', function($logo)
{
	if ($logo['name'] == 'stripe')
	{
		$logo['path'] = VIKSTRIPE_DIR . DIRECTORY_SEPARATOR . 'vikbooking' . DIRECTORY_SEPARATOR . 'stripe.png';
		$logo['uri']  = VIKSTRIPE_URI . 'vikbooking/stripe.png';
	}

	return $logo;
});
