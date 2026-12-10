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
use E4J\VCM\Integrations\Order\OrderRegistryPersistor;

/**
 * Auto-fills the custom fields of VikRestaurants with the customer details already specified
 * for the booking/customer assigned to the current session.
 * 
 * @since 1.9.27
 */
class CustomFieldsAddon extends VikRestaurantsAddon
{
    /**
     * @inheritDoc
     */
    public function implement()
    {
        ///////////////////////////
        ///// VIK RESTAURANTS /////
        ///////////////////////////

        $this->vreDispatcher->subscribe('onBeforeAutoPopulateCustomFields', [$this, 'fillCustomFieldsData']);
        $this->vreDispatcher->subscribe('onLoadConfigurationSetting', [$this, 'preferTakeawayForRoomBookings']);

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
            $country = $user->country ?: \E4J\VikRestaurants\CustomFields\Helpers\FieldsHelper::getDefaultCountryCode();

            if ($country) {
                $db = \JFactory::getDbo();

                $key = strlen($country) == 3 ? 'country_3_code' : 'country_2_code';

                $query = $db->getQuery(true)
                    ->select($db->qn('phone_prefix'))
                    ->from($db->qn('#__vikrestaurants_countries'))
                    ->where($db->qn($key) . ' = ' . $db->q($country));

                $db->setQuery($query, 0, 1);
                $dialCode = $db->loadResult();

                if ($dialCode) {
                    // add dial code at the beginning of the phone number
                    $user->phone = $dialCode . $user->phone;
                }
            }
        }
    }

    /**
     * Fires after loading a configuration setting.
     * 
     * In case we are in the front-end and there's a booking assigned, forces the "pickup" service
     * as preferred.
     * 
     * @param   string  $key    The setting name.
     * @param   mixed   $value  The configuration value.
     * 
     * @return  mixed   The manipulated value.
     */
    public function preferTakeawayForRoomBookings(string $key, $value)
    {
        if (!\JFactory::getApplication()->isClient('site')) {
            // ignore if we are outside the front-end
            return;
        }

        if ($key !== 'tkdefaultservice') {
            // observe only the "takeaway default service" setting
            return;
        }

        /** @var object|false  fetch VBO order details */
        $booking = \VCMFactory::getContainer()->get(OrderRegistryPersistor::class)->getRegistry()->getOrder();

        if (!$booking) {
            // no booking assigned
            return;
        }

        // prefer "pickup" service
        return 'pickup';
    }
}
