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

use E4J\VCM\DI\Exception\ContainerNotFoundException;

/**
 * Defines the trait for a Container Aware Class.
 *
 * @since 1.9.27
 */
trait ContainerAwareTrait
{
    /** @var Container|null */
    private ?Container $container;

    /**
     * Gets the DI container.
     *
     * @return  Container
     *
     * @throws  ContainerNotFoundException  May be thrown if the container has not been set.
     */
    protected function getContainer()
    {
        if ($this->container)
        {
            return $this->container;
        }

        throw new ContainerNotFoundException('Container not set in ' . get_class($this));
    }

    /**
     * Sets the DI container.
     *
     * @param   Container  $container  The DI container.
     *
     * @return  self       This object to support chaining.
     */
    public function setContainer(Container $container)
    {
        $this->container = $container;

        return $this;
    }
}
