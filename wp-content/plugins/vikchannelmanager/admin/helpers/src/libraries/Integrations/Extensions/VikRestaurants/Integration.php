<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Integrations\Extensions\VikRestaurants;

defined('ABSPATH') or die('No script kiddies please!');

use E4J\VCM\Integrations\ComponentIntegration;

/**
 * VikRestaurants integration. 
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
        if (!method_exists('\\VREFactory', 'getPlatform')) {
            // VRE version prior 1.9 (J) or 1.3 (WP)
            return false;
        }

        /** @var E4J\VikRestaurants\Platform\Dispatcher\DispatcherInterface */
        $vreDispatcher = \VREFactory::getPlatform()->getDispatcher();

        if (!method_exists($vreDispatcher, 'subscribe')) {
            // VRE version prior 1.11.2 (J) or 1.5.5 (WP)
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
        $this->registerAddon(new Addons\BookingRestrictionsAddon($vreDispatcher, $vboDispatcher));
        $this->registerAddon(new Addons\ConditionalRulesAddon($vreDispatcher, $vboDispatcher));
        $this->registerAddon(new Addons\CustomFieldsAddon($vreDispatcher, $vboDispatcher));
        $this->registerAddon(new Addons\RoomBillAssignmentAddon($vreDispatcher, $vboDispatcher));
        $this->registerAddon(new Addons\RoomBillPaymentAddon($vreDispatcher, $vboDispatcher));
        $this->registerAddon(new Addons\TaskManagerAddon($vreDispatcher, $vboDispatcher));
    }
}
