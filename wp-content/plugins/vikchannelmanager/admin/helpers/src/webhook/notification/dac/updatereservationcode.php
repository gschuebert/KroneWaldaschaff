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
 * Webhook notification for updating a passcode for an OTA reservation.
 * 
 * @since 1.9.30
 */
class VCMWebhookNotificationDacUpdatereservationcode extends VCMWebhookNotificationaware
{
    /**
     * @inheritDoc
     */
    public function process(VCMLogInterface $logger)
    {
        // convert payload data into an array for a better ease of use
        $data = new JRegistry($this->payload->get('data', []));

        // gather expected payload data values
        $otaReservationId = $data->get('ota_reservation_id', null);
        $otaName          = $data->get('ota_name', null);

        /**
         * Action type is usually "update_reservation_code" or "assign_backup_code",
         * but the behaviour won't change for the integration provider, we still try
         * to re-generate passcodes, but in case of "assign_backup_code" we set a flag
         * to control the different behaviour with the OTAs.
         */
        $action = $data->get('action', null);

        if (empty($otaReservationId) || empty($otaName)) {
            throw new Exception('Missing required data.', 400);
        }

        // check if the OTA reservation exists
        $records = VBOModelReservation::getInstance()->setFilters([
            'ota_id'  => $otaReservationId,
            'channel' => $otaName,
        ])->search();

        if (empty($records[0])) {
            throw new Exception('Reservation not found.', 404);
        }

        // start booking registry
        $registry = VBOBookingRegistry::getInstance(['id' => $records[0]['id']]);

        if ($action) {
            // inject DAC passcode generation method for OTAs within the booking registry
            $registry->setProperty('_dac_ota_action', (string) $action);
        }

        // start DAC factory
        $factory = VBOFactory::getDoorAccessControl();

        // re-process booking passcode generation
        $generated = $factory->reprocessBookingGeneration($registry);

        if (!$generated) {
            throw new Exception('Could not generate new access codes for the reservation.', 500);
        }

        // read the new passcodes assigned to the reservation
        $bookingPasscodes = $factory->getBookingDevicePasscodes($registry);

        if (!$bookingPasscodes) {
            throw new Exception('Could not read new access codes for the reservation.', 500);
        }

        // terminate the process by sending to output the newly generated passcodes for the reservation
        VCMHttpDocument::getInstance()->json([
            'passcode' => array_column($bookingPasscodes, 'passcode')[0] ?? null,
            'data'     => $bookingPasscodes,
        ]);
    }
}