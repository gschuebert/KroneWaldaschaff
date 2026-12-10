<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\PND;

defined('ABSPATH') or die('No script kiddies please!');

/**
 * Push Notification Dispatcher class, towards E4jConnect servers.
 * 
 * @since 1.9.27
 */
class E4jConnectDispatcher implements Dispatcher
{
    /**
     * The logger interface.
     * 
     * @var \VCMLogInterface
     */
    protected \VCMLogInterface $logger;

    /**
     * Class constructor.
     * 
     * @param  \VCMLogInterface|null $logger
     */
    public function __construct(?\VCMLogInterface $logger = null)
    {
        if (!$logger) {
            // disable logging if not provided
            $logger = new \VCMLogDriverNull;
        }

        $this->logger = $logger;
    }

    /**
     * @inheritDoc
     */
    public function sendNotification(Notification $notification)
    {
        // log push notification payload for PND end-point
        $this->logger->debug("Payload for push notification.\n\n```\n{json}\n```", [
            'json' => json_encode($notification->getData(), JSON_PRETTY_PRINT),
        ]);

        // fetch device identifiers from list
        $devices = $notification->getRecipients();

        if ($devices) {
            // log involved devices
            $this->logger->debug("Push notification should be sent to the following devices:\n\n- " . implode("\n- ", $devices));
        }

        try {
            // start transporter on PND end-point
            $transporter = new \E4jConnectRequest('https://hotels.e4jconnect.com/channelmanager/v2/pnd', true);
            $transporter->setBearerAuth(\VikChannelManager::getApiKey(true), 'application/json');
            $transporter->setPostFields([
                'data' => [$notification->getData()],
                'filters' => [
                    'email' => $devices,
                ],
            ]);

            // make request to dispatch push notifications
            $transporter->fetch('POST', 'json');
        } catch (\Exception $error) {
            // catch error silently and go ahead
            $this->logger->warning("Push notification failed.\n> {error}", [
                'error' => $error->getMessage(),
            ]);
        }
    }
}
