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
 * Default class used to (equality) filter a specific property of an item.
 * 
 * @since 1.9.27
 */
class PropertyFilter extends XORFilter
{
    /** @var string */
    protected string $name;

    /** @var mixed */
    protected $value;

    /**
     * @inheritDoc
     * 
     * @param  string  $name   The name of the property to access.
     * @param  mixed   $value  The value to compare.
     */
    public function __construct(string $name, $value, bool $ignore = false)
    {
        $this->name  = $name;
        $this->value = $value;

        parent::__construct($ignore);
    }

    /**
     * @inheritDoc
     */
    protected function isSatisfied(Item $item)
    {
        return $this->value === $item->getProperty($this->name);
    }
}
