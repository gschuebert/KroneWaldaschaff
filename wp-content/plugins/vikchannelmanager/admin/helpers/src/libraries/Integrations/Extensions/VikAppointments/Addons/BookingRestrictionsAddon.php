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
 * This integration restrict the booking period in case an order with VikBooking is detected.
 * When a customer visits the booking page of a service, in case there's a VBO order saved
 * within the user state, the customer will be able to see and pick only the dates in the
 * range of its stay [checkin, checkout].
 * 
 * @since 1.9.27
 */
class BookingRestrictionsAddon extends VikAppointmentsAddon
{
    /**
     * @inheritDoc
     */
    public function implement()
    {
        ////////////////////////////
        ///// VIK APPOINTMENTS /////
        ////////////////////////////

        $this->vapDispatcher->subscribe('onBeforeFetchCalendarData', [$this, 'switchCalendarLayout']);
        $this->vapDispatcher->subscribe('onAfterFetchCalendarData', [$this, 'restrictBookingCalendar']);

    }

    /**
     * Trigger hook before fetching the data needed to display a calendar.
     * 
     * In case of assigned VBO order (future), switches the layout to "weekly" and configures
     * the start publishing date.
     *
     * @param   array  &$options  An array of search options.
     * 
     * @return  void
     */
    public function switchCalendarLayout(array &$options)
    {
        /** @var object|false  fetch VBO order details */
        $booking = \VCMFactory::getContainer()->get(OrderRegistryPersistor::class)->getRegistry()->getOrder();

        if (!$booking) {
            // booking not set in request
            return;
        }

        $checkin  = date('Y-m-d', $booking->checkin);
        $checkout = date('Y-m-d', $booking->checkout);

        if ($checkout < \JHtml::_('date', 'now', 'Y-m-d')) {
            // do nothing, the registered booking is in the past
            return;
        }
        
        // switch to weekly layout
        $options['layout'] = 'weekly';

        // set the initial date equals to the booking check-in
        $options['date'] = $checkin;

        // define the maximum number of days that should be displayed per page
        $options['numdays'] = 3;

        // Calculate the difference (in days) between the check-in and the check-out.
        // In case the resulting amount is lower than $options['numdays'], overwrite it.
        $diff = \VAPDateHelper::diff($checkin, $checkout, 'days');
        $options['numdays'] = min([$diff + 1, $options['numdays']]);

        // in case the selected date is not in the checkin-checkout range, reset it to the check-in date
        if (empty($options['start']) || $options['start'] < $checkin || $options['start'] > $checkout) {
            $options['start'] = $checkin;
        }
    }

    /**
     * Trigger hook after fetching the data needed to display a calendar.
     * 
     * In case of assigned VBO order (future), disables the "next" button
     * of the weekly calendar and hides all the days after the check-out.
     * 
     * A disclaimer is also added above the calendar to inform the customer
     * that the dates are filtered according to the detected booking.
     *
     * @param   object  $calendar  The object holding the calendar data.
     * @param   array   $options   An array of calendar options.
     * 
     * @return  void
     */
    public function restrictBookingCalendar(object $calendar, array $options)
    {
        /** @var object|false  fetch VBO order details */
        $booking = \VCMFactory::getContainer()->get(OrderRegistryPersistor::class)->getRegistry()->getOrder();

        if (!$booking) {
            // booking not set in request
            return;
        }

        $checkin  = date('Y-m-d', $booking->checkin);
        $checkout = date('Y-m-d', $booking->checkout);

        if ($checkout < \JHtml::_('date', 'now', 'Y-m-d')) {
            // do nothing, the registered booking is in the past
            return;
        }

        // hide dropdown to pick a month
        $calendar->select = [];

        // in case the previous page is lower than the booking check-in, disable prev button
        if ($calendar->prev < $checkin) {
            $calendar->prev = null;
        }

        // in case the next page is higher than the booking check-out, disable next button
        if ($calendar->next > $checkout) {
            $calendar->next = null;
        }

        // get rid of the dates that exceed the booking check-out
        $calendar->days = array_values(array_filter($calendar->days, fn($day) => $day->date <= $checkout));

        // prepare script data
        $ordnum = $booking->idorderota ?: $booking->confirmnumber;
        \JText::script('VCM_VAP_BOOKING_ELIGIBLE_DATES');

        \JFactory::getDocument()->addScriptDeclaration(
<<<JS
(function($) {
    'use strict';

    $(function() {
        const disclaimer = $('<div></div>')
            .html(Joomla.JText._('VCM_VAP_BOOKING_ELIGIBLE_DATES').replace(/%s/, '{$ordnum}'))
            .css('margin-top', '20px')
            .css('text-align', 'right')
            .css('font-style', 'italic')
            .css('font-size', 'smaller');

        disclaimer.insertBefore('#weeklycal-wrapper');
    });
})(jQuery);
JS
        );
    }
}
