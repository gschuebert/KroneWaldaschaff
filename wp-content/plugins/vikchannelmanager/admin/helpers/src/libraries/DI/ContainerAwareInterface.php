<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\DI;

defined('ABSPATH') or die('No script kiddies please!');

/**
 * Defines the interface for a Container Aware class.
 *
 * @since  1.9.27
 */
interface ContainerAwareInterface
{
    /**
     * Sets the DI container.
     *
     * @param   Container  $container  The DI container.
     *
     * @return  static     This object to support chaining.
     */
    public function setContainer(Container $container)
}
