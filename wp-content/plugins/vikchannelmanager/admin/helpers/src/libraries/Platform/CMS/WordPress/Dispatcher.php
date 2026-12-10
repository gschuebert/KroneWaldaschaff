<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2022 e4j - Extensionsforjoomla.com. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Platform\CMS\WordPress;

defined('ABSPATH') or die('No script kiddies please!');

use E4J\VCM\Platform\Dispatcher\DispatcherInterface;

/**
 * Implements the event dispatcher interface for the WordPress platform.
 * 
 * @since 1.8.11
 * @since 1.9.27  Moved from VCMPlatformOrgWordpressDispatcher
 */
class Dispatcher implements DispatcherInterface
{
    /**
     * @inheritDoc
     */
    public function trigger(string $event, array $args = [])
    {
        do_action_ref_array($this->getHook($event), $args);
    }

    /**
     * @inheritDoc
     */
    public function filter(string $event, array $args = [])
    {
        // inject argument at the beginning of the list, which will be
        // used as return value by the WordPress filtering technique
        array_unshift($args, null);

        $return = apply_filters_ref_array($this->getHook($event), $args);

        if (is_null($return))
        {
            // no attached hooks
            return [];
        }

        // wrap returned value into an array
        return [$return];
    }

    /**
     * Checks whether the specified event uses the Joomla notation.
     * In that case, rebuild the event to look more similar to
     * WordPress hooks.
     *
     * @param   string  $event  The event to check.
     *
     * @return  string  The modified event, if needed.
     */
    protected function getHook(string $event)
    {
        // make sure it starts with "on"
        if (preg_match("/^on[A-Z]/", $event))
        {
            // remove initial "on"
            $event = preg_replace("/^on/", '', $event);

            // remove plugin name from event and prepend it at the beginning
            $event = 'vikchannelmanager' . preg_replace("/vikchannelmanager/i", '', $event);

            // place an underscore between each camelCase
            $event = strtolower(preg_replace("/([a-z])([A-Z])/", '$1_$2', $event));
        }

        return $event;
    }
}
