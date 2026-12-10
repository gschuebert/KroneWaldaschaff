<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2022 e4j - Extensionsforjoomla.com. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Platform\CMS;

defined('ABSPATH') or die('No script kiddies please!');

use E4J\VCM\Platform\CMS\Joomla\ComponentFactory as JoomlaComponentFactory;
use E4J\VCM\Platform\CMS\Joomla\CronEnvironment as JoomlaCronEnvironment;
use E4J\VCM\Platform\CMS\Joomla\Dispatcher as JoomlaDispatcher;
use E4J\VCM\Platform\CMS\Joomla\PageRouter as JoomlaPageRouter;
use E4J\VCM\Platform\CMS\Joomla\Uri as JoomlaUri;
use E4J\VCM\Platform\PlatformAware;

/**
 * Implements the Joomla platform interface.
 * 
 * @since 1.8.11
 * @since 1.9.27  Moved from VCMPlatformOrgJoomla
 */
class JoomlaPlatform extends PlatformAware
{
    /**
     * @inheritDoc
     */
    protected function createUri()
    {
        return new JoomlaUri;
    }

    /**
     * @inheritDoc
     */
    protected function createDispatcher()
    {
        return new JoomlaDispatcher;
    }

    /**
     * @inheritDoc
     */
    protected function createPagerouter()
    {
        return new JoomlaPageRouter;
    }

    /**
     * @inheritDoc
     * 
     * @since 1.9.16
     */
    protected function createCronEnvironment()
    {
        return new JoomlaCronEnvironment;
    }

    /**
     * @inheritDoc
     * 
     * @since 1.9.27
     */
    protected function createComponentFactory()
    {
        return new JoomlaComponentFactory;
    }
}
