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
 * Reservation alteration requestor for OTAs.
 * 
 * @since   1.9.30
 */
final class VCMAlterationRequestor
{
    /** Holds the reservation alteration request record from PMS. */
    private object $alterationRequest;

    /**
     * Binds the alteration request record to process.
     * 
     * @param   object  $alterationRequest  Reservation alteration request record from PMS.
     */
    public function __construct(object $alterationRequest)
    {
        $this->alterationRequest = $alterationRequest;
    }

    /**
     * Updates the status for an OTA reservation alteration request.
     * 
     * @param   string  $status     The status enumeration to set on the OTA.
     * 
     * @return  true
     * 
     * @throws  Exception
     */
    public function updateStatus(string $status)
    {
        if (empty($status)) {
            throw new Exception('Missing required status to set for the reservation alteration request.', 400);
        }

        if (empty($this->alterationRequest->ota_alteration_id)) {
            throw new Exception('Missing OTA reservation alteration request ID.', 400);
        }

        if (!strcasecmp((string) ($this->alterationRequest->channel ?? ''), 'Airbnb')) {
            // intersect involved listings with OTA
            $otaListings = $this->intersectOtaListings($this->alterationRequest->data->getBookedListingIds(), VikChannelManagerConfig::AIRBNBAPI);
            if (!$otaListings) {
                throw new Exception('None of the booked listings belongs to Airbnb.', 500);
            }

            // access host ID from first listing booked
            $hostId = (string) ($otaListings[0]['prop_params']['user_id'] ?? '');
            if (!$hostId) {
                throw new Exception('Could not find the matching Airbnb host ID.', 500);
            }

            // normalize status value to set
            $status = strtoupper($status);
            if (!in_array($status, ['ACCEPTED', 'DECLINED', 'CANCELED'])) {
                throw new Exception('Unsupported status to set for the alteration request.', 400);
            }

            // build endpoint URL
            $endpointUrl = sprintf('https://e4jconnect.com/channelmanager/v2/airbnb/reservations/%s/alteration/%s', $hostId, (string) $this->alterationRequest->ota_alteration_id);

            // start transporter
            $transporter = new E4jConnectRequest($endpointUrl, true);
            $transporter->setBearerAuth(VikChannelManager::getApiKey(true), 'application/json');

            // set the status for update
            $transporter->setPostFields([
                'status' => $status,
            ]);

            // update the reservation alteration request status
            $transporter->fetch('PUT', '');

            // do not proceed if the request was successful
            return true;
        }

        throw new Exception('Unknown OTA for updating the reservation alteration request.', 501);
    }

    /**
     * Intersects the OTA mapping information with the booked listings.
     * 
     * @param   int[]   $listingIds     Involved PMS listing IDs.
     * @param   int     $otaId          The OTA channel identifier.
     * 
     * @return  array   List of matching records in room relations table.
     */
    private function intersectOtaListings(array $listingIds, int $otaId)
    {
        $listingIds = array_filter(array_map('intval', $listingIds));

        if (!$listingIds || !$otaId) {
            return [];
        }

        $dbo = JFactory::getDbo();

        $dbo->setQuery(
            $dbo->getQuery(true)
                ->select('*')
                ->from($dbo->qn('#__vikchannelmanager_roomsxref'))
                ->where($dbo->qn('idroomvb') . ' IN (' . implode(', ', $listingIds) . ')')
                ->where($dbo->qn('idchannel') . ' = ' . $otaId)
                ->order($dbo->qn('id') . ' DESC')
        );

        return array_map(function($record) {
            // decode relation properties
            $record['otapricing'] = (array) json_decode($record['otapricing'], true);
            $record['prop_params'] = (array) json_decode($record['prop_params'], true);

            // return the associative record
            return $record;
        }, $dbo->loadAssocList());
    }
}
