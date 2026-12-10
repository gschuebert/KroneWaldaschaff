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
 * Trait used to quickly implement caching methods.
 * 
 * @see DatasetCacheProvider
 * 
 * @since 1.9.27
 */
trait DatasetCacheTrait
{
    /** @var Item[]|null */
    private static $items = null;

    /**
     * Obtains the cached dataset, if any.
     * 
     * @return  Item[]|null  An array of cached objects, NULL otherwise.
     */
    protected function getCached()
    {
        return static::$items;
    }

    /**
     * Registers the specified dataset into the cache.
     * 
     * @param   Item[]  $data
     * 
     * @return  void
     */
    protected function cache(array $data)
    {
        static::$items = $data;
    }
}
