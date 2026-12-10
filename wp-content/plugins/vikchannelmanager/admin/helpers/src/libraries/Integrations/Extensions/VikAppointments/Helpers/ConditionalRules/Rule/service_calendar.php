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
 * Introduce a new conditional rule to include a link to book the services
 * created through VikAppointments.
 * 
 * @since 1.9.27
 */
class VikBookingConditionalRuleServiceCalendar extends VikBookingConditionalRule
{
    /**
     * Class constructor will define the rule name, description and identifier.
     */
    public function __construct()
    {
        // call parent constructor
        parent::__construct();

        $this->ruleName  = JText::_('VCM_VBO_CONDRULE_SERVICE_CALENDAR_TITLE');
        $this->ruleDescr = JText::_('VCM_VBO_CONDRULE_SERVICE_CALENDAR_DESC');
        $this->ruleId    = basename(__FILE__);
    }

    /**
     * @inheritDoc
     */
    public function renderParams()
    {
        $db = JFactory::getDbo();

        $groups = [];

        $query = $db->getQuery(true)
            ->select($db->qn('g.name', 'group_name'))
            ->select($db->qn(['s.id', 's.name', 's.id_group']))
            ->from($db->qn('#__vikappointments_service', 's'))
            ->leftjoin($db->qn('#__vikappointments_group', 'g') . ' ON ' . $db->qn('g.id') . ' = ' . $db->qn('s.id_group'))
            ->order($db->qn('g.ordering') . ' ASC')
            ->order($db->qn('s.ordering') . ' ASC');

        $db->setQuery($query);

        foreach ($db->loadObjectList() as $r) {
            if ($r->id_group < 0) {
                $r->id_group = 0;
            }

            if (!isset($groups[$r->id_group])) {
                $group = new stdClass;
                $group->id       = $r->id_group;
                $group->name     = $r->group_name ?: JText::_('VCM_UNCATEGORIZED');
                $group->services = [];

                $groups[$r->id_group] = $group;
            }

            $service = new stdClass;
            $service->id   = $r->id;
            $service->name = $r->name;

            $groups[$r->id_group]->services[] = $service;
        }

        // check if we have any services without group
        if (isset($groups[0])) {
            // detach uncategorized groups from the list
            $tmp = $groups[0];
            unset($groups[0]);

            // re-append services without group at the end of the list
            $groups[0] = $tmp;
        }

        echo JLayoutHelper::render(
            'integrations.vikbooking.rules.servicecalendar',
            [
                'rule' => $this,
                'groups' => $groups,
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
        $filter = $this->getParam('id_service', '');

        // display all the services
        $url = 'index.php?option=com_vikappointments&view=serviceslist';

        if ($filter) {
            // extract type and ID from the selected value
            list($type, $id) = explode(':', $filter);

            if ($type === 'group') {
                // take only the services that belong to the specified group
                $url .= '&service_group=' . $id;
            } else {
                // point to the details page of the selected service
                $url = 'index.php?option=com_vikappointments&view=servicesearch&id_service=' . $id;
            }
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
        $url = VAPApplication::getInstance()->routeForExternalUse($url);

        // inject booking calendar within the e-mail template
        return str_ireplace('{service_calendar}', $url, $message);
    }
}
