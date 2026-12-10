<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Integrations\Extensions\VikBooking\Addons;

defined('ABSPATH') or die('No script kiddies please!');

use E4J\VCM\Integrations\Extensions\VikBooking\Addon as VikBookingAddon;

/**
 * Implements a new controller to search all the bookings (with the related rooms) by date.
 * 
 * @since 1.9.27
 */
class BookingRoomsSearchAddon extends VikBookingAddon
{
    /**
     * @inheritDoc
     */
    public function implement()
    {
        ///////////////////////////
        /////// VIK BOOKING ///////
        ///////////////////////////

        $this->vboDispatcher->subscribe('onBeforeDispatchVikBooking', [$this, 'implementSearchController']);

    }

    /**
     * AJAX end-point.
     * Given a date, returns a list of bookings that have such date between the check-in and check-out.
     * 
     * @return  void
     */
    public function implementSearchController()
    {
        $app = \JFactory::getApplication();

        // make sure the task matches the correct scope
        if ($app->input->get('task') !== 'roombooking.eligible') {
            return;
        }

        try {
            // get date from request
            $date = $app->input->get('date', '');

            if (!$date) {
                // the date is mandatory
                throw new \InvalidArgumentException('Empty date.', 400);
            }

            // convert date into a timestamp
            $ts = strtotime($date);

            if (!$ts) {
                throw new \UnexpectedValueException('The provided date is not valid.', 400);
            }

            $date_format = str_replace("%", '', \VBOFactory::getConfig()->get('dateformat'));

            $db = \JFactory::getDbo();

            $orders = [];

            $query = $db->getQuery(true);

            $query->select('o.*');
            $query->from($db->qn('#__vikbooking_orders', 'o'));

            $query->select($db->qn('or.id', 'idOrderRoom'));
            $query->select($db->qn('or.idroom'));
            $query->select($db->qn('or.t_first_name'));
            $query->select($db->qn('or.t_last_name'));
            $query->select($db->qn('or.roomindex'));
            $query->join('LEFT', $db->qn('#__vikbooking_ordersrooms', 'or') . ' ON ' . $db->qn('o.id') . ' = ' . $db->qn('or.idorder'));

            $query->select($db->qn('r.name', 'roomName'));
            $query->select($db->qn('r.params', 'roomParams'));
            $query->join('LEFT', $db->qn('#__vikbooking_rooms', 'r') . ' ON ' . $db->qn('r.id') . ' = ' . $db->qn('or.idroom'));

            $query->where($ts . ' BETWEEN (' . $db->qn('o.checkin') . ' - 86400) AND (' . $db->qn('o.checkout') . ' + 86400)');
            $query->where($db->qn('o.status') . ' = ' . $db->q('CONFIRMED'));

            $query->order($db->qn('o.checkin') . ' ASC');
            $query->order($db->qn('or.id') . ' ASC');

            $db->setQuery($query);

            foreach ($db->loadObjectList() as $row) {
                if (!isset($orders[$row->id])) {
                    $order = new \stdClass;
                    $order->id       = $row->id;
                    $order->checkin  = date($date_format, $row->checkin);
                    $order->checkout = date($date_format, $row->checkout);
                    $order->email    = $row->custmail;
                    $order->phone    = $row->phone;
                    $order->rooms    = [];

                    $orders[$row->id] = $order;
                }

                $room = new \stdClass;
                $room->idOrderRoom = $row->idOrderRoom;
                $room->id          = $row->idroom;
                $room->name        = $row->roomName;
                $room->firstName   = $row->t_first_name;
                $room->lastName    = $row->t_last_name;
                $room->traveler    = trim($row->t_first_name . ' ' . $row->t_last_name);
                $room->unit        = '';

                $params = json_decode($row->roomParams, true);

                if (!empty($params['features'][$row->roomindex])) {
                    $room->unit = reset($params['features'][$row->roomindex]);
                }

                $orders[$row->id]->rooms[] = $room;
            }
        } catch (\Exception $error) {
            \VBOHttpDocument::getInstance($app)->close($error->getMessage() ?: 'An error has occurred. Please, try again.', $error->getCode() ?: 500);
        }

        \VBOHttpDocument::getInstance($app)->json(array_values($orders));
    }
}
