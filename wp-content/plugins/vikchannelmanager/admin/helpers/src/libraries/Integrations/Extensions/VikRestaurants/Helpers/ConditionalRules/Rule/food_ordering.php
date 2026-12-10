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
 * Introduce a new conditional rule to include a link to order the food
 * created through VikRestaurants.
 * 
 * @since 1.9.27
 */
class VikBookingConditionalRuleFoodOrdering extends VikBookingConditionalRule
{
    /**
     * Class constructor will define the rule name, description and identifier.
     */
    public function __construct()
    {
        // call parent constructor
        parent::__construct();

        $this->ruleName  = JText::_('VCM_VBO_CONDRULE_FOOD_ORDERING_TITLE');
        $this->ruleDescr = JText::_('VCM_VBO_CONDRULE_FOOD_ORDERING_DESC');
        $this->ruleId    = basename(__FILE__);
    }

    /**
     * @inheritDoc
     */
    public function renderParams()
    {
        /** @var object[] */
        $menus = JHtml::_('vikrestaurants.takeawaymenus', $admin = true);

        echo JLayoutHelper::render(
            'integrations.vikbooking.rules.foodordering',
            [
                'rule' => $this,
                'menus' => $menus,
            ],
            null,
            [
                'component' => 'com_vikchannelmanager',
                'client' => 'admin',
            ]
        );
    }

    /**
     * @inheritDoc
     */
    public function isCompliant()
    {
        if (strcasecmp($this->getPropVal('booking', 'status'), 'confirmed')) {
            return false;
        }

        return true;
    }

    /**
     * @inheritDoc
     */
    public function manipulateMessage($message)
    {
        $menuId = $this->getParam('id_menu', '');

        // default take-away ordering page
        $url = 'index.php?option=com_vikrestaurants&view=takeaway';

        if ($menuId) {
            // order food under the specified menu
            $url .= '&takeaway_menu=' . $menuId;
        }

        if ($sid = $this->getPropVal('booking', 'sid')) {
            // attach secret key to the booking link
            $url .= '&sid=' . $this->getPropVal('booking', 'sid');
        } else {
            // sid missing, we probably received a booking from an OTA
            $url .= '&sid=' . $this->getPropVal('booking', 'idorderota');
        }

        // attach timestamp to the booking link
        $url .= '&ts=' . $this->getPropVal('booking', 'ts');

        // route URI for external usage
        $url = VREFactory::getPlatform()->getUri()->route($url);

        // inject ordering link within the e-mail template
        return str_ireplace('{food_ordering}', $url, $message);
    }
}
