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
 * Webhook notification for storing/updating an Airbnb reservation alteration request.
 * 
 * @since 1.9.30
 */
class VCMWebhookNotificationAirbnbResalterrequest extends VCMWebhookNotificationaware
{
    /**
     * @inheritDoc
     */
    public function process(VCMLogInterface $logger)
    {
        // convert payload data into an array for a better ease of use
        $data = new JRegistry($this->payload->get('data', []));

        // gather expected payload data values
        $alterationStay   = (array) $data->get('stay', null);
        $alterationGuests = (array) $data->get('guest_details', null);
        $alterationRooms  = (array) ($data->get('listing_ids', null) ?: $data->get('room_ids', null));
        $otaAlterationId  = $data->get('ota_id', null);
        $otaReservationId = $data->get('ota_booking_id', null) ?: $data->get('ota_reservation_id', null);
        $createdAt        = $data->get('created_at', null);
        $status           = strtolower((string) $data->get('status', 'pending'));
        $initiatedBy      = strtolower((string) $data->get('initiated_by', 'guest'));
        $total            = (float) $data->get('total', 0);
        $totalTaxes       = (float) $data->get('tot_taxes', 0);
        $expectedPayout   = (float) $data->get('expected_payout', 0);

        if (!$alterationStay || empty($otaAlterationId) || empty($otaReservationId)) {
            throw new Exception('Missing required data.', 400);
        }

        // make sure the OTA reservation exists
        $records = VBOModelReservation::getInstance()->setFilters([
            'ota_id'  => $otaReservationId,
            'channel' => 'Airbnb',
        ])->search();

        if (empty($records[0])) {
            throw new Exception('Reservation not found.', 404);
        }

        // start booking registry from current/existing reservation
        $registry = VBOBookingRegistry::getInstance(['id' => $records[0]['id']]);

        // check if we have already an alteration request record for the current PMS booking ID
        $alterationModel = VBOMvcModel::getInstance('alterationrequest');
        $alterationRecord = $alterationModel->getItem(['idorder' => $registry->getID()]);

        if (($alterationRecord->ota_alteration_id ?? null) && $otaAlterationId != $alterationRecord->ota_alteration_id) {
            throw new Exception('An alteration request with a different ID already exists for the current reservation.', 400);
        }

        if (($alterationRecord->ota_reservation_id ?? null) && $otaReservationId != $alterationRecord->ota_reservation_id) {
            throw new Exception('An alteration request with a different OTA booking ID already exists for the current reservation.', 400);
        }

        if ($alterationRooms) {
            // save up initial listings count
            $initialListingsCount = count($alterationRooms);

            // fetch all mapped OTA listings
            $otaMappingData = $this->getOtaListingsMapping($alterationRooms);

            // map OTA listing IDs to corresponding PMS listing IDs
            $alterationRooms = array_values(array_filter(array_map(function($otaListingId) use ($otaMappingData) {
                $pmsListingId = null;
                foreach ($otaMappingData as $otaMapping) {
                    if ($otaMapping['idroomota'] == $otaListingId) {
                        // match found
                        $pmsListingId = (int) $otaMapping['idroomvb'];
                        break;
                    }
                }
                return $pmsListingId;
            }, $alterationRooms)));

            if ($initialListingsCount != count($alterationRooms)) {
                throw new Exception('Some of the involved OTA listing IDs are not known or mapped.', 500);
            }
        }

        if (!empty($alterationStay['checkin'])) {
            // validate Y-m-d date starting format
            if (!preg_match('/^[0-9]{4}\-[0-9]{2}\-[0-9]{2}/', substr((string) $alterationStay['checkin'], 0, 10))) {
                throw new Exception('Invalid check-in date format.', 400);
            }
        }

        if (!empty($alterationStay['checkout'])) {
            // validate Y-m-d date starting format
            if (!preg_match('/^[0-9]{4}\-[0-9]{2}\-[0-9]{2}/', substr((string) $alterationStay['checkout'], 0, 10))) {
                throw new Exception('Invalid check-out date format.', 400);
            }
        }

        // tell whether the alteration request existed, hence we are updating it
        $existed = (bool) ($alterationRecord->id ?? 0);

        // cache registry data in case of update
        $beforeBookingData = $existed ? $registry->getData() : [];
        $beforeBookingRooms = $existed ? $registry->getRooms() : [];

        // set and apply alteration request data within the current registry
        $registry->setAlterationRequest([
            'initiated_by'    => $initiatedBy,
            'status'          => $status,
            'stay'            => $alterationStay,
            'listing_ids'     => $alterationRooms,
            'guest_details'   => $alterationGuests,
            'total'           => $total,
            'tot_taxes'       => $totalTaxes,
            'expected_payout' => $expectedPayout,
        ])->applyAlterationRequestData();

        // save/update reservation alteration request
        $alterationRecordId = $alterationModel->save(array_filter([
            'id'                 => $alterationRecord->id ?? null,
            'idorder'            => $registry->getID(),
            'ota_alteration_id'  => $otaAlterationId,
            'ota_reservation_id' => $otaReservationId,
            'channel'            => 'Airbnb',
            'initiated_by'       => $initiatedBy === 'host' ? 'host' : 'guest',
            'status'             => $status,
            'updated_on'         => $alterationRecord ? $createdAt : null,
            'data'               => $registry,
        ]));

        if (!$alterationRecordId) {
            throw new Exception('Could not save reservation alteration request record.', 500);
        }

        // save booking history event
        VikBooking::getBookingHistoryInstance($registry->getID())
            ->setBookingData(($beforeBookingData ?: $registry->getData()), ($beforeBookingRooms ?: $registry->getRooms()))
            ->setExtraData([
                'status' => $status,
                'by'     => 'Airbnb',
            ])
            ->store(($existed ? 'AU' : 'AL'), ($existed ? sprintf('%s (Airbnb)', strtoupper($status)) : strtoupper($status)));

        // process completed successfully
        return;
    }

    /**
     * Given a list of OTA listing IDs, returns the mapping information found.
     * 
     * @param   array   $otaListingIds  Linear list of OTA listing IDs.
     * 
     * @return  array   List of mapping assoc records, or empty list.
     */
    protected function getOtaListingsMapping(array $otaListingIds)
    {
        if (!$otaListingIds) {
            return [];
        }

        $dbo = JFactory::getDbo();

        $dbo->setQuery(
            $dbo->getQuery(true)
                ->select([
                    $dbo->qn('idroomvb'),
                    $dbo->qn('idroomota'),
                ])
                ->from($dbo->qn('#__vikchannelmanager_roomsxref'))
                ->where($dbo->qn('idchannel') . ' = ' . (int) VikChannelManagerConfig::AIRBNBAPI)
                ->where($dbo->qn('idroomota') . ' IN (' . implode(', ', array_map([$dbo, 'q'], $otaListingIds)) . ')')
        );

        return $dbo->loadAssocList();
    }
}
