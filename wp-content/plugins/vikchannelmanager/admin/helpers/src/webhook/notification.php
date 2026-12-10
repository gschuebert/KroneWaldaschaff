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
interface VCMWebhookNotification
{
    /**
     * Processes the notification.
     * 
     * @param   VCMLogInterface  $logger
     * 
     * @return  void
     * 
     * @throws  Exception
     */
    public function process(VCMLogInterface $logger);
}
