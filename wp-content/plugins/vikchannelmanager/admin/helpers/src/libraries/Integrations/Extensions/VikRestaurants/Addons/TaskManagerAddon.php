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
use E4J\VCM\Integrations\Extensions\VikRestaurants\Helpers\TaskManager\TaskFactory;

/**
 * This integration extends the default functionalities of the VikBooking task manager.
 * Every time a restaurant reservation or take-away order gets confirmed, a new task with the
 * details of the latter is created on all the eligible boards with type "vikrestaurants".
 * 
 * @since 1.9.27
 */
class TaskManagerAddon extends VikRestaurantsAddon
{
    /**
     * @inheritDoc
     */
    public function implement()
    {
        ///////////////////////////
        ///// VIK RESTAURANTS /////
        ///////////////////////////

        $this->vreDispatcher->subscribe('onStatusChangeRestaurantReservation', [$this, 'observeReservationStatusChange']);
        $this->vreDispatcher->subscribe('onStatusChangeTakeawayOrder', [$this, 'observeOrderStatusChange']);

        ///////////////////////////
        /////// VIK BOOKING ///////
        ///////////////////////////

        $this->vboDispatcher->subscribe('onLoadTaskManagerDrivers', [$this, 'extendTaskAreaDrivers']);

    }

    /**
     * Trigger event to let the plugins be notified every time the status of the reservations change.
     * When the reservation status changes to "approved", a new task is created.
     * When the reservation status is no longer "approved", the previously created task is removed.
     *
     * @param   array  $data  The details of the saved reservation.
     *
     * @return  void
     */
    public function observeReservationStatusChange(array $data)
    {
        // check whether the reservation were previously approved
        $wasApproved = \JHtml::_('vrehtml.status.isapproved', 'restaurant', (string) $data['prev']);
        // check whether the reservation is now approved
        $isApproved = \JHtml::_('vrehtml.status.isapproved', 'restaurant', $data['status']);

        if ($wasApproved == $isApproved) {
            // nothing relevant has changed
            return;
        }

        $this->logger->info("Status changed from `{prev}` to `{status}` for reservation **#{id}**.", [
            'id' => $data['id'],
            'status' => $data['status'],
            'prev' => $data['prev'] ?: '/',
        ]);

        // get all configured task manager areas
        $areas = array_map(fn($area) => \VBOTaskArea::getInstance((array) $area), \VBOFactory::getTaskManager()->getAreas());

        // preserve only the eligible areas
        $areas = array_values(array_filter($areas, function($area) {
            // the area type must be VikRestaurants
            if ($area->getType() !== 'vikrestaurants') {
                return false;
            }

            $settings = $area->loadSettings();

            // the board must be configured to accept restaurant reservations
            if (empty($settings['reservations'])) {
                return false;
            }

            return true;
        }));

        if (!$areas) {
            // missing eligible VikRestaurants boards
            return;
        }

        $this->logger->debug("Eligible areas found: **{areas}**.", [
            'areas' => ($count = count($areas)) > 1 ? $count : $areas[0]->getName(),
        ]);

        try {
            if ($isApproved) {
                // prepare task details
                $task = TaskFactory::createFromReservation($data['id']);
                // insert task on all the eligible areas
                TaskFactory::attachTaskTo($task, $areas);

                $this->logger->notice("Task created.\n```json\n{task}\n```", [
                    'task' => json_encode($task, JSON_PRETTY_PRINT),
                ]);
            } else {
                // insert task on all the eligible areas
                TaskFactory::detachTaskFrom('res:' . $data['id'], $areas);

                $this->logger->notice("Task deleted on all areas.");
            }
        } catch (\Exception $error) {
            $this->logger->error("An error has occurred while managing the task.\n> {error}", [
                'error' => $error->getMessage(),
            ]);
        }
    }

    /**
     * Trigger event to let the plugins be notified every time the status of the orders change.
     * When the order status changes to "approved", a new task is created.
     * When the order status is no longer "approved", the previously created task is removed.
     *
     * @param   array  $data  The details of the saved order.
     *
     * @return  void
     */
    public function observeOrderStatusChange(array $data)
    {
        // check whether the order were previously approved
        $wasApproved = \JHtml::_('vrehtml.status.isapproved', 'takeaway', (string) $data['prev']);
        // check whether the order is now approved
        $isApproved = \JHtml::_('vrehtml.status.isapproved', 'takeaway', $data['status']);

        if ($wasApproved == $isApproved) {
            // nothing relevant has changed
            return;
        }

        $this->logger->info("Status changed from `{prev}` to `{status}` for order **#{id}**.", [
            'id' => $data['id'],
            'status' => $data['status'],
            'prev' => $data['prev'] ?: '/',
        ]);

        // get all configured task manager areas
        $areas = array_map(fn($area) => \VBOTaskArea::getInstance((array) $area), \VBOFactory::getTaskManager()->getAreas());

        // preserve only the eligible areas
        $areas = array_values(array_filter($areas, function($area) {
            // the area type must be VikRestaurants
            if ($area->getType() !== 'vikrestaurants') {
                return false;
            }

            $settings = $area->loadSettings();

            // the board must be configured to accept take-away orders
            if (empty($settings['orders'])) {
                return false;
            }

            return true;
        }));

        if (!$areas) {
            // missing eligible VikRestaurants boards
            return;
        }

        $this->logger->debug("Eligible areas found: **{areas}**.", [
            'areas' => ($count = count($areas)) > 1 ? $count : $areas[0]->getName(),
        ]);

        try {
            if ($isApproved) {
                // prepare task details
                $task = TaskFactory::createFromOrder($data['id']);
                // insert task on all the eligible areas
                TaskFactory::attachTaskTo($task, $areas);

                $this->logger->notice("Task created.\n```json\n{task}\n```", [
                    'task' => json_encode($task, JSON_PRETTY_PRINT),
                ]);
            } else {
                // insert task on all the eligible areas
                TaskFactory::detachTaskFrom('ord:' . $data['id'], $areas);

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
     * Implements a new "vikrestaurants" area driver.
     *
     * @return  string[]  A list of supported drivers (file paths).
     */
    public function extendTaskAreaDrivers()
    {
        $path = \JPath::clean(dirname(__FILE__) . '/../Helpers/TaskManager/Area/vikrestaurants.php');
        require_once $path;
        return [ $path ];
    }
}
