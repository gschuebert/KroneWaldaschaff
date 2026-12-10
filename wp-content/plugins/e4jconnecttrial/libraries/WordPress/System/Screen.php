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
 * Helper class to setup the WordPress Screen.
 * 
 * @since 1.0
 */
class Screen
{
    /**
     * Creates the Help tabs within the WP Screen for the E4J Connect Trial plugin.
     *
     * @param   WP_Screen  $screen  The current screen instance.
     *
     * @return  void
     */
    public static function help($screen = null)
    {
        $app = \JFactory::getApplication();

        // make sure we are in E4jConnectTrial (back-end)
        if (!$app->isAdmin() || $app->input->get('option') !== 'com_e4jconnecttrial')
        {
            // abort
            return;
        }

        // make sure $screen is a valid instance
        if (!class_exists('WP_Screen') || !$screen instanceof \WP_Screen)
        {
            // abort
            return;
        }

        /** @var E4JConnect\Trial\Activation\ProcessChain */
        $chain = \E4JConnect\Trial\Activation\ProcessFactory::getChain();

        // iterate all the registered steps
        foreach ($chain as $step)
        {
            // make sure the step can be described
            if (!$step instanceof \E4JConnect\Trial\Activation\ProcessDescriptor)
            {
                continue;
            }

            // add subcategory as help tab
            $screen->add_help_tab([
                'id'      => 'e4jconnect_trial_' . $step->getID(),
                'title'   => $step->getName(),
                'content' => $step->getHelp(),
            ]);
        }

        // add help sidebar
        $screen->set_help_sidebar(
            '<p><strong>' . __('For more information:') . '</strong></p>' .
            '<p><a href="' . __('https://e4jconnect.com', 'e4jconnecttrial') . '" target="_blank">E4jConnect</a></p>'
        );
    }
}
