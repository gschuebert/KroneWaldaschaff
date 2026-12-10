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

use E4J\VCM\Collection\Filters\Helpers\NumberComparator;
use E4J\VCM\Collection\Item;

/**
 * Default class used to filter (as number) a specific property of an item.
 * 
 * @since 1.9.27
 */
class NumberFilter extends PropertyFilter
{
    use NumberComparator;

    /** @var string */
    protected string $comparator;

    /**
     * Class constructor.
     * 
     * @param  string  $name        The name of the property to access.
     * @param  mixed   $value       The value to compare.
     * @param  string  $comparator  The comparison operator.
     */
    public function __construct(string $name, $value, string $comparator = '=')
    {
        if (!is_numeric($value)) {
            throw new \InvalidArgumentException('Number expected, ' . gettype($value) . ' given');
        }

        $this->comparator = $comparator;

        parent::__construct($name, $value);
    }

    /**
     * @inheritDoc
     */
    protected function isSatisfied(Item $item)
    {
        // use the comparison method defined by the NumberComparator trait
        return $this->compare(
            $item->getProperty($this->name, 0),
            $this->value,
            $this->comparator
        );
    }
}
