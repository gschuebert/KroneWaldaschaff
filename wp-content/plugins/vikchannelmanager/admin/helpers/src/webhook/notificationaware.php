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
 * Webhook notification interface.
 * 
 * @since 1.9.19
 */
abstract class VCMWebhookNotificationaware implements VCMWebhookNotification
{
    /** @var JRegistry */
    protected JRegistry $payload;

    /**
     * Class constructor.
     * 
     * @param  JRegistry  $payload  The received payload.
     */ 
    public function __construct(JRegistry $payload)
    {
        $this->payload = $payload;
    }
}
