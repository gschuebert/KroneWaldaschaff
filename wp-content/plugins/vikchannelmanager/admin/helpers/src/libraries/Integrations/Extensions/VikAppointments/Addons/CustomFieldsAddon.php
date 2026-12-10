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
use E4J\VCM\Integrations\Order\OrderRegistryPersistor;

/**
 * Auto-fills the custom fields of VikAppointments with the customer details already specified
 * for the booking/customer assigned to the current session.
 * 
 * @since 1.9.27
 */
class CustomFieldsAddon extends VikAppointmentsAddon
{
    /**
     * @inheritDoc
     */
    public function implement()
    {
        ////////////////////////////
        ///// VIK APPOINTMENTS /////
        ////////////////////////////

        $this->vapDispatcher->subscribe('onBeforeAutoPopulateCustomFields', [$this, 'fillCustomFieldsData']);

    }

    /**
     * Trigger hook to allow external plugins to prepare the user data before auto-populating the custom fields.
     * 
     * We can retrieve the order assigned to the current user and extract the custom fields already specified.
     * This way, nominative, email and phone number fields will be automatically filled-in.
     *
     * @param   object  &$user  The details of the user.
     * 
     * @return  void
     */
    public function fillCustomFieldsData(object &$user)
    {
        if (isset($user->guest) && !$user->guest) {
            // do nothing in case of registered user
            return;
        }

        $cpin = \VikBooking::getCPinIstance();

        /** @var object|false  fetch VBO order details */
        $booking = \VCMFactory::getContainer()->get(OrderRegistryPersistor::class)->getRegistry()->getOrder();

        if ($booking) {
            // load customer from the order ID
            $customer = $cpin->getCustomerFromBooking($booking->id);
        } else {
            // load customer according to the registered CPIN (if any)
            $customer = $cpin->loadCustomerDetails();
        }

        if (!$customer) {
            // unable to detect the customer
            return;
        }

        // create a new user from scratch
        $user = new \stdClass;
        $user->name  = trim($customer['first_name'] . ' ' . $customer['last_name']);
        $user->email = $customer['email'];
        $user->phone = $customer['phone'];
        $user->country = $customer['country'] ?: ($booking->country ?? null);

        if (!empty($booking->custmail)) {
            // prefer the email assigned to the reservation
            $user->email = $booking->custmail;
        }

        if (!empty($booking->phone)) {
            // prefer the email assigned to the reservation
            $user->phone = $booking->phone;
        }

        // check whether the phone doesn't start with a dial code
        if ($user->phone && !preg_match("/^(\+|00)/", (string) $user->phone)) {
            // use specified country or fallback to default one
            $country = $user->country ?: \VAPCustomFieldsLoader::getDefaultCountryCode();

            if ($country) {
                $key = strlen($country) == 3 ? 'country_3_code' : 'country_2_code';

                // fetch country details
                $country = \JModelVAP::getInstance('country')->getItem([$key => $country]);

                if ($country) {
                    // add dial code at the beginning of the phone number
                    $user->phone = $country->phone_prefix . $user->phone;
                }
            }
        }
    }
}
