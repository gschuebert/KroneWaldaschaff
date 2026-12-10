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
 * Webhook receiver implementation.
 * 
 * @since 1.9.19
 */
class VCMWebhookReceiver
{
    /** @var VCMWebhookFactory */
    protected VCMWebhookFactory $factory;

    /** @var VCMLogInterface */
    protected VCMLogInterface $logger;

    /**
     * Class constructor.
     * 
     * @param  VCMWebhookFactory  $factory  The webhook notification factory.
     * @param  array              $options  A configuration array.
     */
    public function __construct(VCMWebhookFactory $factory, array $options = [])
    {
        $this->factory = $factory;

        $logger = $options['logger'] ?? null;

        if (!$logger instanceof VCMLogInterface) {
            // normalize channel name
            $channel = strtolower(preg_replace("/[^a-zA-Z0-9\-]+/", '', $options['channel'] ?? '')) ?: 'generic';

            // create internal logger
            $logger = new VCMLogDriverJsonlines(
                // groups logs by day
                VBO_MEDIA_PATH . '/logs/webhook/' . $channel . '/' . JHtml::_('date', 'now', 'Y-m-d') . '.php',
                [
                    // auto-delete log files that were updated more than 4 weeks ago
                    'gc_threshold' => '-4 weeks',
                ]
            );
        }

        $this->logger = $logger;
    }

    /**
     * Creates a new notification instance starting from the given payload.
     * 
     * @param   array|object  $notification  The payload received via webhook.
     * 
     * @return  void
     * 
     * @throws  Throwable
     */
    public function collect($notification)
    {
        $this->logger->debug("Notification received.\n\n```\n{notification}\n```", [
            'notification' => json_encode($notification, JSON_PRETTY_PRINT),
        ]);

        try {
            // try to instantiate the notification according to the specified payload
            $notification = $this->factory->createNotification($notification);

            // process the notification
            $notification->process($this->logger);
        } catch (Throwable $error) {
            // something went wrong... safely log error
            $this->logger->error("The notification failed for the following reason.\n> {error}", [
                'error' => $error->getMessage(),
            ]);

            // check whether the failed webhook should be retried
            if (!$error instanceof VCMWebhookExceptionPreventRetry) {
                // propagate the exception to the parent
                throw $error;
            }
        }
    }
}
