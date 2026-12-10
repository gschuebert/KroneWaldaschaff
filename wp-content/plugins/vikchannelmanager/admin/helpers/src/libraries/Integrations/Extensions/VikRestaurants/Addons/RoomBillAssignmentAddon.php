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
use E4J\VCM\Integrations\Order\ExtraServicesManager;
use E4J\VCM\Integrations\Order\Registry\DatabaseOrderLoader;

/**
 * Implements several tools to automatically assign a reservation/order to a room booking directly from the back-end.
 * 
 * @since 1.9.27
 */
class RoomBillAssignmentAddon extends VikRestaurantsAddon
{
    /**
     * @inheritDoc
     */
    public function implement()
    {
        ///////////////////////////
        ///// VIK RESTAURANTS /////
        ///////////////////////////

        $this->vreDispatcher->subscribe('onDisplayViewOrderinfo', [$this, 'displayRelationOrderInfoModal']);
        $this->vreDispatcher->subscribe('onDisplayViewTkorderinfo', [$this, 'displayRelationOrderInfoModal']);
        $this->vreDispatcher->subscribe('onDisplayViewConfigresGlobalColumns', [$this, 'extendListableColumnsRestaurantConfiguration']);
        $this->vreDispatcher->subscribe('onDisplayViewConfigtkGlobalColumns', [$this, 'extendListableColumnsTakeAwayConfiguration']);
        $this->vreDispatcher->subscribe('onBeforeSaveConfigres', [$this, 'updateListableColumnsConfiguration']);
        $this->vreDispatcher->subscribe('onBeforeSaveConfigtk', [$this, 'updateListableColumnsConfiguration']);
        $this->vreDispatcher->subscribe('onDisplayReservationsTableTH', [$this, 'extendReservationsTableHead']);
        $this->vreDispatcher->subscribe('onDisplayTkreservationsTableTH', [$this, 'extendReservationsTableHead']);
        $this->vreDispatcher->subscribe('onDisplayReservationsTableTD', [$this, 'extendReservationsTableBody']);
        $this->vreDispatcher->subscribe('onDisplayTkreservationsTableTD', [$this, 'extendReservationsTableBody']);
        $this->vreDispatcher->subscribe('onDisplayViewReservation', [$this, 'extendReservationManagementPage']);
        $this->vreDispatcher->subscribe('onDisplayViewTkreservation', [$this, 'extendOrderManagementPage']);
        $this->vreDispatcher->subscribe('onBeforeSaveReservation', [$this, 'unassignBookingFromReservation']);
        $this->vreDispatcher->subscribe('onBeforeSaveTkreservation', [$this, 'unassignBookingFromOrder']);
        $this->vreDispatcher->subscribe('onAfterSaveReservation', [$this, 'assignBookingToReservation']);
        $this->vreDispatcher->subscribe('onAfterSaveTkreservation', [$this, 'assignBookingToOrder']);

    }

    /**
     * Trigger event to allow the plugins to include custom HTML within the view. 
     * It is possible to return an associative array to group the HTML strings
     * under different fieldsets. Plain/html string will be always pushed within
     * the "custom" fieldset instead.
     * 
     * Displays the assigned room booking, if any, within the "order info" modals.
     *
     * @param   mixed   $view   The current view instance.
     *
     * @return  array   The HTML to display.
     */
    public function displayRelationOrderInfoModal($view)
    {
        // estimate view type
        $type = isset($view->order->id_table) ? 'res' : 'ord';

        /** @var E4J\VCM\MVC\Model */
        $bookingRelationModel = \VCMFactory::getContainer()->get('vikchannelmanager.models.bookings.relations');

        /** @var object */
        $bookingRelation = $bookingRelationModel->getItem([
            'id_foreign' => (int) $view->order->id,
            'context' => 'vre.' . $type,
        ]);

        if (!$bookingRelation) {
            // no relations found for this reservation/order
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
                'integrations.vikrestaurants.view.orderinfo.roombooking',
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
     * Adds a new toggle to show/hide the "Room Booking" column within the reservations page.
     *
     * @param   mixed   $view   The current view instance.
     *
     * @return  array   The HTML to display.
     */
    public function extendListableColumnsRestaurantConfiguration($view)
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
        $extraFields = [
            'basic' => [
                'vbo_id_order' => [
                    'type' => 'checkbox',
                    'label' => \JText::_('VCM_VAP_ROOM_BOOKING_COLUMN'),
                    'help' => \JText::_('VCM_VRE_RES_ROOM_BOOKING_COLUMN_DESC'),
                    'checked' => in_array('vbo_id_order', $columns),
                ],
            ],
        ];

        $forms = [];

        // iterate all the extra fields position by position
        foreach ($extraFields as $position => $fields) {
            // in case the position does not exist, create it
            if (!isset($forms[$position])) {
                $forms[$position] = '';
            }

            // render fields and append them at the end of the requested position
            $forms[$position] .= \JLayoutHelper::render(
                'form.fields',
                [
                    'fields' => $fields,
                ],
                null,
                [
                    'component' => 'com_vikrestaurants',
                    'client' => 'admin',
                ]
            );
        }

        return $forms;
    }

    /**
     * Trigger event to allow the plugins to include custom HTML within the view. 
     * 
     * Adds a new toggle to show/hide the "Room Booking" column within the orders page.
     *
     * @param   mixed   $view   The current view instance.
     *
     * @return  array   The HTML to display.
     */
    public function extendListableColumnsTakeAwayConfiguration($view)
    {
        if (is_string($view->params['tklistablecols']))
        {
            // convert comma-separated string into an array
            $columns = array_values(array_filter(preg_split('/\s*,\s*/', $view->params['tklistablecols'])));
        }
        else
        {
            // we already have an array of columns
            $columns = (array) $view->params['tklistablecols'];
        }

        // include checkbox to toggle the "Room Booking" column
        $extraFields = [
            'basic' => [
                'vbo_id_order' => [
                    'type' => 'checkbox',
                    'label' => \JText::_('VCM_VAP_ROOM_BOOKING_COLUMN'),
                    'help' => \JText::_('VCM_VRE_ORD_ROOM_BOOKING_COLUMN_DESC'),
                    'checked' => in_array('vbo_id_order', $columns),
                ],
            ],
        ];

        $forms = [];

        // iterate all the extra fields position by position
        foreach ($extraFields as $position => $fields) {
            // in case the position does not exist, create it
            if (!isset($forms[$position])) {
                $forms[$position] = '';
            }

            // render fields and append them at the end of the requested position
            $forms[$position] .= \JLayoutHelper::render(
                'form.fields',
                [
                    'fields' => $fields,
                ],
                null,
                [
                    'component' => 'com_vikrestaurants',
                    'client' => 'admin',
                ]
            );
        }

        return $forms;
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

        // estimate the correct configuration key
        $key = array_key_exists('listablecols', $data) ? 'listablecols' : (array_key_exists('tklistablecols', $data) ? 'tklistablecols' : null);

        if (!$key) {
            // ignore in case the parameter holding the listable columns is missing
            return;
        }

        if (is_string($data[$key])) {
            // convert comma-separated string into an array
            $data[$key] = array_values(array_filter(preg_split('/\s*,\s*/', $data[$key])));
        }

        // check whether the column to show the relation between a reservation/order and a room booking was enabled
        $index = array_search('vbo_id_order', $data[$key]);

        if ($index !== false) {
            // setting enabled, always remove it from the list
            array_splice($data[$key], $index, 1);
        }

        if (\JFactory::getApplication()->input->getBool('vbo_id_order', false)) {
            // setting still enabled, re-add it at the end of the list
            $data[$key][] = 'vbo_id_order';
        }

        // revert the array into a comma-separated string
        $data[$key] = implode(',', $data[$key]);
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
    public function extendReservationsTableHead($view, $config)
    {
        if (!in_array('vbo_id_order', \VikRestaurants::getListableFields())) {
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
    public function extendReservationsTableBody($rows, $view, $config)
    {
        if (!in_array('vbo_id_order', \VikRestaurants::getListableFields())) {
            return [];
        }

        if (!$rows) {
            return [];
        }

        /** @var E4J\VCM\MVC\Model */
        $bookingRelationModel = \VCMFactory::getContainer()->get('vikchannelmanager.models.bookings.relations');

        /** @var object[] */
        $bookingRelations = $bookingRelationModel->getItems([
            'context' => 'vre.' . (isset($rows[0]['id_table']) ? 'res' : 'ord'),
            'id_foreign' => [
                'value' => array_column($rows, 'id'),
            ],
        ]);

        $lookup = [];

        // create VRE_ID -> VBO_ID lookup
        foreach ($bookingRelations as $rel) {
            $lookup[$rel->id_foreign] = $rel->id_order;
        }

        $columns = [];

        // create layout file
        $layout = new \JLayoutFile('integrations.vikrestaurants.view.reservations.roombookingcolumn', null, [
            'component' => 'com_vikchannelmanager',
            'client' => 'admin',
        ]);

        // iterate all the reservations/orders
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
     * Displays a new field to assign a room booking to the reservation we are editing.
     *
     * @param   mixed   $view   The current view instance.
     *
     * @return  array   The HTML to display.
     */
    public function extendReservationManagementPage($view)
    {
        /** @var E4J\VCM\MVC\Model */
        $bookingRelationModel = \VCMFactory::getContainer()->get('vikchannelmanager.models.bookings.relations');

        /** @var object */
        $bookingRelation = $bookingRelationModel->getItem([
            'id_foreign' => (int) $view->reservation->id,
            'context' => 'vre.res',
        ]);

        if ($bookingRelation) {
            // load order details
            $orderLoader = new DatabaseOrderLoader(['id' => $bookingRelation->id_order]);

            $booking = $orderLoader->getOrder();
            $rooms = $orderLoader->getRooms();
        }

        return [
            'booking' => \JLayoutHelper::render(
                'integrations.vikrestaurants.view.reservation.roomrelation',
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
     * Trigger event to allow the plugins to include custom HTML within the view. 
     * 
     * Displays a new field to assign a room booking to the order we are editing.
     *
     * @param   mixed   $view   The current view instance.
     *
     * @return  array   The HTML to display.
     */
    public function extendOrderManagementPage($view)
    {
        /** @var E4J\VCM\MVC\Model */
        $bookingRelationModel = \VCMFactory::getContainer()->get('vikchannelmanager.models.bookings.relations');

        /** @var object */
        $bookingRelation = $bookingRelationModel->getItem([
            'id_foreign' => (int) $view->order->id,
            'context' => 'vre.ord',
        ]);

        if ($bookingRelation) {
            // load order details
            $orderLoader = new DatabaseOrderLoader(['id' => $bookingRelation->id_order]);

            $booking = $orderLoader->getOrder();
            $rooms = $orderLoader->getRooms();
        }

        return [
            'booking' => \JLayoutHelper::render(
                'integrations.vikrestaurants.view.order.roomrelation',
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
     * Trigger event to allow the plugins to bind the reservation that is going to be saved.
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
            'context' => 'vre.res',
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

        // fetch reservation details
        $reservation = \VREOrderFactory::getReservation((int) $data['id']);

        foreach ($reservation->items as $item) {
            // detach the reservation item from the booking bill
            $extraServicesManager->removeService('vikrestaurants.res.item.' . $item->id);
        }
    }

    /**
     * Trigger event to allow the plugins to bind the order that is going to be saved.
     * 
     * In case the selected room booking has changed, we should remove all the previously
     * registered extra services from that order.
     * 
     * @param   mixed  &$data  The data to bind.
     * 
     * @return  bool   False to abort the saving process.
     */
    public function unassignBookingFromOrder(&$data)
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
            'context' => 'vre.ord',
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

        // fetch order details
        $order = \VREOrderFactory::getOrder((int) $data['id']);

        foreach ($order->items as $item) {
            // detach the order item from the booking bill
            $extraServicesManager->removeService('vikrestaurants.ord.item.' . $item->id);
        }
    }

    /**
     * Trigger event to allow the plugins to bind the reservation that is going to be saved.
     * 
     * Checks whether the saved reservation should be assigned to a room booking.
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
            // assign reservation to booking
            $bookingRelationModel->save([
                'context' => 'vre.res',
                'id_foreign' => (int) $data['id'],
                'id_order' => $bookingId,
                'id_order_room' => $roomId,
            ]);
        } else {
            // detach reservation relations
            $bookingRelationModel->delete([
                'context' => 'vre.res',
                'id_foreign' => (int) $data['id'],
            ]);
        }
    }

    /**
     * Trigger event to allow the plugins to bind the order that is going to be saved.
     * 
     * Checks whether the saved order should be assigned to a room booking.
     * 
     * @param   array  $data   The saved data.
     * @param   bool   $isNew  True in case of insert, false otherwise.
     * 
     * @return  void
     */
    public function assignBookingToOrder(array $data, bool $isNew)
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
            // assign reservation to booking
            $bookingRelationModel->save([
                'context' => 'vre.ord',
                'id_foreign' => (int) $data['id'],
                'id_order' => $bookingId,
                'id_order_room' => $roomId,
            ]);
        } else {
            // detach reservation relations
            $bookingRelationModel->delete([
                'context' => 'vre.ord',
                'id_foreign' => (int) $data['id'],
            ]);
        }
    }
}
