<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Integrations\Extensions\VikRestaurants\Addons;

defined('ABSPATH') or die('No script kiddies please!');

use E4J\VCM\Integrations\Extensions\VikRestaurants\Addon as VikRestaurantsAddon;
use E4J\VCM\Integrations\Extensions\VikRestaurants\Helpers\Taxes\TaxHelper;
use E4J\VCM\Integrations\Order\ExtraServicesManager;
use E4J\VCM\Integrations\Order\OrderRegistryPersistor;
use E4J\VCM\Integrations\Order\Registry\DatabaseOrderLoader;

/**
 * Implements a new payment method for the customers that want to register the booked/ordered items
 * under the bill of the room. The payment method is able to auto detect the previously booked
 * room. Otherwise, the customer will be asked to specify a PIN Code.
 * 
 * @since 1.9.27
 */
class RoomBillPaymentAddon extends VikRestaurantsAddon
{
    /**
     * @inheritDoc
     */
    public function implement()
    {
        ///////////////////////////
        ///// VIK RESTAURANTS /////
        ///////////////////////////

        // implement room bill payment method according to the correct platform
        if (\E4J\VCM\Platform\Detector::isWordPress()) {
            \E4J\VCM\Integrations\Extensions\VikRestaurants\Helpers\RoomBill\WordPress\PaymentMethod::setup();
        } else {
            /**
             * @todo implement Joomla payment method
             */
            // \E4J\VCM\Integrations\Extensions\VikRestaurants\Helpers\RoomBill\Joomla\PaymentMethod::setup($this->vreDispatcher);
        }

        $this->vreDispatcher->subscribe('onAfterSaveReservationLate', [$this, 'refreshRestaurantBookingBill']);
        $this->vreDispatcher->subscribe('onAfterSaveTkreservationLate', [$this, 'refreshTakeAwayBookingBill']);
        $this->vreDispatcher->subscribe('onBeforeDeleteResprod', [$this, 'removeRestaurantItemFromBill']);
        $this->vreDispatcher->subscribe('onBeforeDeleteTkresprod', [$this, 'removeTakeAwayItemFromBill']);
        $this->vreDispatcher->subscribe('onStatusChangeRestaurantReservation', [$this, 'clearBillWhenCancelledReservation']);
        $this->vreDispatcher->subscribe('onStatusChangeTakeawayOrder', [$this, 'clearBillWhenCancelledOrder']);

        ////////////////////////////
        //////// VIK BOOKING ///////
        ////////////////////////////

        $this->vboDispatcher->subscribe('onAfterSaveBookingHistoryVikBooking', [$this, 'setPaidReservation']);
        $this->vboDispatcher->subscribe('onAfterSaveBookingHistoryVikBooking', [$this, 'setPaidOrder']);

    }

    /**
     * Trigger event to let the plugins be notified every time a restaurant reservation gets saved.
     * In case the reservation is approved and assigned to the room bill payment, the system will
     * automatically refresh the bill of the assigned VBO reservation, if any.
     *
     * @param   array  $data  The details of the saved reservation.
     *
     * @return  void
     */
    public function refreshRestaurantBookingBill(array $data)
    {
        try {
            // get reservation details
            $reservation = \VREOrderFactory::getReservation($data['id']);
        } catch (\Exception $e) {
            // an error has occurred
            return;
        }

        if ($reservation->statusRole !== 'APPROVED') {
            return;
        }

        $container = \VCMFactory::getContainer();

        /** @var E4J\VCM\MVC\Model */
        $bookingRelationModel = $container->get('vikchannelmanager.models.bookings.relations');

        /** @var object */
        $bookingRelation = $bookingRelationModel->getItem([
            'id_foreign' => (int) $reservation->id,
            'context' => 'vre.res',
        ]);

        if (!$bookingRelation) {
            // no booking linked to the updated reservation
            return;
        }

        // load the booking details from scratch
        $orderRegistry = new DatabaseOrderLoader(['id' => $bookingRelation->id_order]);

        // prepare instance to deal with extra services
        $extraServicesManager = $container->get(ExtraServicesManager::class, $orderRegistry);

        // prepare tax options
        $taxOptions = [
            'lang'    => \VikRestaurants::getDefaultLanguage(),
            'id_user' => $reservation->id_user,
        ];

        // iterate all the ordered items
        foreach ($reservation->items as $item) {
            // make sure the item has a total gross
            if ($item->gross > 0) {
                // obtain tax details for the ordered item
                $vat = TaxHelper::getVAT($item->id_product, 'restaurant.menusproduct', $taxOptions);

                // prepend selected units to the item name
                $serviceName = $item->quantity . 'x ' . $item->name;

                $totals = (object) [
                    'net' => $item->net,
                    'tax' => $item->tax,
                    'gross' => $item->gross,
                ];

                // register extra service
                $extraServicesManager->addService($serviceName, $totals, $vat, 'vikrestaurants.res.item.' . $item->id);
            } else {
                // the item has no cost, try to remove it from the bill
                $extraServicesManager->removeService('vikrestaurants.res.item.' . $item->id);
            }
        }

        // preserve only the rooms with ID equal to the registered booking relation (only one should match)
        $rooms = array_filter($orderRegistry->getRooms(), fn($room) => $room->id == $bookingRelation->id_order_room);
        $roomIndex = key($rooms);

        // apply changes for the previously assigned room
        $extraServicesManager->commit((int) ($roomIndex ?: 0));
    }

    /**
     * Trigger event to let the plugins be notified every time a take-away order gets saved.
     * In case the order is approved and assigned to the room bill payment, the system will
     * automatically refresh the bill of the assigned VBO reservation, if any.
     *
     * @param   array  $data  The details of the saved order.
     *
     * @return  void
     */
    public function refreshTakeAwayBookingBill(array $data)
    {
        try {
            // get order details
            $order = \VREOrderFactory::getOrder($data['id']);
        } catch (\Exception $e) {
            // an error has occurred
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
            'context' => 'vre.ord',
        ]);

        if (!$bookingRelation) {
            // no booking linked to the updated order
            return;
        }

        // load the booking details from scratch
        $orderRegistry = new DatabaseOrderLoader(['id' => $bookingRelation->id_order]);

        // prepare instance to deal with extra services
        $extraServicesManager = $container->get(ExtraServicesManager::class, $orderRegistry);

        // prepare tax options
        $taxOptions = [
            'lang'    => \VikRestaurants::getDefaultLanguage(),
            'id_user' => $order->id_user,
        ];

        // iterate all the ordered items
        foreach ($order->items as $item) {
            // make sure the item has a total gross
            if ($item->gross > 0) {
                // obtain tax details for the ordered item
                $vat = TaxHelper::getVAT($item->id_product, 'takeaway.item', $taxOptions);

                // prepend selected units to the item name
                $serviceName = $item->quantity . 'x ' . $item->name;

                $totals = (object) [
                    'net' => $item->net,
                    'tax' => $item->tax,
                    'gross' => $item->gross,
                ];

                // register extra service
                $extraServicesManager->addService($serviceName, $totals, $vat, 'vikrestaurants.ord.item.' . $item->id);
            } else {
                // the item has no cost, try to remove it from the bill
                $extraServicesManager->removeService('vikrestaurants.ord.item.' . $item->id);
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
     * are going to be deleted. We use this hook to detach the deleted items
     * from the bill of the assigned reservation, if any.
     * 
     * @param   mixed  $ids  Either an array or the ID of the record(s) to delete.
     * 
     * @return  bool   False to abort the deleting process.
     */
    public function removeRestaurantItemFromBill($ids)
    {
        $container = \VCMFactory::getContainer();

        // for each reservation ID, holds the matching VBO order registry
        $assignmentsLookup = [];

        /** @var E4J\VCM\MVC\Model */
        $bookingRelationModel = $container->get('vikchannelmanager.models.bookings.relations');

        foreach ((array) $ids as $id)
        {
            // load item details
            $item = \JModelVRE::getInstance('resprod')->getItem((int) $id);

            if (!$item) {
                // item not found, skip it
                continue;
            }

            $resId = (int) $item->id_reservation;

            if (!isset($assignmentsLookup[$resId])) {
                $assignmentsLookup[$resId] = null;

                /** @var object */
                $bookingRelation = $bookingRelationModel->getItem([
                    'id_foreign' => $resId,
                    'context' => 'vre.res',
                ]);

                if (!$bookingRelation) {
                    // the reservation is not assigned to any bookings
                    continue;
                }

                // cache result to avoid duplicate queries
                $assignmentsLookup[$resId] = new DatabaseOrderLoader(['id' => (int) $bookingRelation->id_order]);
            }

            try {
                // prepare instance to deal with extra services
                $extraServicesManager = $container->get(ExtraServicesManager::class, $assignmentsLookup[$resId]);

                // try to detach the extra service
                $extraServicesManager->removeService('vikrestaurants.res.item.' . $item->id);       
            } catch (\Exception $error) {
                // the booking no longer exists, move on safely
            }
        }
    }

    /**
     * Trigger event to allow the plugins to post-process the records that
     * are going to be deleted. We use this hook to detach the deleted items
     * from the bill of the assigned reservation, if any.
     * 
     * @param   mixed  $ids  Either an array or the ID of the record(s) to delete.
     * 
     * @return  bool   False to abort the deleting process.
     */
    public function removeTakeAwayItemFromBill($ids)
    {
        $container = \VCMFactory::getContainer();

        // for each order ID, holds the matching VBO order registry
        $assignmentsLookup = [];

        /** @var E4J\VCM\MVC\Model */
        $bookingRelationModel = $container->get('vikchannelmanager.models.bookings.relations');

        foreach ((array) $ids as $id)
        {
            // load item details
            $item = \JModelVRE::getInstance('tkresprod')->getItem((int) $id);

            if (!$item) {
                // item not found, skip it
                continue;
            }

            $ordId = (int) $item->id_res;

            if (!isset($assignmentsLookup[$ordId])) {
                $assignmentsLookup[$ordId] = null;

                /** @var object */
                $bookingRelation = $bookingRelationModel->getItem([
                    'id_foreign' => $ordId,
                    'context' => 'vre.ord',
                ]);

                if (!$bookingRelation) {
                    // the order is not assigned to any bookings
                    continue;
                }

                // cache result to avoid duplicate queries
                $assignmentsLookup[$ordId] = new DatabaseOrderLoader(['id' => (int) $bookingRelation->id_order]);
            }

            try {
                // prepare instance to deal with extra services
                $extraServicesManager = $container->get(ExtraServicesManager::class, $assignmentsLookup[$ordId]);

                // try to detach the extra service
                $extraServicesManager->removeService('vikrestaurants.ord.item.' . $item->id);       
            } catch (\Exception $error) {
                // the booking no longer exists, move on safely
            }
        }
    }

    /**
     * Trigger event to let the plugins be notified every time the status of the restaurant reservation changes.
     * Whenever a room booking gets cancelled, the ordered items are automatically removed from the bill of the
     * assigned booking, if any.
     *
     * @param   array  $data  The details of the saved reservation.
     *
     * @return  void
     */
    public function clearBillWhenCancelledReservation(array $data)
    {
        // check whether the reservation were previously approved
        $wasApproved = \JHtml::_('vrehtml.status.isapproved', 'restaurant', (string) $data['prev']);
        // check whether the reservation is now approved
        $isApproved = \JHtml::_('vrehtml.status.isapproved', 'restaurant', $data['status']);

        // proceed only in case the order was approved and now isn't any longer
        if (!$wasApproved || $isApproved) {
            return;
        }

        try {
            // get reservation details
            $reservation = \VREOrderFactory::getReservation($data['id']);
        } catch (\Exception $e) {
            // an error has occurred
            return;
        }

        $container = \VCMFactory::getContainer();

        /** @var E4J\VCM\MVC\Model */
        $bookingRelationModel = $container->get('vikchannelmanager.models.bookings.relations');

        /** @var object */
        $bookingRelation = $bookingRelationModel->getItem([
            'id_foreign' => (int) $reservation->id,
            'context' => 'vre.res',
        ]);

        if (!$bookingRelation) {
            // no booking linked to the updated reservation
            return;
        }

        // load the booking details from scratch
        $orderRegistry = new DatabaseOrderLoader(['id' => $bookingRelation->id_order]);

        // prepare instance to deal with extra services
        $extraServicesManager = $container->get(ExtraServicesManager::class, $orderRegistry);

        foreach ($reservation->items as $item) {
            // detach the item from the booking bill
            $extraServicesManager->removeService('vikrestaurants.res.item.' . $item->id);
        }
    }

    /**
     * Trigger event to let the plugins be notified every time the status of the take-away prder changes.
     * Whenever a room booking gets cancelled, the ordered items are automatically removed from the bill of the
     * assigned booking, if any.
     *
     * @param   array  $data  The details of the saved order.
     *
     * @return  void
     */
    public function clearBillWhenCancelledOrder(array $data)
    {
        // check whether the order were previously approved
        $wasApproved = \JHtml::_('vrehtml.status.isapproved', 'takeaway', (string) $data['prev']);
        // check whether the order is now approved
        $isApproved = \JHtml::_('vrehtml.status.isapproved', 'takeaway', $data['status']);

        // proceed only in case the order was approved and now isn't any longer
        if (!$wasApproved || $isApproved) {
            return;
        }

        try {
            // get order details
            $order = \VREOrderFactory::getOrder($data['id']);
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
            'context' => 'vre.ord',
        ]);

        if (!$bookingRelation) {
            // no booking linked to the updated order
            return;
        }

        // load the booking details from scratch
        $orderRegistry = new DatabaseOrderLoader(['id' => $bookingRelation->id_order]);

        // prepare instance to deal with extra services
        $extraServicesManager = $container->get(ExtraServicesManager::class, $orderRegistry);

        foreach ($order->items as $item) {
            // detach the item from the booking bill
            $extraServicesManager->removeService('vikrestaurants.ord.item.' . $item->id);
        }
    }

    /**
     * Observes the PAID status event for a booking and updates it accordingly on the linked
     * restaurant reservation, if any.
     * 
     * @param   object      $data     The booking history data.
     * @param   array|null  $booking  The previous booking information.
     * 
     * @return  void
     */
    public function setPaidReservation(object $data, ?array $booking)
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
            'context' => 'vre.res',
        ]);

        if (!$bookingRelation) {
            // no reservation linked to the paid booking
            return;
        }

        // obtain paid status
        $paidStatusCode = \JHtml::_('vrehtml.status.paid', 'restaurant', 'code');

        $resModel = \JModelVRE::getInstance('reservation');

        // recover reservation details
        $reservation = $resModel->getItem((int) $bookingRelation->id_foreign);

        if ($reservation) {
            // update the status and the total amount paid
            $resModel->save([
                'id'             => $reservation->id,
                'tot_paid'       => $reservation->bill_value,
                'status'         => $paidStatusCode,
                'status_comment' => \JText::sprintf('VCM_VAP_STATUS_CHANGE_BILL_PAID', (int) $data->idorder),
            ]);
        }
    }

    /**
     * Observes the PAID status event for a booking and updates it accordingly on the linked
     * take-away order, if any.
     * 
     * @param   object      $data     The booking history data.
     * @param   array|null  $booking  The previous booking information.
     * 
     * @return  void
     */
    public function setPaidOrder(object $data, ?array $booking)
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
            'context' => 'vre.ord',
        ]);

        if (!$bookingRelation) {
            // no order linked to the paid booking
            return;
        }

        // obtain paid status
        $paidStatusCode = \JHtml::_('vrehtml.status.paid', 'takeaway', 'code');

        $resModel = \JModelVRE::getInstance('tkreservation');

        // recover reservation details
        $order = $resModel->getItem((int) $bookingRelation->id_foreign);

        if ($order) {
            // update the status and the total amount paid
            $resModel->save([
                'id'             => $order->id,
                'tot_paid'       => $order->total_to_pay,
                'status'         => $paidStatusCode,
                'status_comment' => \JText::sprintf('VCM_VAP_STATUS_CHANGE_BILL_PAID', (int) $data->idorder),
            ]);
        }
    }
}
