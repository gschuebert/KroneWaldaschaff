<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2025 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

defined('ABSPATH') or die('No script kiddies please!');

/**
 * DAC devices requestor.
 * 
 * @since 1.9.14
 */
final class VCMDacDevicesRequestor
{
    /** @var array */
    private array $options = [];

    /** @var array */
    private array $warnings = [];

    /**
     * Binds an associative list of options to construct the object.
     * 
     * @param   array   $options    Options to bind.
     */
    public function __construct(array $options = [])
    {
        $this->options = $options;
    }

    /**
     * Adds a device to the current API account.
     * 
     * @param   VBODooraccessIntegrationDevice  $device     The device object to add.
     * 
     * @return  void
     * 
     * @throws  Exception
     */
    public function add(VBODooraccessIntegrationDevice $device)
    {
        // assert capabilities
        $this->assertCapabilities();

        $transporter = new E4jConnectRequest('https://hotels.e4jconnect.com/channelmanager/v2/dac/devices', true);
        $transporter->setBearerAuth(VikChannelManager::getApiKey(true), 'application/json');

        // set the device ID to add
        $transporter->setPostFields([
            'device' => $device->getID(),
            'notifyurl' => JUri::root(),
            'cms' => VCMPlatformDetection::isWordPress() ? 'wp' : 'j',
        ]);

        // add the device
        $transporter->fetch('POST', '');
    }

    /**
     * Deletes one or more devices from the current API account.
     * 
     * @param   array|VBODooraccessIntegrationDevice  $device     The device object(s) to delete.
     * 
     * @return  void
     * 
     * @throws  Exception
     */
    public function delete($device)
    {
        // assert capabilities
        $this->assertCapabilities();

        if (!is_array($device)) {
            $device = [$device];
        }

        $deviceIds = [];
        foreach ($device as $d) {
            $deviceIds[] = $d->getID();
        }

        $transporter = new E4jConnectRequest('https://hotels.e4jconnect.com/channelmanager/v2/dac/devices', true);
        $transporter->setBearerAuth(VikChannelManager::getApiKey(true), 'application/json');

        // set the device ID(s) to delete
        $transporter->setPostFields(['device' => $deviceIds]);

        // delete the device(s)
        $transporter->fetch('DELETE', '');
    }

    /**
     * Adds the device to OTAs after a listing got added.
     * 
     * @param   VBODooraccessIntegrationDevice  $device     The device object to delete.
     * @param   ?int                            $listingId  Optional listing ID that was added.
     * 
     * @return  void
     * 
     * @throws  Exception
     * 
     * @since   1.9.30
     */
    public function addToOtas(VBODooraccessIntegrationDevice $device, ?int $listingId = null)
    {
        // assert capabilities
        $this->assertCapabilities();

        if (!$this->syncOtas()) {
            // do nothing
            return;
        }

        try {
            // collect involved listing IDs
            $listingIds = $listingId ? [$listingId] : $device->getConnectedListings();

            // set device seamless entry for each listing
            (new VCMDacDevicesOtamapper)->setDeviceSeamlessEntry($device, $listingIds);
        } catch (Exception $e) {
            // silently catch the error and register the warning message
            $this->setWarning($e->getMessage());
        }
    }

    /**
     * Deletes a list of devices from OTAs for a destroyed profile.
     * 
     * @param   VBODooraccessIntegrationDevice[]  $devices  List of device objects to delete.
     * 
     * @return  void
     * 
     * @throws  Exception
     * 
     * @since   1.9.30
     */
    public function deleteAllFromOtas(array $devices)
    {
        foreach ($devices as $device) {
            // delete device from all of its listings from OTAs
            $this->deleteFromOtas($device);
        }
    }

    /**
     * Deletes the device from OTAs after a listing got removed.
     * 
     * @param   VBODooraccessIntegrationDevice  $device     The device object to delete.
     * @param   ?int                            $listingId  Optional listing ID that was removed.
     * 
     * @return  void
     * 
     * @throws  Exception
     * 
     * @since   1.9.30
     */
    public function deleteFromOtas(VBODooraccessIntegrationDevice $device, ?int $listingId = null)
    {
        // assert capabilities
        $this->assertCapabilities();

        if (!$this->syncOtas()) {
            // do nothing
            return;
        }

        try {
            // collect involved listing IDs
            $listingIds = $listingId ? [$listingId] : $device->getConnectedListings();

            // delete device seamless entry for each listing
            (new VCMDacDevicesOtamapper)->deleteDeviceSeamlessEntry($device, $listingIds);
        } catch (Exception $e) {
            // silently catch the error and register the warning message
            $this->setWarning($e->getMessage());
            if (!$device->getConnectedListings()) {
                // un-register the OTA for the current device for the configuration just deleted
                $device->setConnectedOtas([], true);
            }
        }
    }

    /**
     * Returns a string with all warnings occurred.
     * 
     * @return  string
     * 
     * @since   1.9.30
     */
    public function getWarnings()
    {
        return implode("\n", $this->warnings);
    }

    /**
     * Appends a warning message to the list.
     * 
     * @param   string  $message    The warning message to append.
     * 
     * @return  self
     * 
     * @since   1.9.30
     */
    private function setWarning(string $message)
    {
        $this->warnings[] = $message;

        return $this;
    }

    /**
     * Tells whether OTAs should be synced with listing devices.
     * 
     * @return  bool
     * 
     * @since   1.9.30
     */
    private function syncOtas()
    {
        return (bool) ($this->options['ota_sync'] ?? 0);
    }

    /**
     * Runs as a preflight for all DAC device requests.
     * 
     * @return  void
     * 
     * @throws  Exception
     */
    private function assertCapabilities()
    {
        if (!VikChannelManager::getChannel(VikChannelManagerConfig::DAC)) {
            throw new Exception('This function requires the "Door Access Control" service integration!', 402);
        }
    }
}
