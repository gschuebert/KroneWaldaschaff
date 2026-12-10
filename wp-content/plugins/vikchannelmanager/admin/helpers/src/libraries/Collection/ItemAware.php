<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Collection;

defined('ABSPATH') or die('No script kiddies please!');

/**
 * Generic collection item adapter.
 *
 * @since 1.9.27
 */
abstract class ItemAware implements Item
{
    /**
     * @inheritDoc
     */
    public function __get(string $name)
    {
        return $this->getProperty($name, null);
    }

    /**
     * @inheritDoc
     */
	public function getProperty(string $name, $default = null)
    {
        if (!property_exists($this, $name)) {
            // missing property
            return $default;
        }

        return $this->{$name} !== null && $this->{$name} !== '' ? $this->{$name} : $default;
    }

    /**
     * @inheritDoc
     * 
     * @see \JsonSerializable
     */
    #[\ReturnTypeWillChange]
    public function jsonSerialize()
    {
        return get_object_vars($this);
    }
}
