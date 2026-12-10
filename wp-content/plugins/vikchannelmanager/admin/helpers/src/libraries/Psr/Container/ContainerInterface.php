<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Psr\Container;

defined('ABSPATH') or die('No script kiddies please!');

/**
 * Describes the interface of a container that exposes methods to read its entries.
 * 
 * @since 1.9.27
 */
interface ContainerInterface
{
    /**
     * Finds an entry of the container by its identifier and returns it.
     *
     * @param   string  $id  Identifier of the entry to look for.
     * 
     * @return  mixed
     *
     * @throws  NotFoundExceptionInterface   No entry was found for this identifier.
     * @throws  ContainerExceptionInterface  Error while retrieving the entry.
     */
    public function get(string $id);

    /**
     * Returns true if the container can return an entry for the given identifier.
     * Returns false otherwise.
     *
     * `has($id)` returning true does not mean that `get($id)` will not throw an exception.
     * It does however mean that `get($id)` will not throw a `NotFoundExceptionInterface`.
     *
     * @param   string  $id  Identifier of the entry to look for.
     *
     * @return  bool
     */
    public function has(string $id);
}
