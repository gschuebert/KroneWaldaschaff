<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Collection\Filters;

defined('ABSPATH') or die('No script kiddies please!');

use E4J\VCM\Collection\Item;

/**
 * Default class used to filter (as case-insensitive string) a specific property of an item.
 * 
 * @since 1.9.27
 */
class StringCaseFilter extends StringFilter
{
    /**
     * @inheritDoc
     */
    protected function isSatisfied(Item $item)
    {
        return strcasecmp($this->value, $item->getProperty($this->name, '')) === 0;
    }
}
