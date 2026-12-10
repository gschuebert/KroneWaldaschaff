<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2022 e4j - Extensionsforjoomla.com. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Platform;

defined('ABSPATH') or die('No script kiddies please!');

/**
 * Declares all the helper methods that may differ between every supported platform.
 * 
 * @since 1.8.11
 * @since 1.9.27  Moved from VCMPlatformInterface.
 */
interface PlatformInterface
{
    /**
     * Returns the URI helper instance.
     *
     * @return  E4J\VCM\Platform\Uri\UriInterface
     */
    public function getUri();

    /**
     * Returns the event dispatcher instance.
     * 
     * @return  E4J\VCM\Platform\Dispatcher\DispatcherInterface
     */
    public function getDispatcher();

    /**
     * Returns the page-router instance.
     * 
     * @return  E4J\VCM\Platform\PageRouter\PageRouterInterface
     */
    public function getPagerouter();

    /**
     * Returns the cron environment instance.
     * 
     * @return  E4J\VCM\Platform\CronEnvironment\CronEnvironmentInterface
     * 
     * @since   1.9.16
     */
    public function getCronEnvironment();

    /**
     * Returns the component factory instance.
     * 
     * @return  E4J\VCM\Platform\Component\ComponentFactoryInterface
     * 
     * @since   1.9.27
     */
    public function getComponentFactory();
}
