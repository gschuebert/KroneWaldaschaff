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
 * Push Notification Dispatcher interface.
 * 
 * @since 1.9.27
 */
interface Dispatcher
{
    /**
     * Sends a notification to the specified devices.
     * 
     * @param   Notification  $notification
     * 
     * @return  void
     */
    public function sendNotification(Notification $notification);
}
