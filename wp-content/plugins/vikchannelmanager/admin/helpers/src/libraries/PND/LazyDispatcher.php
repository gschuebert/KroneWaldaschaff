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
 * Push Notification Dispatcher class for lazy deliveries.
 * Notifications will be enqueued and dispatched upon destruction.
 * Similar messages will be grouped together to be sent with a single request.
 * 
 * @since 1.9.27
 */
class LazyDispatcher implements Dispatcher
{
    /**
     * The aggregated dispatcher.
     * 
     * @var Dispatcher
     */
    protected Dispatcher $dispatcher;

    /**
     * A queue of notifications.
     * 
     * @var Notification[]
     */
    protected array $queue = [];

    /**
     * Class constructor.
     * 
     * @param  Dispatcher  $dispatcher
     */
    public function __construct(Dispatcher $dispatcher)
    {
        $this->dispatcher = $dispatcher;
    }

    /**
     * Class destructor.
     * Finalizes the notifications delivery.
     */
    public function __destruct()
    {
        // iterate the registered notifications
        while ($notification = array_shift($this->queue)) {
            // use the aggregated dispatcher to deliver the notification
            $this->dispatcher->sendNotification($notification);
        }
    }

    /**
     * @inheritDoc
     */
    public function sendNotification(Notification $notification)
    {
        // iterate queue in search of a duplicate notification
        foreach ($this->queue as $el) {
            if ($el->equalsTo($notification)) {
                // same notification found, extend the recipients
                $el->addRecipients($notification->getRecipients());
                return true;
            }
        }

        // notification not found, register a new element
        $this->queue[] = $notification;
        return true;
    }
}
