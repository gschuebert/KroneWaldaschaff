<?php
/** 
 * @package     E4jConnect Trial - Libraries
 * @subpackage  wordpress
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2023 E4J s.r.l. All Rights Reserved.
 * @license     http://www.gnu.org/licenses/gpl-2.0.html GNU/GPL
 * @link        https://vikwp.com
 */

namespace E4JConnect\Trial\WordPress\System;

// No direct access
defined('ABSPATH') or die('No script kiddies please!');

/**
 * Class used to provide support for the <head> of the page.
 *
 * @since 1.0
 */
class Assets
{
    /**
     * A list containing all the methods already used.
     *
     * @var array
     */
    protected static $loaded = [];

    /**
     * Loads all the assets required for the plugin.
     *
     * @return  void
     */
    public static function load()
    {
        // loads only once
        if (static::isLoaded(__METHOD__))
        {
            return;
        }

        $app      = \JFactory::getApplication();
        $document = \JFactory::getDocument();

        $internalFilesOptions = ['version' => E4JCONNECTTRIAL_SOFTWARE_VERSION];

        if ($app->isAdmin())
        {
            \JHtml::_('jquery.framework');
            \JHtml::_('jquery.token');

            // load VikBooking assets
            $document->addStyleSheet(VIKBOOKING_ADMIN_ASSETS_URI . 'css/system.css', $internalFilesOptions, ['id' => 'vbo-sys-style']);
            $document->addScript(VIKBOOKING_ADMIN_ASSETS_URI . 'js/system.js', $internalFilesOptions, ['id' => 'vbo-sys-script']);
            $document->addStyleSheet(VIKBOOKING_ADMIN_ASSETS_URI . 'css/bootstrap.lite.css', $internalFilesOptions, ['id' => 'bootstrap-lite-style']);
            $document->addScript(VIKBOOKING_ADMIN_ASSETS_URI . 'js/bootstrap.min.js', $internalFilesOptions, ['id' => 'bootstrap-script']);
            
            // load plugin assets
            $document->addStyleSheet(E4JCT_ADMIN_URI . 'assets/css/e4jconnecttrial.css', $internalFilesOptions, ['id' => 'e4jct-style']);

            // we attempt to load also FontAwesome from VikBooking
            if (self::requireFontAwesome())
            {
                \VikBookingIcons::loadAssets();

                // load assets for brands
                \VikBookingIcons::loadRemoteAssets();

                // load the FontAwesome APIs
                $document->addScript(E4JCT_ADMIN_URI . 'assets/js/fontawesome.min.js', ['version' => '5.12.1']);
            }

            // load VikBooking additional assets
            if ($app->input->get('pip') !== 'vikbooking')
            {
                // load main styles
                $document->addStyleSheet(VIKBOOKING_ADMIN_ASSETS_URI . 'vikbooking.css', ['version' => VIKBOOKING_SOFTWARE_VERSION], ['id' => 'vbo-style']);

                // load preference assets
                \VikBooking::getVboApplication()->normalizeBackendStyles();
                \VikBooking::loadAppearancePreferenceAssets();
            }
        }
    }

    /**
     * Some Views are rendered by AJAX, and in order to call the methods
     * of the class VikBookingIcons, they may need to require the class
     * without actually loading the assets. We use this separate method.
     * 
     * @return  bool
     */
    protected static function requireFontAwesome()
    {
        $iconsPath = VBO_SITE_PATH . '/helpers/icons.php';

        if (!\JFile::exists($iconsPath))
        {
            return false;
        }

        // require the library
        return require_once $iconsPath;
    }

    /**
     * Checks if the method has been already loaded.
     * This function assumes that after this check we are going
     * to use the specified method.
     *
     * A method is considered loaded only if the arguments used are the same.
     *
     * @param   string  $method  The method to check for.
     * @param   array   $args    The list of arguments.
     * 
     * @return  bool    True if already used, otherwise false.
     */
    protected static function isLoaded($method, array $args = [])
    {
        // generate a unique signature containing the method name
        // and the list of arguments to use
        $sign = serialize([$method, $args]);

        // check if the method has been already loaded
        if (isset(static::$loaded[$sign]))
        {
            // already loaded
            return true;
        }

        // mark the method as loaded
        static::$loaded[$sign] = 1;

        // not loaded
        return false;
    }
}
