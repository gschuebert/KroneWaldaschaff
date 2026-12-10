<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Integrations\Extensions\VikAppointments;

defined('ABSPATH') or die('No script kiddies please!');

use E4J\VCM\Integrations\ComponentIntegration;

/**
 * VikAppointments integration. 
 * 
 * @since 1.9.27
 */
class Integration extends ComponentIntegration
{
    /**
     * @inheritDoc 
     */
    protected function onBoot()
    {
        if (!method_exists('\\VAPFactory', 'getEventDispatcher')) {
            // VAP version prior 1.7 (J) or 1.2 (WP)
            return false;
        }

        /** @var VAPEventDispatcher */
        $vapDispatcher = \VAPFactory::getEventDispatcher();

        if (!method_exists($vapDispatcher, 'subscribe')) {
            // VAP version prior 1.7.11 (J) or 1.2.22 (WP)
            return false;
        }

        if (!method_exists('\\VBOFactory', 'getPlatform')) {
            // VBO version prior 1.15 (J) or 1.5 (WP)
            return false;
        }

        /** @var VBOPlatformDispatcherInterface */
        $vboDispatcher = \VBOFactory::getPlatform()->getDispatcher();

        if (!method_exists($vboDispatcher, 'subscribe')) {
            // VBO version prior 1.18.15 (J) or 1.8.15 (WP)
            return false;
        }

        // implement add-ons
        $this->registerAddon(new Addons\BookingRestrictionsAddon($vapDispatcher, $vboDispatcher));
        $this->registerAddon(new Addons\ConditionalRulesAddon($vapDispatcher, $vboDispatcher));
        $this->registerAddon(new Addons\CustomFieldsAddon($vapDispatcher, $vboDispatcher));
        $this->registerAddon(new Addons\RoomBillAssignmentAddon($vapDispatcher, $vboDispatcher));
        $this->registerAddon(new Addons\RoomBillPaymentAddon($vapDispatcher, $vboDispatcher));
        $this->registerAddon(new Addons\TaskManagerAddon($vapDispatcher, $vboDispatcher));
    }
}
