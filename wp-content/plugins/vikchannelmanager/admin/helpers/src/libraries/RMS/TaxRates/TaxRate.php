<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\RMS\TaxRates;

defined('ABSPATH') or die('No script kiddies please!');

use E4J\VCM\Collection\Item;

/**
 * This class wraps the basic tax rates information for RMS purposes.
 * 
 * @since 1.9.27
 */
interface TaxRate extends Item
{   
    /**
     * Returns the tax rate primary key.
     * 
     * @return  int
     */
    public function getID();

    /**
     * Returns the tax rate name.
     * 
     * @return  string
     */
    public function getName();

    /**
     * Returns the tax rate amount.
     * 
     * @return  float
     */
    public function getAmount();
}
