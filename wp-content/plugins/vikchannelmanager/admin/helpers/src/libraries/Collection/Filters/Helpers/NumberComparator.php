<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Collection\Filters\Helpers;

defined('ABSPATH') or die('No script kiddies please!');

/**
 * Helper used to compare 2 numbers depending on the specified operator.
 * 
 * @since 1.9.27
 */
trait NumberComparator
{ 
    /**
     * Compares the provided numbers.
     * 
     * @param   mixed    $a
     * @param   mixed    $b
     * @param   $string  $comparator
     * 
     * @return  bool     True in case the comparison is satisfied, false otherwise.
     */
    public function compare($a, $b, string $comparator)
    {
        switch ($comparator)
        {
            case  '=': return $a == $b;
            case  '!': return $a != $b;
            case  '<': return $a <  $b;
            case  '>': return $a >  $b;
            case '<=': return $a <= $b;
            case '>=': return $a >= $b;
        }

        return false;
    }
}
