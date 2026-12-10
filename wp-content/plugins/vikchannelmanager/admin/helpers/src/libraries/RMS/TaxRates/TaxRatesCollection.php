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
use E4J\VCM\Collection\ItemValidator;
use E4J\VCM\Collection\ProviderCollection;

/**
 * A collection of tax rates.
 * 
 * @since 1.9.27
 */
class TaxRatesCollection extends ProviderCollection
{
    use ItemValidator;

    /**
     * @inheritDoc
     */
    public function add(Item $item)
    {
        $this->assertInstance($item, TaxRate::class);

        return parent::add($item);
    }

    /**
     * Detects the tax rates matching the specified amount.
     * In case of no matching rate, a new record will be created.
     * 
     * @param   float   $rate  The tax rate to search for.
     * 
     * @return  static
     */
    public function withRate(float $rate)
    {
        // obtain a new collection holding only the rates with matching VAT
        $collection = $this->filter(new \E4J\VCM\Collection\Filters\NumberFilter('amount', $rate));

        if ($collection->some()) {
            // at least a tax rate was found
            return $collection;
        }

        $data = new \stdClass;
        $data->name = 'VAT ' . (float) $rate . '%';
        $data->aliq = (float) $rate;

        // save the new rate and obtain primary key
        $data->id = \VBOMvcModel::getInstance('taxrate')->save($data);

        if (!$data->id) {
            throw new \RuntimeException('Unable to save tax rate: ' . $rate, 500);
        }

        // create new tax rate wrapper
        $newTaxRate = new Storage\NullTaxRate($data);

        // push new tax rate within our temporary and global collection
        $collection->add($newTaxRate);
        $this->add($newTaxRate);

        return $this;
    }
}
