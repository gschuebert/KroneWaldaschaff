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
 * Default class used to check whether the value of the specified property stays between the given range.
 * 
 * @since 1.9.27
 */
class BetweenFilter extends PropertyFilter
{
    /** @var mixed */
    protected string $start;

    /** @var mixed */
    protected string $end;

    /**
     * Class constructor.
     * 
     * @param  string  $name        The name of the property to access.
     * @param  mixed   $start       The start delimiter of the range.
     * @param  mixed   $end         The end delimiter of the range.
     */
    public function __construct(string $name, $start, $end, bool $ignore = false)
    {
        $this->start = $start;
        $this->end = $end;

        parent::__construct($name, null, $ignore);
    }

    /**
     * @inheritDoc
     */
    protected function isSatisfied(Item $item)
    {
        $value = $item->getProperty($this->name);

        return $this->start <= $value && $value <= $this->end;
    }
}
