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
 * Item validation trait.
 *
 * @since 1.9.27
 */
trait ItemValidator
{
    /**
     * Asserts the provided item instance matches the expected class.
     * 
     * @param   Item    $item   The item to validate.
     * @param   string  $class  The expected class.
     * 
     * @return  true
     * 
     * @throws  \InvalidArgumentException
     */
    protected function assertInstance(Item $item, string $class)
    {
        if (!$item instanceof $class) {
            throw new \InvalidArgumentException($class . ' instance expected, ' . get_class($item) . ' provided.', 400);
        }

        return true;
    }
}
