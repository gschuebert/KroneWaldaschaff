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
use E4J\VCM\Integrations\Order\ExtraServicesManager;
use E4J\VCM\Integrations\Order\Registry\DatabaseOrderLoader;

/**
 * Implements several tools to automatically assign an appointment to a room booking directly from the back-end.
 * 
 * @since 1.9.27
 */
class RoomBillAssignmentAddon extends VikAppointmentsAddon
{
    /**
     * @inheritDoc
     */
    public function implement()
    {
        ////////////////////////////
        ///// VIK APPOINTMENTS /////
        ////////////////////////////

        $this->vapDispatcher->subscribe('onDisplayViewOrderinfo', [$this, 'displayRelationOrderInfoModal']);
        $this->vapDispatcher->subscribe('onDisplayViewConfigGlobalColumns', [$this, 'extendListableColumnsConfiguration']);
        $this->vapDispatcher->subscribe('onBeforeSaveConfig', [$this, 'updateListableColumnsConfiguration']);
        $this->vapDispatcher->subscribe('onDisplayReservationsTableTH', [$this, 'extendAppointmentsTableHead']);
        $this->vapDispatcher->subscribe('onDisplayReservationsTableTD', [$this, 'extendAppointmentsTableBody']);
        $this->vapDispatcher->subscribe('onDisplayViewReservationDetails', [$this, 'extendAppointmentManagementPage']);
        $this->vapDispatcher->subscribe('onBeforeSaveReservation', [$this, 'unassignBookingFromReservation']);
        $this->vapDispatcher->subscribe('onAfterSaveReservation', [$this, 'assignBookingToReservation']);

    }

    /**
     * Trigger event to allow the plugins to include custom HTML within the view. 
     * It is possible to return an associative array to group the HTML strings
     * under different fieldsets. Plain/html string will be always pushed within
     * the "custom" fieldset instead.
     * 
     * Displays the assigned room booking, if any, within the "order info" modal.
     *
     * @param   mixed   $view   The current view instance.
     *
     * @return  array   The HTML to display.
     */
    public function displayRelationOrderInfoModal($view)
    {
        /** @var E4J\VCM\MVC\Model */
        $bookingRelationModel = \VCMFactory::getContainer()->get('vikchannelmanager.models.bookings.relations');

        /** @var object */
        $bookingRelation = $bookingRelationModel->getItem([
            'id_foreign' => (int) $view->order->id,
            'context' => 'vap.res',
        ]);

        if (!$bookingRelation) {
            // no relations found for this appointment
            return [];
        }

        // load order details
        $orderLoader = new DatabaseOrderLoader(['id' => $bookingRelation->id_order]);

        // preserve only the assigned room
        $rooms = array_filter($orderLoader->getRooms(), fn($r) => $r->id == $bookingRelation->id_order_room);

        if (!$rooms) {
            // unable to retrieve room booking information
            return [];
        }

        // render layout on the customer box
        return [
            'customer.custom' => \JLayoutHelper::render(
                'integrations.vikappointments.view.orderinfo.roombooking',
                [
                    'view' => $view,
                    'booking' => $orderLoader->getOrder(),
                    'room' => reset($rooms),
                ],
                null,
                [
                    'component' => 'com_vikchannelmanager',
                    'client' => 'admin',
                ]
            ),
        ];
    }

    /**
     * Trigger event to allow the plugins to include custom HTML within the view. 
     * 
     * Adds a new toggle to show/hide the "Room Booking" column within the appointments page.
     *
     * @param   mixed   $view   The current view instance.
     *
     * @return  array   The HTML to display.
     */
    public function extendListableColumnsConfiguration($view)
    {
        if (is_string($view->params['listablecols']))
        {
            // convert comma-separated string into an array
            $columns = array_values(array_filter(preg_split('/\s*,\s*/', $view->params['listablecols'])));
        }
        else
        {
            // we already have an array of columns
            $columns = (array) $view->params['listablecols'];
        }

        // include checkbox to toggle the "Room Booking" column
        return [
            'basic' => [
                'vbo_id_order' => [
                    'type'  => 'checkbox',
                    'label' => \JText::_('VCM_VAP_ROOM_BOOKING_COLUMN'),
                    'help'  => \JText::_('VCM_VAP_ROOM_BOOKING_COLUMN_DESC'),
                    'value' => in_array('vbo_id_order', $columns),
                ],
            ],
        ];
    }

    /**
     * Trigger event to allow the plugins to bind the configuration that is going to be saved.
     * 
     * Fetches the "vbo_id_order" parameter and updates the configuration accordingly.
     * 
     * @param   mixed  &$data  The data to bind.
     * 
     * @return  bool   False to abort the saving process.
     */
    public function updateListableColumnsConfiguration(&$data)
    {
        $data = (array) $data;

        if (!isset($data['listablecols'])) {
            // ignore in case the parameter holding the listable columns is missing
            return;
        }

        if (is_string($data['listablecols'])) {
            // convert comma-separated string into an array
            $data['listablecols'] = array_values(array_filter(preg_split('/\s*,\s*/', $data['listablecols'])));
        }

        // check whether the column to show the relation between an appointment and a room booking was enabled
        $index = array_search('vbo_id_order', $data['listablecols']);

        if ($index !== false) {
            // setting enabled, always remove it from the list
            array_splice($data['listablecols'], $index, 1);
        }

        if (\JFactory::getApplication()->input->getBool('vbo_id_order', false)) {
            // setting still enabled, re-add it at the end of the list
            $data['listablecols'][] = 'vbo_id_order';
        }

        // revert the array into a comma-separated string
        $data['listablecols'] = implode(',', $data['listablecols']);
    }

    /**
     * Trigger event to allow the plugins to include custom <TH> within the table. 
     * 
     * In case the "vbo_id_order" key is included within the listable columns parameter,
     * the table head will show a "Room Booking" column.
     *
     * @param   mixed  $view    The current view instance.
     * @param   array  $config  A configuration array.
     *
     * @return  array  An array of TH.
     */
    public function extendAppointmentsTableHead($view, $config)
    {
        if (!in_array('vbo_id_order', \VikAppointments::getListableFields())) {
            return [];
        }

        // align the column to center
        \JFactory::getDocument()->addStyleDeclaration(
            'th[data-id="vbo_id_order"], td[data-id="vbo_id_order"] { text-align: center !important; }'
        );

        // display "Room Booking" column
        return [
            'vbo_id_order' => \JText::_('VCM_VAP_ROOM_BOOKING_COLUMN'),
        ];
    }

    /**
     * Trigger event to allow the plugins to include custom <TD> within the table. 
     * 
     * In case the "vbo_id_order" key is included within the listable columns parameter,
     * the table body will show a "Room Booking" column, holding the ID of the room bookings
     * assigned to the reservations.
     *
     * @param   array   $rows    The elements to scan.
     * @param   mixed   $view    The current view instance.
     * @param   array   $config  A configuration array.
     *
     * @return  array   An array of TD.
     */
    public function extendAppointmentsTableBody($rows, $view, $config)
    {
        if (!in_array('vbo_id_order', \VikAppointments::getListableFields())) {
            return [];
        }

        /** @var E4J\VCM\MVC\Model */
        $bookingRelationModel = \VCMFactory::getContainer()->get('vikchannelmanager.models.bookings.relations');

        /** @var object[] */
        $bookingRelations = $bookingRelationModel->getItems([
            'context' => 'vap.res',
            'id_foreign' => [
                'value' => array_column($rows, 'id'),
            ],
        ]);

        $lookup = [];

        // create VAP_ID -> VBO_ID lookup
        foreach ($bookingRelations as $rel) {
            $lookup[$rel->id_foreign] = $rel->id_order;
        }

        $columns = [];

        // create layout file
        $layout = new \JLayoutFile('integrations.vikappointments.view.reservations.roombookingcolumn', null, [
            'component' => 'com_vikchannelmanager',
            'client' => 'admin',
        ]);

        // iterate all the appointments
        foreach ($rows as $row) {
            $row = (object) $row;
            // inject relation with room booking, if any
            $row->vbo_id_order = $lookup[$row->id] ?? null;

            // render body of the "Room Booking" column
            $columns[] = $layout->render([
                'row'  => $row,
                'view' => $view,
            ]);
        }

        return [
            'vbo_id_order' => $columns,
        ];
    }

    /**
     * Trigger event to allow the plugins to include custom HTML within the view. 
     * 
     * Displays a new field to assign a room booking to the appointment we are editing.
     *
     * @param   mixed   $view   The current view instance.
     *
     * @return  array   The HTML to display.
     */
    public function extendAppointmentManagementPage($view)
    {
        /** @var E4J\VCM\MVC\Model */
        $bookingRelationModel = \VCMFactory::getContainer()->get('vikchannelmanager.models.bookings.relations');

        /** @var object */
        $bookingRelation = $bookingRelationModel->getItem([
            'id_foreign' => (int) $view->reservation->id,
            'context' => 'vap.res',
        ]);

        if ($bookingRelation) {
            // load order details
            $orderLoader = new DatabaseOrderLoader(['id' => $bookingRelation->id_order]);

            $booking = $orderLoader->getOrder();
            $rooms = $orderLoader->getRooms();
        }

        return [
            \JText::_('VCM_ROOM') => \JLayoutHelper::render(
                'integrations.vikappointments.view.reservation.roomrelation',
                [
                    'view' => $view,
                    'booking' => $booking ?? null,
                    'rooms' => $rooms ?? [],
                    'relation' => $bookingRelation,
                ],
                null,
                [
                    'component' => 'com_vikchannelmanager',
                    'client' => 'admin',
                ]
            ),
        ];
    }

    /**
     * Trigger event to allow the plugins to bind the appointment that is going to be saved.
     * 
     * In case the selected room booking has changed, we should remove all the previously
     * registered extra services from that reservation.
     * 
     * @param   mixed  &$data  The data to bind.
     * 
     * @return  bool   False to abort the saving process.
     */
    public function unassignBookingFromReservation(&$data)
    {
        $data = (array) $data;

        if (empty($data['id'])) {
            // ignore if we are in creation mode
            return true;
        }

        $app = \JFactory::getApplication();

        $bookingId = $app->input->getUint('vbo_id_order', null);
        $roomId = $app->input->getUint('vbo_id_order_room', null);

        if (is_null($bookingId) || is_null($roomId)) {
            // missing relational data, move on
            return true;
        }

        $container = \VCMFactory::getContainer();

        /** @var E4J\VCM\MVC\Model */
        $bookingRelationModel = $container->get('vikchannelmanager.models.bookings.relations');

        /** @var object */
        $bookingRelation = $bookingRelationModel->getItem([
            'id_foreign' => (int) $data['id'],
            'context' => 'vap.res',
        ]);

        if (!$bookingRelation) {
            // no booking previously assigned
            return true;
        }

        if ($bookingRelation->id_order == $bookingId && $bookingRelation->id_order_room == $roomId) {
            // nothing has changed
            return true;
        }

        // load the booking details from scratch
        $orderRegistry = new DatabaseOrderLoader(['id' => $bookingRelation->id_order]);

        // prepare instance to deal with extra services
        $extraServicesManager = $container->get(ExtraServicesManager::class, $orderRegistry);

        // fetch appointment details
        $order = \VAPOrderFactory::getAppointments((int) $data['id']);

        foreach ($order->appointments as $appointment) {
            // detach the appointment from the booking bill
            $extraServicesManager->removeService('vikappointments.' . $appointment->id);

            // iterate all the selected options for the booked service
            foreach ($appointment->options as $option) {
                // detach the option from the booking bill
                $extraServicesManager->removeService('vikappointments.option.' . $option->id_assoc);
            }
        }
    }

    /**
     * Trigger event to allow the plugins to bind the appointment that is going to be saved.
     * 
     * Checks whether the saved booking should be assigned to a room booking.
     * 
     * @param   array  $data   The saved data.
     * @param   bool   $isNew  True in case of insert, false otherwise.
     * 
     * @return  void
     */
    public function assignBookingToReservation(array $data, bool $isNew)
    {
        $app = \JFactory::getApplication();

        $bookingId = $app->input->getUint('vbo_id_order', null);
        $roomId = $app->input->getUint('vbo_id_order_room', null);

        if (is_null($bookingId) || is_null($roomId)) {
            // missing relational data, move on
            return;
        }

        /** @var E4J\VCM\MVC\Model */
        $bookingRelationModel = \VCMFactory::getContainer()->get('vikchannelmanager.models.bookings.relations');

        if ($bookingId && $roomId) {
            // assign appointment to booking
            $bookingRelationModel->save([
                'context' => 'vap.res',
                'id_foreign' => (int) $data['id'],
                'id_order' => $bookingId,
                'id_order_room' => $roomId,
            ]);
        } else {
            // detach appointment relations
            $bookingRelationModel->delete([
                'context' => 'vap.res',
                'id_foreign' => (int) $data['id'],
            ]);
        }
    }
}
