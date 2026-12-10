<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\RMS\TaxRates\Storage;

defined('ABSPATH') or die('No script kiddies please!');

/**
 * Null pointer pattern for tax rate entities.
 * 
 * @since 1.9.27
 */
final class NullTaxRate extends DatabaseTaxRate
{
    /**
     * Class constructor.
     * 
     * @param  object|array  $taxRate
     */
    public function __construct($taxRate = [])
    {
        return parent::__construct((object) $taxRate);
    }
}
