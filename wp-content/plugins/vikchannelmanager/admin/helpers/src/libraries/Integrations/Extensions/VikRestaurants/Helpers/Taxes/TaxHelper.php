<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Integrations\Extensions\VikRestaurants\Helpers\Taxes;

defined('ABSPATH') or die('No script kiddies please!');

/**
 * VikRestaurants tax helper.
 * 
 * @since 1.9.27
 */
class TaxHelper
{
    /**
     * Fetches the VAT assigned to the specified element.
     * 
     * @param   int     $id       The element primary key.
     * @param   string  $subject  The element type.
     * @param   array   $options  An array of options.
     * 
     * @return  float
     */
    public static function getVAT(int $id, string $subject, array $options = [])
    {
        if ($subject) {
            $options['subject'] = (string) $subject;
        }

        // obtain tax details for the specified element
        $tax = \E4J\VikRestaurants\Taxing\TaxesFactory::getTaxObject($id, $options);

        $vat = 0;

        if ($tax) {
            // since VikBooking doesn't support composite taxes, we must take the first available one
            $rules = $tax->getRules();
            $vat = (float) $rules[0]->get('amount');
        }

        return $vat;
    }
}
