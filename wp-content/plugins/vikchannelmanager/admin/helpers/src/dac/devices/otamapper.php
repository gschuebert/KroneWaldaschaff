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
 * DAC devices OTA mapper.
 * 
 * @since 1.9.30
 */
final class VCMDacDevicesOtamapper
{
    /** @var array */
    private array $eligibleOtas = [];

    /**
     * Defines the eligible OTAs upon construction.
     */
    public function __construct()
    {
        // set eligible OTAs
        $this->eligibleOtas = [
            VikChannelManagerConfig::AIRBNBAPI,
        ];
    }

    /**
     * For each given listing, adds one device seamless entry on each eligible OTA.
     * 
     * @param   VBODooraccessIntegrationDevice  $device      The device to add.
     * @param   int[]                           $listingIds  Involved PMS listing IDs.
     * 
     * @return  bool    True if OTA communication succeeded, false if nothing was done.
     * 
     * @throws  Exception
     */
    public function setDeviceSeamlessEntry(VBODooraccessIntegrationDevice $device, array $listingIds)
    {
        // intersect the listings mapped on eligible OTAs
        $otaListings = $this->intersectOtaListings($listingIds);

        if (!$otaListings) {
            // nothing to do
            return false;
        }

        // build default text for backup entry instructions
        $defaultBackupEntryInstructions = VBOFactory::getConfig()->get('dac_default_backup_entry_instructions') ?: 'Please reach out in case of issues.';

        $completedCount = 0;

        foreach ($otaListings as $otaListing) {
            // build endpoint URL
            $endpointUrl = '';
            if ($otaListing['idchannel'] == VikChannelManagerConfig::AIRBNBAPI) {
                // Airbnb Seamless Entry API
                $hostId = (string) ($otaListing['prop_params']['user_id'] ?? '');
                $endpointUrl = 'https://e4jconnect.com/channelmanager/v2/airbnb/listings/' . $hostId . '/listing/' . $otaListing['idroomota'] . '/seamless-entry';
            }

            if (!$endpointUrl) {
                continue;
            }

            // start transporter
            $transporter = new E4jConnectRequest($endpointUrl, true);
            $transporter->setBearerAuth(VikChannelManager::getApiKey(true), 'application/json');

            // set the device data to add
            $transporter->setPostFields([
                'instructions' => $defaultBackupEntryInstructions,
                'device' => [
                    'brand'        => $device->getBrand(),
                    'model'        => $device->getModel(),
                    'name'         => $device->getName() ?: $device->getDescription() ?: $device->getID(),
                    'instructions' => $device->getUnlockInstructions(),
                ],
            ]);

            // add the device
            $transporter->fetch('POST', '');

            // register the OTA on which the device configuration was added
            $device->setConnectedOta((int) $otaListing['idchannel']);

            // increase counter
            $completedCount++;
        }

        return (bool) $completedCount;
    }

    /**
     * For each given listing, deletes one device seamless entry from each eligible OTA.
     * 
     * @param   VBODooraccessIntegrationDevice  $device      The device to add.
     * @param   int[]                           $listingIds  Involved PMS listing IDs.
     * 
     * @return  bool    True if OTA communication succeeded, false if nothing was done.
     * 
     * @throws  Exception
     */
    public function deleteDeviceSeamlessEntry(VBODooraccessIntegrationDevice $device, array $listingIds)
    {
        // intersect the listings mapped on eligible OTAs
        $otaListings = $this->intersectOtaListings($listingIds);

        if (!$otaListings) {
            // nothing to do
            return false;
        }

        $completedCount = 0;

        foreach ($otaListings as $otaListing) {
            // build endpoint URL
            $endpointUrl = '';
            if ($otaListing['idchannel'] == VikChannelManagerConfig::AIRBNBAPI) {
                // Airbnb Seamless Entry API
                $hostId = (string) ($otaListing['prop_params']['user_id'] ?? '');
                $endpointUrl = 'https://e4jconnect.com/channelmanager/v2/airbnb/listings/' . $hostId . '/listing/' . $otaListing['idroomota'] . '/seamless-entry';
            }

            if (!$endpointUrl) {
                continue;
            }

            $transporter = new E4jConnectRequest($endpointUrl, true);
            $transporter->setBearerAuth(VikChannelManager::getApiKey(true), 'application/json');

            // set the device ID to delete for completion of data
            $transporter->setPostFields([
                'device_id' => $device->getId(),
                'brand'     => $device->getBrand(),
                'model'     => $device->getModel(),
                'name'      => $device->getName() ?: $device->getDescription() ?: $device->getID(),
            ]);

            // delete the device from the current listing
            $transporter->fetch('DELETE', '');

            if (!$device->getConnectedListings()) {
                // un-register the OTA for the current device for the configuration just deleted
                $device->deleteConnectedOta((int) $otaListing['idchannel']);
            }

            // increase counter
            $completedCount++;
        }

        return (bool) $completedCount;
    }

    /**
     * Sets a seamless entry for an eligible OTA booking and listing.
     * 
     * @param   VBODooraccessDeviceOtaResult  $otaResult  The device OTA result registry.
     * 
     * @return  void
     * 
     * @throws  Exception
     */
    public function createBookingSeamlessEntry(VBODooraccessDeviceOtaResult $otaResult)
    {
        // intersect the listings mapped on eligible OTAs
        $otaListings = $this->intersectOtaListings([$otaResult->getListingId()]);

        if (!$otaListings) {
            // nothing to do
            return;
        }

        // get booking channel name
        $channelName = (string) $otaResult->getBooking()->getProperty('channel');
        $channelName = explode('_', $channelName)[0];

        foreach ($otaListings as $otaListing) {
            if (strcasecmp($channelName, $otaListing['channel'])) {
                // not the OTA from which the booking was originated
                continue;
            }

            // build endpoint URL, meta-data and OTA name
            $endpointUrl = '';
            $metaData = [];
            $otaName = $otaListing['channel'];
            if ($otaListing['idchannel'] == VikChannelManagerConfig::AIRBNBAPI) {
                // Airbnb Seamless Entry API
                if ($otaResult->getBooking()->getProperty('_dac_ota_action') === 'assign_backup_code') {
                    // do nothing with Airbnb when a backup code was requested via Webhook
                    // the passcode must have been re-generated already for the integration provider
                    continue;
                }
                // set environment data for the request
                $otaName = 'Airbnb';
                $hostId = (string) ($otaListing['prop_params']['user_id'] ?? '');
                $metaData = [
                    'host_id' => $hostId,
                ];
                $endpointUrl = 'https://e4jconnect.com/channelmanager/v2/airbnb/reservations/' . $hostId . '/reservation/' . $otaResult->getBooking()->getProperty('idorderota', '') . '/seamless-entry';
            }

            if (!$endpointUrl) {
                // unknown OTA for Seamless Entry/DAC
                continue;
            }

            $transporter = new E4jConnectRequest($endpointUrl, true);
            $transporter->setBearerAuth(VikChannelManager::getApiKey(true), 'application/json');

            // build request payload
            $transporter->setPostFields([
                'passcode' => $otaResult->getResult()->getPasscode(),
                // convert date-times into UTC
                'start'    => JFactory::getDate(date('Y-m-d H:i:s', $otaResult->getBooking()->getProperty('checkin', 0)), date_default_timezone_get())->format('Y-m-d H:i:s'),
                'end'      => JFactory::getDate(date('Y-m-d H:i:s', $otaResult->getBooking()->getProperty('checkout', 0)), date_default_timezone_get())->format('Y-m-d H:i:s'),
            ]);

            // create booking seamless entry
            $transporter->fetch('PUT', '');

            // register synced OTA and meta-data
            $otaResult->setSyncedOta((int) $otaListing['idchannel'], $otaName);
            $otaResult->setMetadata($metaData);
        }
    }

    /**
     * Deletes a seamless entry for an eligible OTA booking and listing.
     * 
     * @param   VBODooraccessDeviceOtaResult  $otaResult  The device OTA result registry.
     * 
     * @return  void
     * 
     * @throws  Exception
     */
    public function cancelBookingSeamlessEntry(VBODooraccessDeviceOtaResult $otaResult)
    {
        // intersect the listings mapped on eligible OTAs
        $otaListings = $this->intersectOtaListings([$otaResult->getListingId()]);

        if (!$otaListings) {
            // nothing to do
            return;
        }

        // get booking channel name
        $channelName = (string) $otaResult->getBooking()->getProperty('channel');
        $channelName = explode('_', $channelName)[0];

        foreach ($otaListings as $otaListing) {
            if (strcasecmp($channelName, $otaListing['channel'])) {
                // not the OTA from which the booking was originated
                continue;
            }

            // build endpoint URL, meta-data and OTA name
            $endpointUrl = '';
            $metaData = [];
            $otaName = $otaListing['channel'];
            if ($otaListing['idchannel'] == VikChannelManagerConfig::AIRBNBAPI) {
                // Airbnb Seamless Entry API
                $otaName = 'Airbnb';
                $hostId = (string) ($otaListing['prop_params']['user_id'] ?? '');
                $metaData = [
                    'host_id' => $hostId,
                ];
                $endpointUrl = 'https://e4jconnect.com/channelmanager/v2/airbnb/reservations/' . $hostId . '/reservation/' . $otaResult->getBooking()->getProperty('idorderota', '') . '/seamless-entry';
            }

            if (!$endpointUrl) {
                // unknown OTA for Seamless Entry/DAC
                continue;
            }

            $transporter = new E4jConnectRequest($endpointUrl, true);
            $transporter->setBearerAuth(VikChannelManager::getApiKey(true), 'application/json');

            // delete booking seamless entry
            $transporter->fetch('DELETE', '');

            // register synced OTA and meta-data
            $otaResult->setSyncedOta((int) $otaListing['idchannel'], $otaName);
            $otaResult->setMetadata($metaData);
        }
    }

    /**
     * Modifies a seamless entry for an eligible OTA booking and listing.
     * Modification consists in cancelling and re-creating the seamless entry.
     * 
     * @param   VBODooraccessDeviceOtaResult  $otaResult  The device OTA result registry.
     * 
     * @return  void
     * 
     * @throws  Exception
     */
    public function modifyBookingSeamlessEntry(VBODooraccessDeviceOtaResult $otaResult)
    {
        try {
            // attempt to cancel any previously created seamless entry
            $this->cancelBookingSeamlessEntry($otaResult);

            // reset synced OTAs list
            $otaResult->resetSyncedOta();
        } catch (Exception $e) {
            // do nothing and proceed, but reset errors
            $otaResult->resetErrors();
        }

        // create seamless entry for the booking
        return $this->createBookingSeamlessEntry($otaResult);
    }

    /**
     * Tells whether a booking channel name is eligible for Seamless Entry/DAC.
     * 
     * @param   string  $channelName    The booking channel (raw) name.
     * 
     * @return  bool    True if eligible, false otherwise.
     */
    public function isChannelEligible(string $channelName)
    {
        if (empty($channelName)) {
            return false;
        }

        $channelparts = explode('_', $channelName);
        $channelName = $channelparts[0];

        foreach ($this->eligibleOtas as $otaId) {
            $channelData = VikChannelManager::getChannel($otaId);
            if (!strcasecmp(($channelData['name'] ?? ''), $channelName)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Intersects the mapping information for the listings on the eligible OTAs.
     * 
     * @param   int[]   $listingIds     Involved PMS listing IDs.
     * 
     * @return  array   List of matching records in room relations table.
     */
    private function intersectOtaListings(array $listingIds)
    {
        $listingIds = array_filter(array_map('intval', $listingIds));

        if (!$listingIds || !$this->eligibleOtas) {
            return [];
        }

        $dbo = JFactory::getDbo();

        $dbo->setQuery(
            $dbo->getQuery(true)
                ->select('*')
                ->from($dbo->qn('#__vikchannelmanager_roomsxref'))
                ->where($dbo->qn('idroomvb') . ' IN (' . implode(', ', $listingIds) . ')')
                ->where($dbo->qn('idchannel') . ' IN (' . implode(', ', array_map('intval', $this->eligibleOtas)) . ')')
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
