<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Integrations\Order\ServicesManager;

defined('ABSPATH') or die('No script kiddies please!');

use E4J\VCM\Integrations\Order\ExtraServicesManager;
use E4J\VCM\Integrations\Order\OrderRegistryInterface;
use E4J\VCM\RMS\TaxRates\TaxRatesCollection;

/**
 * Extra services manager for database storage.
 * 
 * @since 1.9.27
 */
class DatabaseExtraServices implements ExtraServicesManager
{
    /** @var object */
    protected object $order;

    /** @var TaxRatesCollection */
    protected TaxRatesCollection $taxRates;

    /** @var object[] */
    protected array $addedServices = [];

    /** @var object[] */
    protected array $removedServices = [];

    /** @var JDatabaseDriver */
    protected $db;

    /**
     * Class constructor.
     * 
     * @param  OrderRegistryInterface  $orderRegistry
     * @param  TaxRatesCollection      $taxRates
     * @param  \JDatabaseDriver|null   $db
     */
    public function __construct(OrderRegistryInterface $orderRegistry, TaxRatesCollection $taxRates, $db = null)
    {
        // register order details
        $order = $orderRegistry->getOrder();

        if (!$order) {
            throw new \UnexpectedValueException('Cannot match VikBooking order.', 400);
        }

        $this->order = $order;

        // load rooms details
        $this->order->rooms = $orderRegistry->getRooms();

        $this->taxRates = $taxRates;

        if ($this->db) {
            $this->db = $db;
        } else {
            $this->db = \JFactory::getDbo();
        }
    }

    /**
     * @inheritDoc
     */
    public function addService(string $name, object $totals, float $taxRate, string $fk = '', array $data = [])
    {
        $fee = new \stdClass;
        $fee->fk     = $fk;
        $fee->name   = $name;
        $fee->totals = $totals;

        if (\VBOFactory::getConfig()->getBool('ivainclusa')) {
            // in case of VAT, pass the total gross
            $fee->amount = $totals->gross;
        } else {
            // in case of before tax, pass the total net
            $fee->amount = $totals->net;
        }

        // obtain the ID of the tax matching the specified tax rate
        $fee->idtax = $this->taxRates->withRate($taxRate)[0]->getID();

        // convert the data into an array
        $fee->data = (array) $data;

        // register extra service
        $this->addedServices[] = $fee;

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function removeService(string $fk)
    {
        foreach ($this->order->rooms as $room) {
            if (!is_array($room->extracosts)) {
                // decode extra costs JSON
                $room->extracosts = (array) json_decode($room->extracosts, true);
            }

            // check whether the fee is registered under this room
            $index = $this->findFee($room->extracosts, $fk);

            if ($index === false) {
                continue;
            }

            // remove extra service from array
            $removed = array_splice($room->extracosts, $index, 1);

            // decrease order total gross by the previous amount
            $this->order->total -= $removed[0]['data']['totals']['gross'];
            // decrease order total taxes by the previous amount
            $this->order->tot_taxes -= $removed[0]['data']['totals']['tax'];

            // apply changes
            $this->saveOrderRoom($room);

            // register PB (Payable Amount Updated) event within the VBO booking history
            \VikBooking::getBookingHistoryInstance()
                ->setBid($this->order->id)
                ->store('PB', \JText::sprintf('VCM_VBO_BOOKING_HISTORY_REMOVED_SERVICE', '<li>' . $removed[0]['name'] . '</li>'));
        }

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function commit(int $index = 0)
    {
        if (!$this->addedServices) {
            // nothing to commit, immediately abort
            return;
        }

        // make sure the requested room exists
        if (!isset($this->order->rooms[$index])) {
            throw new \OutOfBoundsException('Cannot find room #' . $index, 404);
        }

        if (!is_array($this->order->rooms[$index]->extracosts)) {
            // decode extra costs from JSON
            $this->order->rooms[$index]->extracosts = (array) json_decode((string) $this->order->rooms[$index]->extracosts, true);
        }

        $new = [];

        foreach ($this->addedServices as $fee) {
            // save the fee within the extras list
            $changed = $this->commitFee($this->order->rooms[$index]->extracosts, $fee);

            if ($changed) {
                // register the added extra service
                $new[] = (array) $fee;
            }
        }

        // reset registered added services after saving
        $this->addedServices = [];

        // apply changes
        $this->saveOrderRoom($this->order->rooms[$index]);

        if ($new) {
            // wrap the added services within <li> tags
            $list = implode("\n", array_map(fn($s) => '<li>' . $s['name'] . '</li>', $new));

            // register PB (Payable Amount Updated) event within the VBO booking history
            \VikBooking::getBookingHistoryInstance()
                ->setBid($this->order->id)
                ->store('PB', \JText::sprintf('VCM_VBO_BOOKING_HISTORY_ROOM_BILL', $list));
        }
    }

    /**
     * Updates the order totals and the extra services.
     * 
     * @param   object  $room  The order room object.
     * 
     * @return  void
     */
    protected function saveOrderRoom($room)
    {
        // prepare order data to update
        $data = new \stdClass;
        $data->id        = $this->order->id;
        $data->total     = $this->order->total;
        $data->tot_taxes = $this->order->tot_taxes;

        // commit changes
        $this->db->updateObject('#__vikbooking_orders', $data, 'id');

        // prepare order data to update
        $data = new \stdClass;
        $data->id         = $room->id;
        $data->extracosts = json_encode($room->extracosts);

        // commit changes
        $this->db->updateObject('#__vikbooking_ordersrooms', $data, 'id');
    }

    /**
     * Inserts or updates the specified fee.
     * 
     * @param   array    &$extra  An array of extra costs.
     * @param   object   $fee     The fee to commit.
     * 
     * @return  boo      True in case of amount changed, false otherwise.
     */
    protected function commitFee(array &$extra, $fee)
    {
        $changed = true;

        // check whether the specified fee should be inserted or updated
        $index = $this->findFee($extra, $fee);

        if ($index === false) {
            $tmp = [
                'name'  => (string) $fee->name,
                'cost'  => (float) $fee->amount,
                'idtax' => (int) $fee->idtax,
                'fk'    => (string) $fee->fk,
                'data'  => $fee->data,
            ];

            // inject totals within the data array
            $tmp['data']['totals'] = $fee->totals;

            // add extra fee
            $extra[] = $tmp;
        } else {
            if ($extra[$index]['cost'] == $fee->amount) {
                // the price is still the same, nothing has changed
                $changed = false;
            }

            $feeTotals = (array) $extra[$index]['data']['totals'];

            // decrease order total gross by the previous amount
            $this->order->total -= $feeTotals['gross'];
            // decrease order total taxes by the previous amount
            $this->order->tot_taxes -= $feeTotals['tax'];

            // update existing fee
            $extra[$index]['name']  = (string) $fee->name;
            $extra[$index]['cost']  = (float) $fee->amount;
            $extra[$index]['idtax'] = (int) $fee->idtax;
            // refresh totals inside the fee
            $extra[$index]['data']['totals'] = (array) $fee->totals;
        }

        // increase order total gross
        $this->order->total += $fee->totals->gross;
        // increase order total taxes
        $this->order->tot_taxes += $fee->totals->tax;

        return $changed;
    }

    /**
     * Checks whether the specified fee already exists within the list of registered extra costs.
     * The search is made by comparing the fee primary key against the foreign key registered
     * within the list.
     * 
     * @param   array     $extra  An array of extra costs.
     * @param   mixed     $fee    The fee to search.
     * 
     * @return  bool|int  The index of the fee if exists, false otherwise.
     */
    protected function findFee(array $extra, $fee)
    {
        if (is_object($fee)) {
            if (empty($fee->fk)) {
                // missing primary key
                return false;
            }

            $fee = $fee->fk;
        }

        foreach ($extra as $index => $e) {
            if (empty($e['fk'])) {
                // missing foreign key
                continue;
            }

            if ($e['fk'] == $fee) {
                // extra fee found, return index
                return $index;
            }
        }

        // extra fee not found
        return false;
    }
}
