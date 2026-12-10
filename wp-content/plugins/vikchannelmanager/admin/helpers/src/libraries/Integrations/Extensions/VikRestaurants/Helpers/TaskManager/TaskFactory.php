<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Integrations\Extensions\VikRestaurants\Helpers\TaskManager;

defined('ABSPATH') or die('No script kiddies please!');

/**
 * Helper class to deal with VikBooking tasks.
 * 
 * @since 1.9.27
 */
class TaskFactory
{
    /**
     * Creates the details of a new task referring to the provided restaurant reservation.
     * 
     * @param   int  $reservationId
     * 
     * @return  object
     */
    public static function createFromReservation(int $reservationId)
    {
        $reservation = \VREOrderFactory::getReservation($reservationId);

        $tables = array_map(function($table) {
            return $table->name;
        }, $reservation->tables);

        return (object) [
            'title' => implode(' - ', array_filter([$reservation->room->name . ': ' . implode(', ', $tables), $reservation->purchaser_nominative])),
            'notes' => $reservation->notes,
            'id_order' => static::findBooking($reservation, 'res'),
            'tags' => ['restaurant', 'reservation'],
            'status_enum' => 'accepted',
            'dueon' => $reservation->checkin_iso8601,
            'realduration' => $reservation->stay_time ?: \VREFactory::getConfig()->getUint('averagetimestay'),
            'reference' => 'vre:res:' . $reservation->id,
        ];
    }

    /**
     * Creates the details of a new task referring to the provided take-away order.
     * 
     * @param   int  $orderId
     * 
     * @return  object
     */
    public static function createFromOrder(int $orderId)
    {
        $order = \VREOrderFactory::getOrder($orderId);

        return (object) [
            'title' => implode(' - ', array_filter([\JHtml::_('vikrestaurants.tkservice', $order->service), $order->purchaser_nominative])),
            'notes' => $order->notes,
            'id_order' => static::findBooking($order, 'ord'),
            'tags' => ['takeaway', 'order'],
            'status_enum' => 'accepted',
            'dueon' => $order->checkin_iso8601,
            'realduration' => 15,
            'reference' => 'vre:ord:' . $order->id,
        ];
    }

    /**
     * Finds a VBO reservation that may match the details of the provided VRE reservation/order.
     * 
     * @param   object    $record  Either a restaurant reservation or a take-away order.
     * @param   string    $type    The record type ("res" or "ord").
     * 
     * @return  int|null  The booking ID if found, null otherwise.
     */
    protected static function findBooking(object $record, string $type)
    {
        $bookings = \VBOModelReservation::getInstance([], true)->setFilters([
            'status' => 'confirmed',
            'date_range' => [
                'type' => 'stay',
                'start' => $record->checkin_iso8601 ?? null,
            ],
        ])->search();

        /** @var E4J\VCM\MVC\Model */
        $bookingRelationModel = \VCMFactory::getContainer()->get('vikchannelmanager.models.bookings.relations');

        /** @var object */
        $bookingRelation = $bookingRelationModel->getItem([
            'id_foreign' => (int) $record->id,
            'context' => 'vre.' . $type,
        ]);

        if ($bookingRelation) {
            // found a relation with a room booking
            return $bookingRelation->id_order;
        }

        $name  = $record->purchaser_nominative ?? null;
        $email = $record->purchaser_mail ?? null;
        $phone = preg_replace("/[^0-9]+/", '', $record->purchaser_phone ?? '');

        // iterate bookings eligible with the provided stay period
        foreach ($bookings as $booking) {
             if ($email && !strcasecmp($email, $booking['custmail'])) {
                // found a reservation with the same email
                return (int) $booking['id'];
             }

             $bookingPhone = preg_replace("/[^0-9]+/", '', $booking['phone']);

             if ($phone && !strcasecmp($phone, $bookingPhone)) {
                // found a reservation with the same phone number
                return (int) $booking['id'];
             }
        }

        if ($name) {
            // try with the customer name as last resort
            foreach ($bookings as $booking) {
                if (stripos($booking['custdata'], $name)) {
                    // found a reservation for the same customer
                    return (int) $booking['id'];
                }
            }
        }

        return null;
    }

    /**
     * Saves the provided task into the given area(s).
     * 
     * @param   object   $task  The details of the task to delete.
     * @param   mixed[]  $areas Either a list of VBOTaskArea instances or task IDs.
     * 
     * @return  void
     */
    public static function attachTaskTo(object $task, $areas)
    {
        $model = \VBOTaskModelTask::getInstance();

        foreach ((array) $areas as $area) {
            if ($area instanceof \VBOTaskArea) {
                $area = $area->getID();
            }

            if (!is_numeric($area)) {
                throw new \UnexpectedValueException('Invalid area ID type.', 400);
            }

            $model->save(array_merge(
                (array) $task,
                [
                    'id_area' => (int) $area,
                ]
            ));
        }
    }

    /**
     * Removes the task matching the specified reference from the given area(s).
     * 
     * @param   string   $reference  The reference of the task to delete (initial vre: shouldn't be included).
     * @param   mixed[]  $areas      Either a list of VBOTaskArea instances or task IDs.
     * 
     * @return  void
     */
    public static function detachTaskFrom(string $reference, $areas)
    {
        $model = \VBOTaskModelTask::getInstance();

        foreach ((array) $areas as $area) {
            if ($area instanceof \VBOTaskArea) {
                $area = $area->getID();
            }

            if (!is_numeric($area)) {
                throw new \UnexpectedValueException('Invalid area ID type.', 400);
            }

            // fetch task matching the specified reference, under the current area
            $task = $model->getItem([
                'reference' => 'vre:' . $reference,
                'id_area' => (int) $area,
            ]);

            if ($task) {
                $model->delete($task->id);
            }
        }
    }
}
