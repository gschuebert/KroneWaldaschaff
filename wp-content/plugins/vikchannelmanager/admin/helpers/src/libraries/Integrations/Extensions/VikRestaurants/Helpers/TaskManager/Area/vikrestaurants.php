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
 * Task driver implementation for VikRestaurants.
 * 
 * @since 1.9.27
 */
class VBOTaskDriverVikRestaurants extends VBOTaskDriveraware
{
    /**
     * @inheritDoc
     */
    public function getID()
    {
        return 'vikrestaurants';
    }

    /**
     * @inheritDoc
     */
    public function getName()
    {
        return JText::_('VCM_TASKMANAGER_DRIVER_RESTAURANT_TITLE');
    }

    /**
     * @inheritDoc
     */
    public function getIcon()
    {
        return VikBookingIcons::i('cutlery');
    }

    /**
     * @inheritDoc
     */
    public function getParams()
    {
        return [
            'reservations' => [
                'type'    => 'checkbox',
                'label'   => JText::_('VCM_TASKMANAGER_DRIVER_RESTAURANT_PARAM_RESERVATIONS'),
                'help'    => JText::_('VCM_TASKMANAGER_DRIVER_RESTAURANT_PARAM_RESERVATIONS_DESC'),
                'default' => 1,
            ],
            'orders' => [
                'type'    => 'checkbox',
                'label'   => JText::_('VCM_TASKMANAGER_DRIVER_RESTAURANT_PARAM_ORDERS'),
                'help'    => JText::_('VCM_TASKMANAGER_DRIVER_RESTAURANT_PARAM_ORDERS_DESC'),
                'default' => 0,
            ],
        ];
    }

    /**
     * @inheritDoc
     */
    public function onManageTask(string $position, VBOTaskTaskregistry $task, VBOTaskArea $area)
    {
        $html = '';

        if ($position === 'sidebar.details') {
            $html = $this->displayOrderDetails($task);
        }

        return $html . parent::onManageTask($position, $task, $area);
    }

    /**
     * Shows a link to display within a model the details of the reservation/order assigned
     * to the task we are managing.
     * 
     * @param   VBOTaskTaskregistry  $task
     * 
     * @return  string
     */
    protected function displayOrderDetails(VBOTaskTaskregistry $task)
    {
        $reference = $task->getRecord()['reference'] ?? null;

        if (!preg_match("/^vre:([a-z]{3,3}):([0-9]+)$/", (string) $reference, $matches)) {
            // the task is not assigned to VRE reservations/orders
            return '';
        }

        $type = $matches[1];
        $id = (int) $matches[2];

        $badgeLabel = JText::_($type === 'res' ? 'VCM_RESERVATION' : 'VCM_ORDER') . ' #' . $id;

        // build landing page URL
        $href = \VREFactory::getPlatform()->getUri()->admin('index.php?option=com_vikrestaurants&view=' . ($type === 'res' ? 'reservations' : 'tkreservations') . '&ids[]=' . $id);

        return <<<HTML
<div class="vbo-param-setting" style="margin-top: 10px;">
    <a href="{$href}" target="_blank">
        <span class="badge badge-info">{$badgeLabel}</span>
    </a>
</div>
HTML;
    }
}
