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
 * Abstract class to support both ASC and DESC direction.
 * 
 * @since 1.9.27
 */
abstract class Reversable implements CollectionSorter
{
    /**
     * True in case of DESC direction, false if ASC.
     * 
     * @var bool
     */
    private $reverse;

    /**
     * Class constructor.
     * 
     * @param  string  $direction  ASC or DESC (case-insensitive).
     */
    public function __construct(string $direction = 'ASC')
    {
        $this->reverse = strcasecmp($direction, 'DESC') === 0;
    }

    /**
     * @inheritDoc
     */
    final public function compare(Item $a, Item $b)
    {
        // let the implementor performs the comparison
        $factor = $this->doCompare($a, $b);

        if ($this->reverse)
        {
            // reverse comparison in case of DESC direction
            $factor *= -1;
        }

        return $factor;
    }

    /**
     * Comparison implementation.
     * 
     * @param   Item  $a
     * @param   Item  $b
     * 
     * @return  int   Returns "1" in case $a > $b, "-1" in case $a < $b, "0" if equal.
     */
    abstract protected function doCompare(Item $a, Item $b);
}
