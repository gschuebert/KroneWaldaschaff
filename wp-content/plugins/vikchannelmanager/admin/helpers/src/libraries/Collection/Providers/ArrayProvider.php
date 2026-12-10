<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Collection\Providers;

defined('ABSPATH') or die('No script kiddies please!');

use E4J\VCM\Collection\DatasetProvider;

/**
 * Shortcut to easily instantiate a provider collection with a ready to use array.
 * 
 * @since 1.9.27
 */
final class ArrayProvider implements DatasetProvider
{
    /** @var Item[] */
    protected array $items;

    /**
     * Class constructor.
     * 
     * @param  Item[]  $items
     */
    public function __construct(array $items = [])
    {
        $this->items = $items;
    }

    /**
     * @inheritDoc
     */
    public function getData()
    {
        return $this->items;
    }
}
