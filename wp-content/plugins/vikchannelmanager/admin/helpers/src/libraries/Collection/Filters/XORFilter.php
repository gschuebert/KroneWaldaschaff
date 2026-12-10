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

use E4J\VCM\Collection\CollectionFilter;
use E4J\VCM\Collection\Item;

/**
 * Abstract filter to support the XOR operator.
 * 
 * --------------------------------------
 * | Condition | Should ignore | Result |
 * --------------------------------------
 * | False     | False         | False  |
 * | False     | True          | True   |
 * | True      | False         | True   |
 * | True      | True          | False  |
 * --------------------------------------
 * 
 * @since 1.9.27
 */
abstract class XORFilter implements CollectionFilter
{
    /** @var bool */
    protected bool $ignore;

    /**
     * Class constructor.
     * 
     * @param  bool  $ignore  False to take the items that satisfies the condition,
     *                        otherwise true to exclude them.
     */
    public function __construct(bool $ignore = false)
    {
        $this->ignore = $ignore;
    }

    /**
     * @inheritDoc
     */
    public function match(Item $item)
    {
        // get matching result from the implemented condition
        $result = (bool) $this->isSatisfied($item);

        // commutate (XOR) result depending on the ignore flag.
        return $result ^ $this->ignore;
    }

    /**
     * Implements the real condition, which will then be commutated with a XOR.
     * 
     * @param   Item  $item  The item to check.
     * 
     * @return  bool  True if satisfied, false otherwise.
     */
    abstract protected function isSatisfied(Item $item);
}
