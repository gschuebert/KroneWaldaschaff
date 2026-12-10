<?php
/** 
 * @package     E4jConnect Trial - Libraries
 * @subpackage  activation
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2023 E4J s.r.l. All Rights Reserved.
 * @license     http://www.gnu.org/licenses/gpl-2.0.html GNU/GPL
 * @link        https://vikwp.com
 */

namespace E4JConnect\Trial\Activation\Provider\Helpers;

// No direct access
defined('ABSPATH') or die('No script kiddies please!');

/**
 * Helper trait used to perform an auto-bulk on Booking.com to keep
 * the availability and rates up to date.
 * 
 * @since 1.0
 */
trait BookingcomSynchronizer
{
    /**
     * Transmits the availability and rates to Booking.com
     * 
     * @param   string  $apiKey
     * @param   string  $hotelId (@deprecated 1.3  unused argument)
     * 
     * @return  void
     */
    public function autoBulk(string $apiKey, ?string $hotelId = null)
    {
        if (E4JCONNECTTRIAL_DEBUG)
        {
            // do not launch the auto-bulk if we are in debug mode (423 means locked)
            throw new \BadMethodCallException('Booking.com auto-bulk was not launched because of the enabled DEBUG mode.', 423);
        }

        $tz = new \DateTimeZone(
            \JFactory::getApplication()->get('offset', 'UTC')
        );

        $dt = new \DateTime('now', $tz);

        \VikChannelManager::autoBulkActions([
            'from_date' => $dt->format('Y-m-d'),
            'to_date'   => $dt->modify('+9 months')->format('Y-m-d'),
            'uniquekey' => \VikChannelManagerConfig::BOOKING,
        ]);
    }
}
