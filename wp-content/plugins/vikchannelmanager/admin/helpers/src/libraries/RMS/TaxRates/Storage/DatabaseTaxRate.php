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

use E4J\VCM\Collection\ItemAware;
use E4J\VCM\RMS\TaxRates\TaxRate;

/**
 * This class wraps the tax rate information saved on the database.
 * 
 * @since 1.9.27
 */
class DatabaseTaxRate extends ItemAware implements TaxRate
{
    /**
     * The tax rate primary key.
     * 
     * @var int
     */
    protected int $id;

    /**
     * The tax rate name.
     * 
     * @var string
     */
    protected string $name;

    /**
     * The tax rate amount.
     * 
     * @var float
     */
    protected float $amount;

    /**
     * Class constructor.
     * 
     * @param  object  $taxRate  The raw database record.
     */
    public function __construct(object $taxRate)
    {
        $this->id = $taxRate->id ?? 0;
        $this->name = $taxRate->name ?? '';
        $this->amount = $taxRate->aliq ?? 0;
    }

    /**
     * @inheritDoc
     */
    public function getID()
    {
        return $this->id;
    }

    /**
     * @inheritDoc
     */
    public function getName()
    {
        return $this->name;
    }

    /**
     * @inheritDoc
     */
    public function getAmount()
    {
        return $this->amount;
    }
}
