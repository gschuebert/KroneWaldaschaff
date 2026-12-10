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
 * This integration restrict the booking period in case an order with VikBooking is detected.
 * When a customer visits the booking/ordering page, in case there's a VBO order saved within
 * the user state, the customer will be able to see and pick only the dates in the range of
 * its stay [checkin, checkout].
 * 
 * @since 1.9.27
 */
class BookingRestrictionsAddon extends VikRestaurantsAddon
{
    /**
     * @inheritDoc
     */
    public function implement()
    {
        ///////////////////////////
        ///// VIK RESTAURANTS /////
        ///////////////////////////

        $this->vreDispatcher->subscribe('onAfterDispatchVikRestaurants', [$this, 'restrictBookingCalendar']);

    }

    /**
     * Trigger hook after dispatching the controller of VikRestaurants.
     * 
     * In case of assigned VBO order (future), registers a script to restrict the bounds (min/max dates)
     * of the page datepickers, which are set equal to the checkin and checkout of the room booking.
     * 
     * @return  void
     */
    public function restrictBookingCalendar()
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

        // prepare script data
        $ordnum = $booking->idorderota ?: $booking->confirmnumber;
        \JText::script('VCM_VAP_BOOKING_ELIGIBLE_DATES');

        \JFactory::getDocument()->addScriptDeclaration(
<<<JAVASCRIPT
(function($) {
    'use strict';

    let restricted = [];

    $(function() {
        // observe any value change on all the datepickers
        $(window).on('changed.specialday', (event) => {
            const datepicker = event.target;

            // make sure the same datepicker hasn't been already restricted
            if (restricted.includes(datepicker)) {
                return;
            }

            // do not restrict this datepicker more than once
            restricted.push(datepicker);

            const currentDate = $(datepicker).datepicker('getDate');
            const minDate = new Date('{$checkin} 00:00:00');
            const maxDate = new Date('{$checkout} 00:00:00');

            // restrict date bounds
            $(datepicker).datepicker('option', 'minDate', minDate);
            $(datepicker).datepicker('option', 'maxDate', maxDate);

            if (currentDate < minDate || currentDate > maxDate) {
                // In case the currently selected date is out of bounds, use the minimum one.
                // Trigger change event to notify all the attached listeners.
                $(datepicker).datepicker('setDate', minDate).trigger('change');
            }
        });

        // create disclaimer for the customer
        const disclaimer = $('<div class="vbo-disclaimer"></div>')
            .html(Joomla.JText._('VCM_VAP_BOOKING_ELIGIBLE_DATES').replace(/%s/, '{$ordnum}'))
            .css('font-style', 'italic')
            .css('font-size', 'smaller');

        // show disclaimer before the special day instructions
        let target = '.specialday-instr';

        if ($(target).length == 0) {
            // in case the instructions box is not visible (take-away page),
            // display the disclaimer before the form
            target = '#vrmenuform';
        }

        // insert disclaimer before the given target
        disclaimer.insertBefore(target);
    });
})(jQuery);
JAVASCRIPT
        );
    }
}
