<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Integrations\Order\Registry;

defined('ABSPATH') or die('No script kiddies please!');

/**
 * Automatically detects the order by checkin the user cookie (customer's pin).
 * 
 * @since 1.9.27
 */
class CustomerOrderDetector extends DatabaseOrderLoader
{
    /**
     * @inheritDoc
     */
    public function __construct($db = null)
    {
        parent::__construct([], $db);
    }

    /**
     * @inheritDoc
     */
    protected function loadOrder()
    {
        // obtain customer details by using the registered CPIN
        $customer = \VikBooking::getCPinIstance()->loadCustomerDetails();

        if (!$customer) {
            // customer not found
            throw new \InvalidArgumentException;
        }

        // prepare query
        $query = $this->db->getQuery(true)
            ->select('o.*')
            ->from($this->db->qn('#__vikbooking_orders', 'o'));

        // the booking must have a check-out in the future
        $query->where($this->db->qn('o.checkout') . ' >= ' . time());
            
        // load order details by customer
        $query->leftjoin($this->db->qn('#__vikbooking_customers_orders', 'c') . ' ON ' . $this->db->qn('c.idorder') . ' = ' . $this->db->qn('o.id'));
        $query->where($this->db->qn('c.idcustomer') . ' = ' . (int) $customer['id']);

        // obtain only the first available booking
        $query->order($this->db->qn('o.checkin') . ' ASC');

        $this->db->setQuery($query, 0, 1);
        $booking = $this->db->loadObject();

        if (!$booking) {
            // booking not found
            throw new \UnexpectedValueException;
        }

        return $booking;
    }
}
