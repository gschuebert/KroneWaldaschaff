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
 * Webhook factory implementation.
 * 
 * @since 1.9.19
 */
class VCMWebhookFactory
{
    /**
     * Creates a new notification instance starting from the given payload.
     * 
     * @param   array|object  $notification  The payload received via webhook.
     * 
     * @return  VCMWebhookNotification
     * 
     * @throws  Exception
     */
    public function createNotification($notification)
    {
        $notification = new JRegistry($notification);

        // obtain channel identifier
        $channel = $notification->get('channel', '');

        // normalize channel name
        $channel = strtolower(preg_replace("/[^a-zA-Z0-9]+/", '', $channel));

        if (!$channel) {
            throw new UnexpectedValueException('Missing channel identifier', 400);
        }

        // obtain notification type
        $type = $notification->get('type', '');

        // normalize type identifier
        $type = strtolower(preg_replace("/[^a-zA-Z0-9]+/", '', $type));

        if (!$type) {
            throw new UnexpectedValueException('Missing notification type', 400);
        }

        // build notification class name
        $classname = 'VCMWebhookNotification' . ucfirst($channel) . ucfirst($type);

        if (!class_exists($classname)) {
            throw new DomainException("Notification [$classname] not supported", 404);
        }

        // create notification instance with the received payload
        $instance = new $classname($notification);

        if (!$instance instanceof VCMWebhookNotification) {
            // 424: failed dependency
            throw new UnexpectedValueException("Notification [$classname] is not a valid instance", 424);
        }

        return $instance;
    }
}
