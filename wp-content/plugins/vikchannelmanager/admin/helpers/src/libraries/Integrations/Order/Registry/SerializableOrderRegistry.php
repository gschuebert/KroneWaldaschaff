<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Integrations\Order\Registry;

defined('ABSPATH') or die('No script kiddies please!');

use E4J\VCM\Integrations\Order\OrderRegistryInterface;

/**
 * Auto-loads the order registry through the aggregated loader, which is now
 * safe for serialization.
 * 
 * @since 1.9.27
 */
final class SerializableOrderRegistry implements OrderRegistryInterface
{
    /** @var object|null|false */
    protected $booking;

    /** @var object[] */
    protected $rooms;

    /**
     * Class constructor.
     * 
     * @param  OrderRegistryInterface  $orderRegistry
     */
    public function __construct(OrderRegistryInterface $orderRegistry)
    {
        // preload order and rooms
        $this->booking = $orderRegistry->getOrder();
        $this->rooms = $orderRegistry->getRooms();
    }

    /**
     * @inheritDoc
     */
    public function getOrder()
    {
        return $this->booking;
    }

    /**
     * @inheritDoc
     */
    public function getRooms()
    {
        return $this->rooms;
    }
}
