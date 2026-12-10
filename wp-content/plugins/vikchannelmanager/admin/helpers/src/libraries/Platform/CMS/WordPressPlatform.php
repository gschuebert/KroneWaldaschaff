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

use E4J\VCM\Platform\CMS\WordPress\ComponentFactory as WordPressComponentFactory;
use E4J\VCM\Platform\CMS\WordPress\CronEnvironment as WordPressCronEnvironment;
use E4J\VCM\Platform\CMS\WordPress\Dispatcher as WordPressDispatcher;
use E4J\VCM\Platform\CMS\WordPress\PageRouter as WordPressPageRouter;
use E4J\VCM\Platform\CMS\WordPress\Uri as WordPressUri;
use E4J\VCM\Platform\PlatformAware;

/**
 * Implements the WordPress platform interface.
 * 
 * @since 1.8.11
 * @since 1.9.27  Moved from VCMPlatformOrgWordpress
 */
class WordPressPlatform extends PlatformAware
{
    /**
     * @inheritDoc
     */
    protected function createUri()
    {
        return new WordPressUri;
    }

    /**
     * @inheritDoc
     */
    protected function createDispatcher()
    {
        return new WordPressDispatcher;
    }

    /**
     * @inheritDoc
     */
    protected function createPagerouter()
    {
        return new WordPressPageRouter;
    }

    /**
     * @inheritDoc
     * 
     * @since 1.9.16
     */
    protected function createCronEnvironment()
    {
        return new WordPressCronEnvironment;
    }

    /**
     * @inheritDoc
     * 
     * @since 1.9.27
     */
    protected function createComponentFactory()
    {
        return new WordPressComponentFactory;
    }
}
