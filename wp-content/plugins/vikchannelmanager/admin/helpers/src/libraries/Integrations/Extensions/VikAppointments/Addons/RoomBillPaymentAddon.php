<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Integrations\Extensions\VikAppointments\Addons;

defined('ABSPATH') or die('No script kiddies please!');

use E4J\VCM\Integrations\Extensions\VikAppointments\Addon as VikAppointmentsAddon;
use E4J\VCM\Integrations\Extensions\VikAppointments\Helpers\Taxes\TaxHelper;
use E4J\VCM\Integrations\Order\ExtraServicesManager;
use E4J\VCM\Integrations\Order\OrderRegistryPersistor;
use E4J\VCM\Integrations\Order\Registry\DatabaseOrderLoader;

/**
 * Implements a new payment method for the customers that want to register the booked items
 * under the bill of the room. The payment method is able to auto detect the previously booked
 * room. Otherwise, the customer will be asked to specify a PIN Code.
 * 
 * @since 1.9.27
 */
class RoomBillPaymentAddon extends VikAppointmentsAddon
{
    /**
     * @inheritDoc
     */
    public function implement()
    {
        ////////////////////////////
        ///// VIK APPOINTMENTS /////
        ////////////////////////////

        // implement room bill payment method according to the correct platform
        if (\E4J\VCM\Platform\Detector::isWordPress()) {
            \E4J\VCM\Integrations\Extensions\VikAppointments\Helpers\RoomBill\WordPress\PaymentMethod::setup();
        } else {
            /**
             * @todo implement Joomla payment method
             */
            // \E4J\VCM\Integrations\Extensions\VikAppointments\Helpers\RoomBill\Joomla\PaymentMethod::setup($this->vapDispatcher);
        }

        $this->vapDispatcher->subscribe('onBeforeSaveOrderstatus', [$this, 'changeOrderStatusComment']);
        $this->vapDispatcher->subscribe('onAfterSaveReservationLate', [$this, 'refreshBookingBill']);
        $this->vapDispatcher->subscribe('onBeforeDeleteResoptassoc', [$this, 'removeOptionFromBill']);
        $this->vapDispatcher->subscribe('onStatusChangeReservation', [$this, 'clearBillWhenCancelled']);

        ////////////////////////////
        //////// VIK BOOKING ///////
        ////////////////////////////

        $this->vboDispatcher->subscribe('onAfterSaveBookingHistoryVikBooking', [$this, 'setPaidAppointments']);

    }

    /**
     * In case the appointment was confirmed through the "room bill" payment method,
     * the default status comment mentions the ID of the booking.
     * 
     * @param   mixed  &$data  The data to bind.
     * 
     * @return  bool   False to abort the saving process.
     */
    public function changeOrderStatusComment(&$data)
    {
        if (!\JFactory::getApplication()->isClient('site')) {
            // immediately abort if we are not in the front-end
            return true;
        }

        $data = (array) $data;

        if (!empty($data['id']) || ($data['type'] ?? null) !== 'reservation') {
            // ignore record updates and status changes applied to elements
            // different than appointments
            return true;
        }

        // check whether the appointment has been approved
        $isApproved = \JHtml::_('vaphtml.status.isapproved', 'appointments', $data['status']);

        if (!$isApproved) {
            // ignore in case the appointment status is not confirmed/paid
            return true;
        }

        try {
            // get appointment details
            $order = \VAPOrderFactory::getAppointments($data['id_order']);
        } catch (\Exception $e) {
            // an error has occurred
            return true;
        }

        if (!$order->payment || $order->payment->driver !== 'room_bill') {
            // ignore appointments without payment equal to "room_bill"
            return true;
        }

        /** @var object|false  fetch VBO order details */
        $booking = \VCMFactory::getContainer()->get(OrderRegistryPersistor::class)->getRegistry()->getOrder();

        if (!$booking) {
            // unable to find the booking details
            return true;
        }

        // alter the comment of the order status change
        $data['comment'] = \JText::sprintf('VCM_VAP_STATUS_CHANGE_ROOM_BILL', $booking->id);
    }

    /**
     * Trigger event to let the plugins be notified every time an appointment gets saved.
     * In case the appointment is approved and assigned to the room bill payment, the system will
     * automatically refresh the bill of the assigned VBO reservation, if any.
     *
     * @param   array  $data  The details of the saved appointments.
     *
     * @return  void
     */
    public function refreshBookingBill(array $data)
    {
        try {
            // get appointment details
            $order = \VAPOrderFactory::getAppointments($data['id']);
        } catch (\Exception $e) {
            // an error has occurred
            return;
        }

        if ($order->id_parent <= 0) {
            // ignore parent orders update
            return;
        }

        if ($order->statusRole !== 'APPROVED') {
            return;
        }

        $container = \VCMFactory::getContainer();

        /** @var E4J\VCM\MVC\Model */
        $bookingRelationModel = $container->get('vikchannelmanager.models.bookings.relations');

        /** @var object */
        $bookingRelation = $bookingRelationModel->getItem([
            'id_foreign' => (int) $order->id,
            'context' => 'vap.res',
        ]);

        if (!$bookingRelation) {
            // no booking linked to the updated appointment
            return;
        }

        // load the booking details from scratch
        $orderRegistry = new DatabaseOrderLoader(['id' => $bookingRelation->id_order]);

        // prepare instance to deal with extra services
        $extraServicesManager = $container->get(ExtraServicesManager::class, $orderRegistry);

        // prepare tax options
        $taxOptions = [
            'lang'    => \VikAppointments::getDefaultLanguage(),
            'id_user' => $order->id_user,
        ];

        /** @var object */
        $appointment = $order->appointments[0];

        // make sure the appointment has a total gross (extra options excluded)
        if ($appointment->totals->gross > 0) {
            // obtain tax details for the booked service
            $vat = TaxHelper::getVAT($appointment->service->id, 'service', $taxOptions);

            // concat appointment ID to the service name
            $serviceName = $appointment->service->name . ' #' . $appointment->id;

            // register extra service
            $extraServicesManager->addService($serviceName, $appointment->totals, $vat, 'vikappointments.' . $appointment->id);
        } else {
            // the appointment has no cost, try to remove it from the bill
            $extraServicesManager->removeService('vikappointments.' . $appointment->id);
        }

        // iterate all the selected options for the booked service
        foreach ($appointment->options as $option) {
            // make sure the option has a total gross
            if ($option->totals->gross > 0) {
                // obtain tax details for the selected option
                $vat = TaxHelper::getVAT($option->id, 'option', $taxOptions);

                $optionName = $option->fullName;

                if ($option->multiple) {
                    // prepend selected units to the option name
                    $optionName = $option->quantity . 'x ' . $optionName;
                }

                // register extra option
                $extraServicesManager->addService($optionName, $option->totals, $vat, 'vikappointments.option.' . $option->id_assoc);
            } else {
                // the option has no cost, try to remove it from the bill
                $extraServicesManager->removeService('vikappointments.option.' . $option->id_assoc);
            }
        }

        // preserve only the rooms with ID equal to the registered booking relation (only one should match)
        $rooms = array_filter($orderRegistry->getRooms(), fn($room) => $room->id == $bookingRelation->id_order_room);
        $roomIndex = key($rooms);

        // apply changes for the previously assigned room
        $extraServicesManager->commit((int) ($roomIndex ?: 0));
    }

    /**
     * Trigger event to allow the plugins to post-process the records that
     * are going to be deleted. We use this hook to detach the deleted options
     * from the bill of the assigned reservation, if any.
     * 
     * @param   mixed  $ids  Either an array or the ID of the record(s) to delete.
     * 
     * @return  bool   False to abort the deleting process.
     */
    public function removeOptionFromBill($ids)
    {
        $container = \VCMFactory::getContainer();

        // for each appointment ID, holds the matching VBO order registry
        $assignmentsLookup = [];

        /** @var E4J\VCM\MVC\Model */
        $bookingRelationModel = $container->get('vikchannelmanager.models.bookings.relations');

        foreach ((array) $ids as $id)
        {
            // load option details
            $option = \JModelVAP::getInstance('resoptassoc')->getItem((int) $id);

            if (!$option) {
                // option not found, skip it
                continue;
            }

            $resId = (int) $option->id_reservation;

            if (!isset($assignmentsLookup[$resId])) {
                $assignmentsLookup[$resId] = null;

                /** @var object */
                $bookingRelation = $bookingRelationModel->getItem([
                    'id_foreign' => $resId,
                    'context' => 'vap.res',
                ]);

                if (!$bookingRelation) {
                    // the appointment is not assigned to any bookings
                    continue;
                }

                // cache result to avoid duplicate queries
                $assignmentsLookup[$resId] = new DatabaseOrderLoader(['id' => (int) $bookingRelation->id_order]);
            }

            try {
                // prepare instance to deal with extra services
                $extraServicesManager = $container->get(ExtraServicesManager::class, $assignmentsLookup[$resId]);

                // try to detach the extra service
                $extraServicesManager->removeService('vikappointments.option.' . $option->id);       
            } catch (\Exception $error) {
                // the booking no longer exists, move on safely
            }
        }
    }

    /**
     * Trigger event to let the plugins be notified every time the status of the appointments change.
     * Whenever a reservation gets cancelled, the appointment(s) and the options are automatically
     * removed from the bill of the assigned booking, if any.
     *
     * @param   object  $data  The details of the saved appointments.
     *
     * @return  void
     */
    public function clearBillWhenCancelled(object $data)
    {
        // check whether the appointment were previously approved
        $wasApproved = \JHtml::_('vaphtml.status.isapproved', 'appointments', (string) $data->prev);
        // check whether the appointment is now approved
        $isApproved = \JHtml::_('vaphtml.status.isapproved', 'appointments', $data->status);

        // proceed only in case the order was approved and now isn't any longer
        if (!$wasApproved || $isApproved) {
            return;
        }

        try {
            // get appointment details
            $order = \VAPOrderFactory::getAppointments($data->id_order);
        } catch (\Exception $e) {
            // an error has occurred
            return;
        }

        $container = \VCMFactory::getContainer();

        /** @var E4J\VCM\MVC\Model */
        $bookingRelationModel = $container->get('vikchannelmanager.models.bookings.relations');

        /** @var object */
        $bookingRelation = $bookingRelationModel->getItem([
            'id_foreign' => (int) $order->id,
            'context' => 'vap.res',
        ]);

        if (!$bookingRelation) {
            // no booking linked to the updated appointment
            return;
        }

        // load the booking details from scratch
        $orderRegistry = new DatabaseOrderLoader(['id' => $bookingRelation->id_order]);

        // prepare instance to deal with extra services
        $extraServicesManager = $container->get(ExtraServicesManager::class, $orderRegistry);

        foreach ($order->appointments as $appointment) {
            // detach the appointment from the booking bill
            $extraServicesManager->removeService('vikappointments.' . $appointment->id);

            // iterate all the selected options for the booked service
            foreach ($appointment->options as $option) {
                // detach the option from the booking bill
                $extraServicesManager->removeService('vikappointments.option.' . $option->id_assoc);
            }
        }
    }

    /**
     * Observes the PAID status event for a booking and updates it accordingly on the linked
     * appointment, if any.
     * 
     * @param   object      $data     The booking history data.
     * @param   array|null  $booking  The previous booking information.
     * 
     * @return  void
     */
    public function setPaidAppointments(object $data, ?array $booking)
    {
        if (!$data->idorder || $data->type !== 'PU') {
            // the given type is not observed
            return;
        }

        if ($data->totpaid < $data->total) {
            // order not fully paid
            return;
        }

        /** @var E4J\VCM\MVC\Model */
        $bookingRelationModel = \VCMFactory::getContainer()->get('vikchannelmanager.models.bookings.relations');

        /** @var object */
        $bookingRelation = $bookingRelationModel->getItem([
            'id_order' => (int) $data->idorder,
            'context' => 'vap.res',
        ]);

        if (!$bookingRelation) {
            // no appointment linked to the paid booking
            return;
        }

        // obtain paid status
        $paidStatusCode = \JHtml::_('vaphtml.status.paid', 'appointments', 'code');

        $resModel = \JModelVAP::getInstance('reservation');

        // recover appointment details
        $appointment = $resModel->getItem((int) $bookingRelation->id_foreign);

        if ($appointment) {
            // update the status and the total amount paid
            $resModel->save([
                'id'             => $appointment->id,
                'tot_paid'       => $appointment->total_cost,
                'status'         => $paidStatusCode,
                'status_comment' => \JText::sprintf('VCM_VAP_STATUS_CHANGE_BILL_PAID', (int) $data->idorder),
            ]);
        }
    }
}
