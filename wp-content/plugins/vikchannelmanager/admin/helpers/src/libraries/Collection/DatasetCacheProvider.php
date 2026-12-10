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
 * @inheritDoc
 * 
 * This abstraction simplify the possibility to cache the data obtained
 * through a dataset provider.
 */
abstract class DatasetCacheProvider implements DatasetProvider
{
    /** @var DatasetProvider */
    protected $provider;

    /**
     * Class constructor.
     * 
     * @param  DatasetProvider  $provider  The provider to aggregate.
     */
    public function __construct(DatasetProvider $provider)
    {
        $this->provider = $provider;
    }

    /**
     * @inheritDoc
     */
    public function getData()
    {
        // obtain cached items, if any
        $items = $this->getCached();

        if (!$items) {
            // invoke aggregated provider to obtain the dataset
            $items = $this->provider->getData();
            // cache the obtained data for later use
            $this->cache($items);
        }

        return $items;
    }

    /**
     * Obtains the cached dataset, if any.
     * 
     * @return  Item[]|null  An array of cached objects, NULL otherwise.
     */
    abstract protected function getCached();

    /**
     * Registers the specified dataset into the cache.
     * 
     * @param   Item[]  $data
     * 
     * @return  void
     */
    abstract protected function cache(array $data);
}
