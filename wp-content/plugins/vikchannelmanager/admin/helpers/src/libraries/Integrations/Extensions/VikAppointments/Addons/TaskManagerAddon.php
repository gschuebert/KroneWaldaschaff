<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Integrations\Extensions\VikAppointments\Addons;

defined('ABSPATH') or die('No script kiddies please!');

use E4J\VCM\Integrations\Extensions\VikAppointments\Addon as VikAppointmentsAddon;
use E4J\VCM\Integrations\Extensions\VikAppointments\Helpers\TaskManager\TaskFactory;

/**
 * This integration extends the default functionalities of the VikBooking task manager.
 * Every time an appointment gets confirmed, a new task with the details of the latter
 * is created on all the eligible boards with type "VikAppointments".
 * 
 * @since 1.9.27
 */
class TaskManagerAddon extends VikAppointmentsAddon
{
    /**
     * @inheritDoc
     */
    public function implement()
    {
        ////////////////////////////
        ///// VIK APPOINTMENTS /////
        ////////////////////////////

        $this->vapDispatcher->subscribe('onStatusChangeReservation', [$this, 'observeAppointmentStatusChange']);

        ////////////////////////////
        //////// VIK BOOKING ///////
        ////////////////////////////

        $this->vboDispatcher->subscribe('onLoadTaskManagerDrivers', [$this, 'extendTaskAreaDrivers']);

    }

    /**
     * Trigger event to let the plugins be notified every time the status of the appointments change.
     * When the reservation status changes to "approved", a new task is created.
     * When the reservation status is no longer "approved", the previously created task is removed.
     *
     * @param   object  $data  The details of the saved appointments.
     *
     * @return  void
     */
    public function observeAppointmentStatusChange(object $data)
    {
        // check whether the appointment were previously approved
        $wasApproved = \JHtml::_('vaphtml.status.isapproved', 'appointments', (string) $data->prev);
        // check whether the appointment is now approved
        $isApproved = \JHtml::_('vaphtml.status.isapproved', 'appointments', $data->status);

        if ($wasApproved == $isApproved) {
            // nothing relevant has changed
            return;
        }

        $this->logger->info("Status changed from `{prev}` to `{status}` for appointment **#{id}**.", [
            'id' => $data->id_order,
            'status' => $data->status,
            'prev' => $data->prev ?: '/',
        ]);

        // get all configured task manager areas
        $areas = array_map(fn($area) => \VBOTaskArea::getInstance((array) $area), \VBOFactory::getTaskManager()->getAreas());

        // preserve only the eligible areas
        $areas = array_values(array_filter($areas, function($area) {
            // the area type must be VikAppointments
            if ($area->getType() !== 'vikappointments') {
                return false;
            }

            return true;
        }));

        if (!$areas) {
            // missing eligible VikAppointments boards
            return;
        }

        $this->logger->debug("Eligible areas found: **{areas}**.", [
            'areas' => ($count = count($areas)) > 1 ? $count : $areas[0]->getName(),
        ]);

        try {
            if ($isApproved) {
                // prepare task details
                $tasks = TaskFactory::createFromAppointments($data->id_order);

                // iterate tasks one by one
                foreach ($tasks as $task) {
                    // insert task on all the eligible areas
                    $attached = TaskFactory::attachTaskTo($task, $areas);

                    if ($attached) {
                        $this->logger->notice("Task created.\n```json\n{task}\n```", [
                            'task' => json_encode($task, JSON_PRETTY_PRINT),
                        ]);
                    } else {
                        $this->logger->notice("Task ignored.\n```json\n{task}\n```", [
                            'task' => json_encode($task, JSON_PRETTY_PRINT),
                        ]);
                    }
                }
            } else {
                // insert task on all the eligible areas
                TaskFactory::detachTaskFrom('res:' . $data->id_order, $areas);

                $this->logger->notice("Task deleted on all areas.");
            }
        } catch (\Exception $error) {
            $this->logger->error("An error has occurred while managing the task.\n> {error}", [
                'error' => $error->getMessage(),
            ]);
        }
    }

    /**
     * Trigger event to let other plugins register additional task area drivers.
     * Implements a new "vikappointments" area driver.
     *
     * @return  string[]  A list of supported drivers (file paths).
     */
    public function extendTaskAreaDrivers()
    {
        $path = \JPath::clean(dirname(__FILE__) . '/../Helpers/TaskManager/Area/vikappointments.php');
        require_once $path;
        return [ $path ];
    }
}
