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
 * Interface used to rearrange the items contained in a collection.
 * 
 * @since 1.9.27
 */
interface CollectionSorter
{
    /**
     * Compares the provided items.
     * 
     * @param   Item  $a
     * @param   Item  $b
     * 
     * @return  int   Returns "1" in case $a > $b, "-1" in case $a < $b, "0" if equals.
     */
    public function compare(Item $a, Item $b);
}
