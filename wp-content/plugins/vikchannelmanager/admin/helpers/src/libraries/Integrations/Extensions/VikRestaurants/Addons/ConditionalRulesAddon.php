<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Integrations\Extensions\VikRestaurants\Addons;

defined('ABSPATH') or die('No script kiddies please!');

use E4J\VCM\Integrations\Extensions\VikRestaurants\Addon as VikRestaurantsAddon;
use E4J\VCM\Integrations\Order\OrderRegistryPersistor;
use E4J\VCM\Integrations\Order\Registry\DatabaseOrderLoader;

/**
 * This integration extends the default functionalities of the VikBooking conditional rules.
 * Implements a new conditional rule to inject a specific booking link within the notification
 * emails received by the users that booked a room.
 * 
 * @since 1.9.27
 */
class ConditionalRulesAddon extends VikRestaurantsAddon
{
    /**
     * @inheritDoc
     */
    public function implement()
    {
        ///////////////////////////
        ///// VIK RESTAURANTS /////
        ///////////////////////////

        $this->vreDispatcher->subscribe('onBeforeDispatchVikRestaurants', [$this, 'prepareOrderRegistry']);

        ///////////////////////////
        /////// VIK BOOKING ///////
        ///////////////////////////

        $this->vboDispatcher->subscribe('onLoadConditionalRules', [$this, 'extendConditionalRules']);
        $this->vboDispatcher->subscribe('onBeforeDispatchVikBooking', [$this, 'prepareOrderRegistry']);

    }

    /**
     * Checks whether the query string contains the attributes supported by the conditional rule URL.
     * In case both the `sid` and `ts` are set, the order details are pre-loaded and internally saved
     * for later use.
     * 
     * @return  void
     */
    public function prepareOrderRegistry()
    {
        $app = \JFactory::getApplication();

        // obtain secret key and timestamp from the request
        $secretKey = $app->input->get->get('sid', null, 'alnum');
        $timestamp = $app->input->get->get('ts', null, 'alnum');

        // make sure both the secret key and timestamp are set
        if ($secretKey && $timestamp) {
            // create new order registry
            $orderRegistry = new DatabaseOrderLoader(['sid' => $secretKey, 'ts' => $timestamp]);

            // refresh booking registry
            \VCMFactory::getContainer()->get(OrderRegistryPersistor::class)->setRegistry($orderRegistry);
        }
    }

    /**
     * Trigger event to let other plugins register additional rules.
     * Implements two new conditional rules: "table booking" and "food ordering".
     *
     * @return  string[]  A list of supported rules (file paths).
     */
    public function extendConditionalRules()
    {
        return [
            \JPath::clean(dirname(__FILE__) . '/../Helpers/ConditionalRules/Rule/table_booking.php'),
            \JPath::clean(dirname(__FILE__) . '/../Helpers/ConditionalRules/Rule/food_ordering.php'),
        ];
    }
}
