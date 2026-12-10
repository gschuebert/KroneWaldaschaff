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
 * Helper class to filter the action links displayed on the plugins page.
 * 
 * @since 1.0
 */
class PluginLinks
{
    /**
     * Attaches a confirmation dialog to the deactivation button.
     *
     * @param   array   $actions  An array of plugin action links.
     * @param   string  $plugin   Path to the plugin file relative to the plugins directory.
     *
     * @return  array   The filtered actions.
     */
    public static function deactivate($actions, $plugin)
    {
        // make sure the plugin is E4jConnect Trial and the deactivation link is available
        if ($plugin != 'e4jconnecttrial/e4jconnecttrial.php' || !isset($actions['deactivate']))
        {
            return $actions;
        }

        try
        {
            // obtain the API Key specified by the user, if any
            $apiKey = \E4JConnect\Trial\Activation\ProcessFactory::getChain()->getStep('apikey')->getData()->apikey ?? null;
        }
        catch (\Exception $error)
        {
            // API Key step missing?
            $apiKey = null;
        }

        /**
         * Do not present the deactivation dialog in case the user is a valid owner of the PRO version.
         * 
         * @since 1.1.3
         */
        \VikBookingLoader::import('update.license');
        if (strcasecmp(\VikBookingLicense::getKey(), $apiKey))
        {
            // VikBooking license key different than the registered API Key, this means
            // that the user purchased separately the license of the plugin
            return $actions;
        }

        // extract deactivation URL from link
        if (!preg_match("/href=\"([^\"]*)\"/i", $actions['deactivate'], $match))
        {
            // unable to extract URL from deactivation link
            return $actions;
        }

        $deactivate_url = end($match);

        // define URL to popup thickbox
        $url = '#TB_inline?width=500&height=400&inlineId=e4jconnecttrial-deactivate-confirm';

        $__title = __('Confirm deactivation', 'e4jconnecttrial');

        // add support for confirmation dialog
        $actions['deactivate'] = sprintf(
            '<a href="%s" class="thickbox" aria-label="%s" data-name="%s">%s</a>',
            esc_attr($url),
            esc_attr(sprintf(__('Deactivate %s', 'plugin'), 'E4jConnectTrial')),
            esc_attr($__title),
            __('Deactivate')
        );

        // build "contact us" URL
        $contact_url = static::contactUs();

        // append thickbox to admin footer
        add_action('admin_footer', function() use ($deactivate_url, $contact_url)
        {
            // display thickbox
            echo \JLayoutHelper::render(
                'plugin.links.deactivate',
                [
                    'url'       => $deactivate_url,
                    'contactus' => $contact_url,
                ],
                null,
                [
                    'component' => 'com_e4jconnecttrial',
                ]
            );
        });

        return $actions;
    }

    /**
     * Creates the URL that the users can use to reach us in case they wish
     * to safely deactivate this plugin and keep using VikBooking PRO.
     * 
     * @return  string 
     */
    public static function contactUs()
    {
        $user = \JFactory::getUser();

        // obtain API Key
        $apiKey = \E4JConnect\Trial\Activation\ProcessFactory::getChain()->getStep('apikey')->getData()->apikey ?? null;

        // try to auto-fill the fields of the contact form
        $args = [];
        $args['name']     = $user->name;
        $args['email']    = $user->email;
        $args['platform'] = 'e4jConnect';
        $args['subject']  = 'E4jConnect Trial Safe Deactivation' . ($apiKey ? ' - ' . $apiKey : '');
        $args['message']  = 'I would like to cancel my subscription and keep using the PRO version of VikBooking.';

        // construct full URL
        $url = 'https://support.e4j.com/contact-us?' . http_build_query(['args' => $args]);

        // make sure the length of the URL does not exceed 1024 characters
        if (strlen($url) > 1024)
        {
            // re-construct full URL without the message
            unset($args['message']);
            $url = 'https://support.e4j.com/contact-us?' . http_build_query(['args' => $args]);
        }

        return $url;
    }
}
