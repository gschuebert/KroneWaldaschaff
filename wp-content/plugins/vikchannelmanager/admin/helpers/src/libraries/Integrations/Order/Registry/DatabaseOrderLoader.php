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

use E4J\VCM\Integrations\Order\OrderRegistryInterface;

/**
 * Holds the reservation details stored by VikBooking database.
 * 
 * @since 1.9.27
 */
class DatabaseOrderLoader implements OrderRegistryInterface
{
    /** @var object|false|null */
    protected $booking;

    /** @var array */
    protected array $search;

    /** @var \JDatabaseDriver */
    protected $db;

    /**
     * Class constructor.
     * 
     * @param   array                  $search
     * @param   \JDatabaseDriver|null  $db
     */
    public function __construct(array $search = [], $db = null)
    {
        $this->search = $search;

        if ($db) {
            $this->db = $db;
        } else {
            $this->db = \JFactory::getDbo();
        }
    }

    /**
     * @inheritDoc
     */
    public function getOrder()
    {
        if ($this->booking === null) {
            try {
                // lazy load order
                $this->booking = $this->loadOrder();
            } catch (\Exception $e) {
                // unable to detect booking details
                $this->booking = false;
            }
        }

        return $this->booking;
    }

    /**
     * @inheritDoc
     */
    public function getRooms()
    {
        // load order details
        $booking = $this->getOrder();

        if (!$booking) {
            return [];
        }

        // load all the rooms registered for the specified order
        $query = $this->db->getQuery(true)
            ->select('`or`.*')
            ->select($this->db->qn('r.name', 'roomName'))
            ->from($this->db->qn('#__vikbooking_ordersrooms', 'or'))
            ->leftjoin($this->db->qn('#__vikbooking_rooms', 'r') . ' ON ' . $this->db->qn('r.id') . ' = ' . $this->db->qn('or.idroom'))
            ->where($this->db->qn('or.idorder') . ' = ' . $booking->id)
            ->order($this->db->qn('or.id') . ' ASC');

        $this->db->setQuery($query);
        return $this->db->loadObjectList();
    }

    /**
     * Loads the order details according to the data set in the user state.
     * 
     * @return  object|null
     * 
     * @throws  \Exception
     */
    protected function loadOrder()
    {
        if (empty($this->search)) {
            throw new \UnexpectedValueException('Search array cannot be empty.', 400);
        }

        // prepare query
        $query = $this->db->getQuery(true)
            ->select('o.*')
            ->from($this->db->qn('#__vikbooking_orders', 'o'))
            ->where(1);

        if (!empty($this->search['id'])) {
            $query->where($this->db->qn('o.id') . ' = ' . (int) $this->search['id']);
        }

        if (!empty($this->search['ts'])) {
            $query->where($this->db->qn('o.ts') . ' = ' . (int) $this->search['ts']);
        }

        if (!empty($this->search['sid'])) {
            // load order details by SID/OTA ID
            $query->andWhere([
                $this->db->qn('o.sid') . ' = ' . $this->db->q($this->search['sid']),
                $this->db->qn('o.idorderota') . ' = ' . $this->db->q($this->search['sid']),
            ], 'OR');
        }

        $this->db->setQuery($query, 0, 1);
        $booking = $this->db->loadObject();

        if (!$booking) {
            // booking not found
            throw new \UnexpectedValueException;
        }

        return $booking;
    }
}
