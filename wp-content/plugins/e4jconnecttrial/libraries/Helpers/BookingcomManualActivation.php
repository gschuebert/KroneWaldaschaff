<?php
/** 
 * @package     E4jConnect Trial - Libraries
 * @subpackage  helpers
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2023 E4J s.r.l. All Rights Reserved.
 * @license     http://www.gnu.org/licenses/gpl-2.0.html GNU/GPL
 * @link        https://vikwp.com
 */

namespace E4JConnect\Trial\Helpers;

// No direct access
defined('ABSPATH') or die('No script kiddies please!');

/**
 * This helper class is used to approximatively estimate the time that we will
 * take in order to approve a pending connection request with Booking.com.
 *
 * @since 1.1
 */
class BookingcomManualActivation
{
    /**
     * The estimated time will be calculated according to the opening
     * times of our company.
     * 
     * - In case the current day is Late Friday, Saturday or Sunday: next Monday morning.
     * - In case the current time is between 9 and 17: 15 minutes.
     * - Otherwise the remaining hours to the next morning at 9.
     * 
     * @param   string  $date  The referring date time.
     * 
     * @return  int     The estimated time, in minutes.
     */
    public function estimateTime(?string $date = null)
    {
        // create object for the provided date time
        $date = \JFactory::getDate($date ?: 'now');
        $date->setTimezone(new \DateTimeZone('Europe/Rome'));

        $weekDay = (int) $date->format('w', true);
        $hours   = (int) $date->format('H', true);

        // check if we have a late Friday (17+ Europe/Rome), a Saturday or a Sunday
        if (in_array($weekDay, [6, 0]) || ($weekDay == 5 && $hours > 17))
        {
            // find the next monday morning (at 9:00 Europe/Rome)
            $nextMonday = clone $date;
            $nextMonday->modify('Monday next week');
            $nextMonday->modify('9:00');

            // calculate difference interval between these dates
            $diff = $date->diff($nextMonday);

            // convert difference in minutes
            return $diff->d * 1440 + $diff->h * 60 + $diff->i;
        }

        // check if are during the working time
        if ($hours >= 9 && $hours <= 17)
        {
            // always 15 minutes
            return 15;
        }

        // out of working time, calculate the hours to the next morning (9 Europe/Rome)
        return max(1, $hours > 9 ? (24 - $hours) + 9 : 9 - $hours) * 60;
    }

    /**
     * Converts the provided minutes into a human readable string.
     * 
     * @param   int  $minutes  The minutes to convert.
     * 
     * @return  string  A formatted string.
     */
    public function toHuman(int $minutes)
    {
        if ($minutes < 60)
        {
            // less than 60 minutes
            return sprintf(
                _n(
                    '1 minute',
                    '%d minutes',
                    $minutes,
                    'e4jconnecttrial'
                ),
                $minutes
            );
        }

        // convert minutes into hours
        $hours = ceil($minutes / 60);

        if ($hours < 24)
        {
            // less than 24 hours
            return sprintf(
                _n(
                    '1 hour',
                    '%d hours',
                    $hours,
                    'e4jconnecttrial'
                ),
                $hours
            );
        }

        // convert hours into days
        $days = round($hours / 24);

        return sprintf(
            _n(
                '1 day',
                '%d days',
                $days,
                'e4jconnecttrial'
            ),
            $days
        );
    }
}
