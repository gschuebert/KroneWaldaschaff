<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Integrations\Extensions\VikAppointments\Helpers\RoomBill;

defined('ABSPATH') or die('No script kiddies please!');

use E4J\VCM\Integrations\Extensions\VikAppointments\Helpers\Taxes\TaxHelper;
use E4J\VCM\Integrations\Order\ExtraServicesManager;
use E4J\VCM\Integrations\Order\OrderRegistryPersistor;
use E4J\VCM\Integrations\Order\Registry\CustomerOrderDetector;
use E4J\VCM\Integrations\Order\Registry\DatabaseOrderLoader;

/**
 * Payment driver trait to delegate the services payments to the room bill.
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
                'type'   => 'html',
                'hidden' => true,
                'html'   => \VAPApplication::getInstance()->alert(\JText::_('VCM_VAP_PAYMENT_ROOM_BILL_DESCRIPTION'), 'info'),
            ],
            // prevent the user from enabling the "Auto-Set Order Confirmed" parameter
            'script' => [
                'type'   => 'html',
                'hidden' => true,
                'html'   => \JLayoutHelper::render(
                    'integrations.vikappointments.payment.roombill.config',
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
                'integrations.vikappointments.payment.roombill.show', 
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
        if ($order->get('type') !== 'appointments') {
            // this payment plugin can only deal with appointments
            return;
        }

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

        // load the order details
        $orderApp = \VAPOrderFactory::getAppointments($order->get('oid'));

        // prepare tax options
        $taxOptions = [
            'lang'    => \VikAppointments::getDefaultLanguage(),
            'id_user' => $orderApp->id_user,
        ];

        /** @var object[] */
        $rooms = $orderRegistry->getRooms();

        /** @var E4J\VCM\MVC\Model */
        $bookingRelationModel = $container->get('vikchannelmanager.models.bookings.relations');

        // iterate all registered appointments
        foreach ($orderApp->appointments as $appointment) {
            // make sure the appointment has a total gross (extra options excluded)
            if ($appointment->totals->gross > 0) {
                // obtain tax details for the booked service
                $vat = TaxHelper::getVAT($appointment->service->id, 'service', $taxOptions);

                // concat appointment ID to the service name
                $serviceName = $appointment->service->name . ' #' . $appointment->id;

                // register extra service
                $extraServicesManager->addService($serviceName, $appointment->totals, $vat, 'vikappointments.' . $appointment->id);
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
                }
            }

            // register relation with the selected room booking
            $bookingRelationModel->save([
                'context' => 'vap.res',
                'id_foreign' => $appointment->id,
                'id_order' => $orderRegistry->getOrder()->id,
                'id_order_room' => $rooms[isset($form['index_ord_room']) ? $form['index_ord_room'] : 0]->id,
            ]);
            
        }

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
            $app->enqueueMessage(\JText::_('VAPPAYMENTRECEIVED'));
            $app->redirect($order->get('return_url'));
        } else {
            // add flag to detect whether an error has occurred
            $uri = new \JUri($order->get('error_url'));
            $uri->setVar('error', 1);

            // an error has occurred
            $app->enqueueMessage(\JText::_('VAPPAYNOTVERIFIED'), 'error');
            $app->redirect((string) $uri);
        }
    }
}
