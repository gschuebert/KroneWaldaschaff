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

use E4JConnect\Trial\WordPress\Update\Manager as UpdateManager;

/**
 * Class used to handle the activation, deactivation and 
 * uninstallation of E4jConnectTrial plugin.
 *
 * @since 1.0
 */
class Installer
{
    /**
     * Flag used to init the class only once.
     *
     * @var bool
     */
    protected static $init = false;

    /**
     * Initialize the class attaching wp actions.
     *
     * @return  void
     */
    public static function onInit()
    {
        // init only if not done yet (back-end only)
        if (static::$init === false && is_admin())
        {
            // Attempt activation here because, in case VikBooking was not installed during the
            // activation, the database and ACL installation might have been missed.
            // Pass true to inform the system that we are manually attempting the activation.
            static::activate(true);

            // mark flag as true to avoid init it again
            static::$init = true;
        }
    }

    /**
     * Handles the activation of the plugin.
     * 
     * @param   bool  $silent  Flag used to check whether the activation has been 
     *                         triggered by WordPress (false) or not (@since 1.1).
     *
     * @return  void
     */
    public static function activate(bool $silent = false)
    {
        // get installed software version
        $version = get_option('e4jconnecttrial_software_version', null);

        // check if the plugin has been already installed
        if (is_null($version))
        {
            // dispatch UPDATER to launch installation queries
            UpdateManager::install();

            // mark the plugin has installed to avoid duplicated installation queries
            update_option('e4jconnecttrial_software_version', E4JCONNECTTRIAL_SOFTWARE_VERSION);

            // enqueue installation message
            MessagesQueue::getInstance()->success(
                '<p>'
                    . __('Thanks for activating the <strong>E4jConnect Trial</strong> plugin!', 'e4jconnecttrial')
                    . '&nbsp;<a href="admin.php?page=e4jconnecttrial">' . __('Get started!', 'e4jconnecttrial') . '</a>'
                . '</p>'
            );

            // create vikupdater installer
            $installer = new \E4JConnect\Trial\Plugin\Builtin\VikUpdaterInstaller;

            try
            {
                // try to install the latest version of VikUpdater
                $installer->install();
                // installation successful
                MessagesQueue::getInstance()->success('<p>' . __('The <strong>VikUpdater</strong> plugin was also installed to keep the <strong>E4jConnect Trial</strong> plugin up-to-date.', 'e4jconnecttrial') . '</p>');
            }
            catch (\Exception $error)
            {
                // something went wrong
                MessagesQueue::getInstance()->error(
                    '<p>' . __('An error has occurred while trying to download and install <strong>VikUpdater</strong>, needed to keep this plugin up-to-date.', 'e4jconnecttrial') . '</p>'
                    . '<p>' . $error->getMessage() . '</p>'
                );
            }
        }

        if (!$silent)
        {
            /**
             * Track the activation of this plugin on the user activity.
             * 
             * @since 1.1
             */
            (new \E4JConnect\Trial\Helpers\ActivityTracker)->pin('The user activated the E4jConnect Trial plugin.');
        }
    }

    /**
     * Handles the deactivation of the plugin.
     *
     * @return  void
     */
    public static function deactivate()
    {
        /**
         * Track the deactivation of this plugin on the user activity.
         * 
         * @since 1.1
         */
        (new \E4JConnect\Trial\Helpers\ActivityTracker)->pin('The user deactivated the E4jConnect Trial plugin.');
    }

    /**
     * Handles the uninstallation of the plugin.
     * 
     * IMPORTANT NOTE: the uninstallation does not run in case VikBooking has
     * been already deactivated or uninstalled.
     *
     * @return  void
     */
    public static function uninstall()
    {
        // dispatch UPDATER to drop database tables
        UpdateManager::uninstall();

        // delete installation flag
        delete_option('e4jconnecttrial_software_version');

        /**
         * Track the uninstallation of this plugin on the user activity.
         * 
         * @since 1.1
         */
        (new \E4JConnect\Trial\Helpers\ActivityTracker)->pin('The user uninstalled the E4jConnect Trial plugin.');
    }

    /**
     * Checks if the current version should be updated
     * and, eventually, processes it.
     * 
     * @return  void
     */
    public static function update()
    {
        // get installed software version
        $version = get_option('e4jconnecttrial_software_version', null);

        // check if we are running an older version
        if (UpdateManager::shouldUpdate($version))
        {
            // process the update (we don't need to raise an error)
            UpdateManager::update($version);

            // update cached plugin version
            update_option('e4jconnecttrial_software_version', E4JCONNECTTRIAL_SOFTWARE_VERSION);

            /**
             * Track the update of this plugin on the user activity.
             * 
             * @since 1.1
             */
            (new \E4JConnect\Trial\Helpers\ActivityTracker)->pin(
                sprintf(
                    'The user updated the E4jConnect test plugin from version %s to %s.',
                    $version,
                    E4JCONNECTTRIAL_SOFTWARE_VERSION
                )
            );
        }
    }
}
