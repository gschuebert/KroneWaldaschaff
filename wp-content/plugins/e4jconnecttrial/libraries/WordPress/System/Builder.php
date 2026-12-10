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
 * Helper class to setup the plugin.
 *
 * @since 1.0
 */
class Builder
{
    /**
     * Pushes the plugin pages into the WP admin menu.
     *
     * @return  void
     *
     * @link    https://developer.wordpress.org/resource/dashicons/
     */
    public static function setupAdminMenu()
    {
        if (\E4JConnect\Trial\Activation\ProcessHelper::isDone())
        {
            // in case the last step has been completed, do not display anymore the
            // menu item to access the welcome page of the E4jConnect Trial plugin
            return;
        }

        \JLoader::import('adapter.acl.access');
        $capability = \JAccess::adjustCapability('core.manage', 'com_e4jconnecttrial');

        add_menu_page(
            _x('E4jConnect Trial', 'Page title', 'e4jconnecttrial'),          // page title
            _x('E4jConnect Trial', 'Menu title', 'e4jconnecttrial'),          // menu title
            'administrator',                                                  // capability
            'e4jconnecttrial',                                                // slug
            ['E4JConnect\\Trial\\WordPress\\System\\Controller', 'getHtml'],  // callback
            'dashicons-rest-api',                                             // icon
            70                                                                // ordering
        );
    }
}
