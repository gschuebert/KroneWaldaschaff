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
 * Interface used to provide a dataset of objects into a collection.
 * 
 * @since 1.9.27
 */
interface DatasetProvider
{
    /**
     * Returns a list of objects.
     * 
     * @return  Item[]
     */
    public function getData();
}
