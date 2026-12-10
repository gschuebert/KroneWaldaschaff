<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Integrations\Extensions\VikRestaurants\Helpers\RoomBill;

defined('ABSPATH') or die('No script kiddies please!');

use E4J\VCM\Integrations\Extensions\VikRestaurants\Helpers\Taxes\TaxHelper;
use E4J\VCM\Integrations\Order\ExtraServicesManager;
use E4J\VCM\Integrations\Order\OrderRegistryPersistor;
use E4J\VCM\Integrations\Order\Registry\CustomerOrderDetector;
use E4J\VCM\Integrations\Order\Registry\DatabaseOrderLoader;

/**
 * Payment driver trait to delegate the payments to the room bill.
 * 
 * @since 1.9.27
 */
trait PaymentTrait
{
    /**
     * Returns an associative array to build the form to collect the payment configuration.
     * 
     * @return  array
     */
    public function getForm()
    {
        return [
            // describe the purpose of this payment gateway into an inline info box
            'description' => [
                'type' => 'alert',
                'style' => 'info',
                'hiddenLabel' => true,
                'text' => \JText::_('VCM_VRE_PAYMENT_ROOM_BILL_DESCRIPTION'),
            ],
            // prevent the user from enabling the "Auto-Set Order Confirmed" parameter
            'script' => [
                'type' => 'html',
                'hidden' => true,
                'html' => \JLayoutHelper::render(
                    'integrations.vikrestaurants.payment.roombill.config',
                    [],
                    null,
                    [
                        'component' => 'com_vikchannelmanager',
                        'client' => 'admin',
                    ]
                ),
            ],
        ];
    }

    /**
     * This method is invoked every time a user visits the page of a 
     * reservation with PENDING Status.
     * 
     * @param   \JRegistry  $order   The order info registry.
     * @param   \JRegistry  $params  The payment configuration.
     *
     * @return  void
     */
    public function show($order, $params)
    {
        /** @var E4J\VCM\Integrations\Order\OrderRegistryInterface */
        $registry = \VCMFactory::getContainer()->get(OrderRegistryPersistor::class)->getRegistry();

        $app = \JFactory::getApplication();

        // load booking rooms
        $rooms = $registry->getRooms();

        if (count($rooms) != 1 || $app->input->getBool('error') === true)
        {
            // display payment form
            echo \JLayoutHelper::render(
                'integrations.vikrestaurants.payment.roombill.show', 
                [
                    'booking' => $registry->getOrder(),
                    'rooms'   => $rooms,
                    'order'   => $order,
                    'params'  => $params,
                ],
                null,
                [
                    'component' => 'com_vikchannelmanager',
                    'client' => 'admin',
                ]
            );
        }
        else
        {
            // automatically land to the validation page
            $app->redirect($order->get('notify_url'));
        }
    }

    /**
     * Validates the transaction details sent from the bank. 
     * This method is invoked by the system every time the Notify URL 
     * is visited (the one used in the showPayment() method). 
     * 
     * @param   \JRegistry  $order   The order info registry.
     * @param   \JRegistry  $params  The payment configuration.
     *
     * @return  void
     */
    public function validate($order, $params)
    {
        $app = \JFactory::getApplication();
        $container = \VCMFactory::getContainer();

        $persistor = $container->get(OrderRegistryPersistor::class);

        // load payment form details
        $form = $app->input->get('roombill', [], 'array');

        if (!empty($form['pincode'])) {
            // make sure the PIN code exists
            $customer = \VikBooking::getCPinIstance()->getCustomerByPin($form['pincode']);

            if (!$customer) {
                throw new \RuntimeException("Cannot find any customers with PIN: {$form['pincode']}.", 404);
            }

            // PIN code correct, fetch booking details for this customer
            $orderRegistry = new CustomerOrderDetector;
        } else {
            $bookingId = $persistor->getRegistry()->getOrder()->id ?? null;

            // reload the booking details from scratch
            $orderRegistry = new DatabaseOrderLoader(['id' => $bookingId]);
        }

        // prepare instance to deal with extra services
        $extraServicesManager = $container->get(ExtraServicesManager::class, $orderRegistry);

        if ($order->get('tid') == 0) {
            $this->registerRestaurantExtraServices($extraServicesManager, (int) $order->get('oid'));
        } else {
            $this->registerTakeAwayExtraServices($extraServicesManager, (int) $order->get('oid'));
        }

        /** @var E4J\VCM\MVC\Model */
        $bookingRelationModel = $container->get('vikchannelmanager.models.bookings.relations');

        /** @var object[] */
        $rooms = $orderRegistry->getRooms();

        // register relation with the selected room booking
        $bookingRelationModel->save([
            'context' => 'vre.' . ($order->get('tid') == 0 ? 'res' : 'ord'),
            'id_foreign' => (int) $order->get('oid'),
            'id_order' => $orderRegistry->getOrder()->id,
            'id_order_room' => $rooms[isset($form['index_ord_room']) ? $form['index_ord_room'] : 0]->id,
        ]);

        // apply changes
        $extraServicesManager->commit(isset($form['index_ord_room']) ? $form['index_ord_room'] : 0);

        // update registry to preserve the latest changes
        $persistor->setRegistry($orderRegistry);
    }

    /**
     * This function is called after the payment has been validated for redirect actions.
     * When this method is called, the class is invoked after the validatePayment() function.
     *
     * @param   bool     $status  True in case of success, false otherwise.
     * @param   \JRegistry  $order   The order info registry.
     * @param   \JRegistry  $params  The payment configuration.
     *
     * @return  void
     */
    public function postflight(bool $status, $order, $params)
    {
        $app = \JFactory::getApplication();

        if ($status) {
            // payment successful
            $app->enqueueMessage(\JText::_('VRPAYMENTRECEIVED'));
            $app->redirect($order->get('return_url'));
        } else {
            // add flag to detect whether an error has occurred
            $uri = new \JUri($order->get('error_url'));
            $uri->setVar('error', 1);

            // an error has occurred
            $app->enqueueMessage(\JText::_('VRPAYNOTVERIFIED'), 'error');
            $app->redirect((string) $uri);
        }
    }

    /**
     * Registers the items of a restaurant reservations under the bill of the provided room booking.
     * 
     * @param   ExtraServiceManager  $extraServiceManager
     * @param   int                  $reservationId
     * 
     * @return  void
     */
    protected function registerRestaurantExtraServices(ExtraServicesManager $extraServicesManager, int $reservationId)
    {
        // load the restaurant reservation details
        $reservation = \VREOrderFactory::getReservation($reservationId);

        // prepare tax options
        $taxOptions = [
            'lang'    => \VikRestaurants::getDefaultLanguage(),
            'id_user' => $reservation->id_user,
        ];

        // iterate all registered items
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
            }            
        }
    }

    /**
     * Registers the items of a take-away order under the bill of the provided room booking.
     * 
     * @param   ExtraServiceManager  $extraServiceManager
     * @param   int                  $orderId
     * 
     * @return  void
     */
    protected function registerTakeAwayExtraServices(ExtraServicesManager $extraServicesManager, int $orderId)
    {
        // load the take-away order details
        $order = \VREOrderFactory::getOrder($orderId);

        // prepare tax options
        $taxOptions = [
            'lang'    => \VikRestaurants::getDefaultLanguage(),
            'id_user' => $order->id_user,
        ];

        // iterate all registered items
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
            }            
        }
    }
}
