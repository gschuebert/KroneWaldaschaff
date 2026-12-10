<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Integrations\Order;

defined('ABSPATH') or die('No script kiddies please!');

/**
 * Holds the reservation details stored by VikBooking.
 * 
 * @since 1.9.27
 */
interface OrderRegistryInterface
{
    /**
     * Returns the order details.
     * 
     * @return  object|false
     */
    public function getOrder();

    /**
     * Loads the room details of the booked order.
     * 
     * @return  object[]
     */
    public function getRooms();
}
