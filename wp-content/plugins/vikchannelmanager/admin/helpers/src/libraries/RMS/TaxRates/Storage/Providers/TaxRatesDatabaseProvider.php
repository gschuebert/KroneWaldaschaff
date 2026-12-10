<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\RMS\TaxRates\Storage\Providers;

defined('ABSPATH') or die('No script kiddies please!');

use E4J\VCM\Collection\Providers\DatabaseProvider;
use E4J\VCM\RMS\TaxRates\Storage\DatabaseTaxRate;

/**
 * Interface used to provide a dataset of tax rates to a collection.
 * 
 * @since 1.9.27
 */
class TaxRatesDatabaseProvider extends DatabaseProvider
{
    /**
     * @inheritDoc
     */
    protected function getQuery()
    {
        $query = $this->db->getQuery(true);

        // query to load all the supported columns
        $columns = $this->db->getTableColumns('#__vikbooking_iva');

        // select all columns from database table
        foreach ($columns as $field => $type)
        {
            $query->select($this->db->qn('t.' . $field));
        }

        $query->from($this->db->qn('#__vikbooking_iva', 't'));

        // always sort records by ascending creation
        $query->order($this->db->qn('t.id') . ' ASC');

        return $query;
    }

    /**
     * @inheritDoc
     */
    protected function map(object $item)
    {
        return new DatabaseTaxRate($item);
    }
}
