<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

// No direct access
defined('ABSPATH') or die('No script kiddies please!');

/**
 * Messaging template decorator helper.
 * 
 * @since 1.9.19
 */
trait VCMMessagingTemplateHelper
{
    /**
     * Returns a list of default tags for the booking scope.
     * 
     * @return  array
     */
    protected function getDefaultBookingTags()
    {
        // default starting date
        $defaultCheckinTs  = time();
        $defaultCheckoutTs = strtotime('+3 days');

        // use preferred date format
        $dateFormat = VikChannelManager::getClearDateFormat(true);

        // load the details of the very first room
        $room = VikBooking::getAvailabilityInstance(true)->loadRooms([], 1);
        $room = reset($room);

        // default parameters
        return [
            // guest parameters
            'guest_first_name' => 'John',
            'guest_last_name'  => 'Smith',
            'guest_full_name'  => 'John Smith',
            // check-in parameters
            'checkin_date'    => date($dateFormat, $defaultCheckinTs),
            'checkin_time'    => '14:00',
            'checkin_day'     => date('d', $defaultCheckinTs),
            'checkin_month'   => JHtml::_('date', $defaultCheckinTs, 'M', date_default_timezone_get()),
            'checkin_year'    => date('Y', $defaultCheckinTs),
            'checkin_weekday' => JHtml::_('date', $defaultCheckinTs, 'l', date_default_timezone_get()),
            // check-out parameters
            'checkout_date'    => date($dateFormat, $defaultCheckoutTs),
            'checkout_time'    => '12:00',
            'checkout_day'     => date('d', $defaultCheckoutTs),
            'checkout_month'   => JHtml::_('date', $defaultCheckoutTs, 'M', date_default_timezone_get()),
            'checkout_year'    => date('Y', $defaultCheckoutTs),
            'checkout_weekday' => JHtml::_('date', $defaultCheckoutTs, 'l', date_default_timezone_get()),
            // party parameters
            'party_tot_adults'   => '2',
            'party_tot_children' => '1',
            'party_tot_guests'   => '3',
            'party_tot_pets'     => '1',
            // listing parameters
            'listing_name'    => $room['name'],
            'listing_address' => VCMOtaListing::getInstance()->getLocation($room['id'])['address'] ?? '/',
            // stand-alone parameters
            'tot_nights'    => '3',
            'booking_link'  => JUri::root(),
        ];
    }
}
