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
 * Interface used to persist an order registry over different sessions.
 * 
 * @since 1.9.27
 */
interface OrderRegistryPersistor
{
    /**
     * Returns the order registry.
     * 
     * @return  OrderRegistryInterface|null
     */
    public function getRegistry();

    /**
     * Updates the order registry.
     * 
     * @param   OrderRegistryInterface|null  $orderRegistry
     * 
     * @return  void
     */
    public function setRegistry(?OrderRegistryInterface $orderRegistry);
}
