<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Collection\Sorters;

defined('ABSPATH') or die('No script kiddies please!');

use E4J\VCM\Collection\CollectionSorter;
use E4J\VCM\Collection\Item;

/**
 * Generic class to sort 2 items according to the case-insensitive comparison of the specified property (as string).
 * 
 * @since 1.9.27
 */
class StringSorter extends PropertySorter
{
    /**
     * @inheritDoc
     */
    protected function doCompare(Item $a, Item $b): int
    {
        return strcasecmp($a->getProperty($this->name), $b->getProperty($this->name));
    }
}
