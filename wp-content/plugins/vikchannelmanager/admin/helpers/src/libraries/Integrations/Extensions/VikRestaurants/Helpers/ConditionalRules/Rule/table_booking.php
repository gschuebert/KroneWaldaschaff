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
 * Introduce a new conditional rule to include a link to book the tables
 * created through VikRestaurants.
 * 
 * @since 1.9.27
 */
class VikBookingConditionalRuleTableBooking extends VikBookingConditionalRule
{
    /**
     * Class constructor will define the rule name, description and identifier.
     */
    public function __construct()
    {
        // call parent constructor
        parent::__construct();

        $this->ruleName  = JText::_('VCM_VBO_CONDRULE_TABLE_BOOKING_TITLE');
        $this->ruleDescr = JText::_('VCM_VBO_CONDRULE_TABLE_BOOKING_DESC');
        $this->ruleId    = basename(__FILE__);
    }

    /**
     * @inheritDoc
     */
    public function renderParams()
    {
        /** @var object[] */
        $rooms = JHtml::_('vikrestaurants.rooms', $admin = true);

        echo JLayoutHelper::render(
            'integrations.vikbooking.rules.tablebooking',
            [
                'rule' => $this,
                'rooms' => $rooms,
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
        $roomId = $this->getParam('id_room', '');

        // default table booking page
        $url = 'index.php?option=com_vikrestaurants&view=restaurants';

        if ($roomId) {
            // book a table only under the specified room
            $url .= '&id_room=' . $roomId;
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

        // inject booking calendar within the e-mail template
        return str_ireplace('{table_booking}', $url, $message);
    }
}
