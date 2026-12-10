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
 * Task driver implementation for VikAppointments.
 * 
 * @since 1.9.27
 */
class VBOTaskDriverVikAppointments extends VBOTaskDriveraware
{
    /**
     * @inheritDoc
     */
    public function getID()
    {
        return 'vikappointments';
    }

    /**
     * @inheritDoc
     */
    public function getName()
    {
        return JText::_('VCM_TASKMANAGER_DRIVER_APPOINTMENTS_TITLE');
    }

    /**
     * @inheritDoc
     */
    public function getIcon()
    {
        return VikBookingIcons::i('calendar-alt');
    }

    /**
     * @inheritDoc
     */
    public function getParams()
    {
        $services = [];

        foreach (JHtml::_('vaphtml.admin.services', $strict = true) as $service) {
            $services[$service->value] = $service->text;
        }

        return [
            'services' => [
                'type'     => 'select',
                'label'    => JText::_('VCM_TASKMANAGER_DRIVER_APPOINTMENTS_PARAM_SERVICES'),
                'help'     => JText::_('VCM_TASKMANAGER_DRIVER_APPOINTMENTS_PARAM_SERVICES_DESC'),
                'assets'   => true,
                'multiple' => true,
                'default'  => [],
                'options'  => $services,
            ],
            // hidden field required to force the update in case the "services" dropdown is empty
            'submitted' => [
                'type'    => 'hidden',
                'default' => 1,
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

        if (!preg_match("/^vap:([a-z]{3,3}):([0-9]+)$/", (string) $reference, $matches)) {
            // the task is not assigned to VAP reservations
            return '';
        }

        $type = $matches[1];
        $id = (int) $matches[2];

        $badgeLabel = JText::_('VCM_APPOINTMENT') . ' #' . $id;

        // build landing page URL
        $href = \VAPApplication::getInstance()->adminUrl('index.php?option=com_vikappointments&view=reservations&res_id=' . $id);

        return <<<HTML
<div class="vbo-param-setting" style="margin-top: 10px;">
    <a href="{$href}" target="_blank">
        <span class="badge badge-info">{$badgeLabel}</span>
    </a>
</div>
HTML;
    }
}
