<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2022 e4j - Extensionsforjoomla.com. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Platform\CMS\Joomla;

defined('ABSPATH') or die('No script kiddies please!');

use E4J\VCM\Platform\Dispatcher\DispatcherInterface;

/**
 * Implements the event dispatcher interface for the Joomla platform.
 * 
 * @since 1.8.11
 * @since 1.9.27  Moved from VCMPlatformOrgJoomlaDispatcher
 */
class Dispatcher implements DispatcherInterface
{
    /**
     * Make sure to load all the plugins attached to Vik Channel Manager or E4J.
     * This is necessary with Joomla in order to let plugins work.
     */
    public function __construct()
    {
        \JPluginHelper::importPlugin('vikchannelmanager');
        \JPluginHelper::importPlugin('e4j');
    }

    /**
     * @inheritDoc
     */
    public function trigger(string $event, array $args = [])
    {
        $this->filter($event, $args);
    }

    /**
     * @inheritDoc
     */
    public function filter(string $event, array $args = [])
    {
        return \JFactory::getApplication()->triggerEvent($event, $args);
    }
}
