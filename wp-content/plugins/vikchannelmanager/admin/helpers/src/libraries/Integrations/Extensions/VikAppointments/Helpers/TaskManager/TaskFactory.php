<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Integrations\Extensions\VikAppointments\Helpers\TaskManager;

defined('ABSPATH') or die('No script kiddies please!');

/**
 * Helper class to deal with VikBooking tasks.
 * 
 * @since 1.9.27
 */
class TaskFactory
{
    /**
     * Creates the details of a new task referring to the provided appointment.
     * 
     * @param   int  $reservationId
     * 
     * @return  object[]
     */
    public static function createFromAppointments(int $reservationId)
    {
        $reservation = \VAPOrderFactory::getAppointments($reservationId);

        if ($reservation->id_parent <= 0) {
            // exclude multi-orders to prevent duplicates
            return [];
        }

        $bookingId = static::findBooking($reservation);

        $tasks = [];

        foreach ($reservation->appointments as $app) {
            $notes = null;

            if ($app->options) {
                foreach ($app->options as $option) {
                    $notes[] = '<li>' . $option->quantity . '<small>x</small> ' . $option->fullName . '</li>';
                }

                $notes = '<ul>' . implode("\n", $notes) . '</ul>';
            }

            $tasks[] = (object) [
                'title' => implode(' - ', array_filter([$app->service->name, $reservation->purchaser_nominative])),
                'notes' => $notes,
                'id_order' => $bookingId,
                'tags' => ['appointment'],
                'status_enum' => 'accepted',
                'dueon' => $app->checkin->iso8601,
                'realduration' => $app->duration,
                'reference' => 'vap:res:' . $app->id,
                // for internal use
                'id_service' => $app->service->id,
            ];
        }

        return $tasks;
    }

    /**
     * Finds a VBO reservation that may match the details of the provided VAP reservation.
     * 
     * @param   object    $record  The details of an appointment.
     * 
     * @return  int|null  The booking ID if found, null otherwise.
     */
    protected static function findBooking(object $record)
    {
        /** @var E4J\VCM\MVC\Model */
        $bookingRelationModel = \VCMFactory::getContainer()->get('vikchannelmanager.models.bookings.relations');

        /** @var object */
        $bookingRelation = $bookingRelationModel->getItem([
            'id_foreign' => (int) $record->appointments[0]->id,
            'context' => 'vap.res',
        ]);

        if ($bookingRelation) {
            // found a relation with a room booking
            return $bookingRelation->id_order;
        }

        $bookings = \VBOModelReservation::getInstance([], true)->setFilters([
            'status' => 'confirmed',
            'date_range' => [
                'type' => 'stay',
                'start' => $record->appointments[0]->checkin->iso8601 ?? null,
            ],
        ])->search();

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
     * @param   object         $task   The details of the task to delete.
     * @param   VBOTaskArea[]  $areas  Either a list of VBOTaskArea instances or task IDs.
     * 
     * @return  bool  Whether the task has been added or not.
     */
    public static function attachTaskTo(object $task, $areas)
    {
        $model = \VBOTaskModelTask::getInstance();

        $attached = false;

        foreach ((array) $areas as $area) {
            if (!$area instanceof \VBOTaskArea) {
                continue;
            }

            // fetch observed services
            $settings = $area->loadSettings();
            $services = (array) ($settings['services'] ?? []);

            // in case the booked service isn't observed by this area, skip it
            if ($services && !in_array($task->id_service ?? 0, $services)) {
                continue;
            }

            $saveData = (array) $task;

            // unset unsupported properties
            unset($saveData['id_service']);

            $attached = $model->save(array_merge(
                $saveData,
                [
                    'id_area' => (int) $area->getID(),
                ]
            )) || $attached;
        }

        return $attached;
    }

    /**
     * Removes the task matching the specified reference from the given area(s).
     * 
     * @param   string   $reference  The reference of the task to delete (initial vap: shouldn't be included).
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
                'reference' => 'vap:' . $reference,
                'id_area' => (int) $area,
            ]);

            if ($task) {
                $model->delete($task->id);
            }
        }
    }
}
