<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

defined('ABSPATH') or die('No script kiddies please!');

/**
 * Webhook notification for setting the OTA (messaging) thread ID to a Vrbo reservation.
 * 
 * @since 1.9.35
 */
class VCMWebhookNotificationVrboReservationthreadid extends VCMWebhookNotificationaware
{
    /**
     * @inheritDoc
     */
    public function process(VCMLogInterface $logger)
    {
        // convert payload data into an array for a better ease of use
        $data = new JRegistry($this->payload->get('data', []));

        // gather expected payload data values
        $reservationId = $data->get('reservation_id', null);
        $threadId = $data->get('thread_id', null);

        if (empty($reservationId) || empty($threadId)) {
            throw new Exception('Missing required data.', 400);
        }

        // start booking registry (by querying the given PMS booking ID)
        $registry = VBOBookingRegistry::getInstance(['id' => (int) $reservationId]);

        if (!$registry->getProperty('idorderota') || stripos((string) $registry->getProperty('channel', ''), 'vrbo') === false) {
            throw new Exception('Reservation not found.', 404);
        }

        // get booking OTA type data
        $typeData = $registry->getOTATypeData();

        // set given thread ID
        $typeData['thread_id'] = (string) $threadId;

        // update booking OTA type data
        VBOModelReservation::getInstance()->updateOTATypeData($typeData, $registry->getID());

        // terminate the process by sending to output the reservation IDs and thread ID
        VCMHttpDocument::getInstance()->json([
            'reservation_id' => $registry->getID(),
            'ota_booking_id' => (string) $registry->getProperty('idorderota'),
            'ota_thread_id'  => $typeData['thread_id'],
        ]);
    }
}