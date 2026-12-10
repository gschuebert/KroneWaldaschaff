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
 * Layout variables
 * -----------------
 * @var  object         $view      The view instance.
 * @var  object|null    $relation  The object holding the room relation.
 * @var  object|null    $booking   The details of the room booking, if any.
 * @var  object[]|null  $rooms     A list of booked rooms.
 */
extract($displayData);

echo JHtml::_(
    'bootstrap.renderModal',
    'jmodal-vbo-room-relation',
    [
        'title'       => JText::_('VCM_VBO_ROOM_RELATION_MODAL'),
        'closeButton' => true,
        'keyboard'    => false, 
        'bodyHeight'  => 80,
        'footer'      => '<button type="button" class="btn btn-danger" id="room-relation-remove-btn" style="display: none;">' . JText::_('VRDELETE') . '</button>'
            . '<button type="button" class="btn" id="room-relation-close-btn">' . JText::_('JTOOLBAR_CLOSE') . '</button>',
    ],
    JLayoutHelper::render(
        'integrations.vikbooking.modal.roomrelation',
        [
            'modalId'   => 'jmodal-vbo-room-relation',
            'date'      => JHtml::_('date', $view->reservation->checkin_ts, 'Y-m-d H:i:s', date_default_timezone_get()),
            'mailField' => 'input[name="purchaser_mail"]',
            'selected'  => $relation,
        ],
        null,
        [
            'component' => 'com_vikchannelmanager',
            'client' => 'admin',
        ]
    )
);

JText::script('VRSYSTEMCONFIRMATIONMSG');

?>

<style>
    .room-relation-wrapper {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        margin-top: 10px;
    }
    .room-relation-wrapper > *:first-child {
        flex: 1;
        margin: 0;
    }
</style>

<?php
echo $view->formFactory->createField()
    ->label(JText::_('VCM_ROOM'))
    ->render(function() use ($view, $relation) {
        ?>
        <div id="no-relation-with-room" class="room-relation-wrapper" style="<?php echo $relation ? 'display:none;' : '' ?>">
            <?php
            echo $view->formFactory->createField()
                ->type('alert')
                ->style('warning')
                ->hidden(true)
                ->text(JText::_('VCM_VRE_RES_ROOM_RELATION_MODAL_MISSING_WARNING'));
            ?>

            <button type="button" class="btn" id="room-relation-create-btn">
                <?php echo JText::_('VCM_VBO_ASSIGN_ROOM_BTN'); ?>
            </button>
        </div>

        <div id="has-relation-with-room" class="room-relation-wrapper" style="<?php echo $relation ? '' : 'display:none;'?>">
            <?php
            echo $view->formFactory->createField()
                ->type('alert')
                ->style('success')
                ->hidden(true)
                ->text(JText::_('VCM_VRE_RES_ROOM_RELATION_MODAL_EXISTS_MESSAGE'));
            ?>

            <button type="button" class="btn" id="room-relation-update-btn">
                <?php echo JText::_('VREDIT'); ?>
            </button>
        </div>
        <?php
    });
?>

<input type="hidden" name="vbo_id_order" value="<?php echo (int) !empty($relation->id_order) ? $relation->id_order : 0; ?>" />
<input type="hidden" name="vbo_id_order_room" value="<?php echo (int) !empty($relation->id_order_room) ? $relation->id_order_room : 0; ?>" />

<script>
    (function($) {
        'use strict';

        $(window).on('room.selected', (event) => {
            // switch to selected layout
            $('#no-relation-with-room').hide();
            $('#has-relation-with-room').show();

            // register order and room ID into hidden inputs
            $('input[name="vbo_id_order"]').val(event.params.id_order);
            $('input[name="vbo_id_order_room"]').val(event.params.id_order_room);

            // update billing information only in case the appointment hasn't been assigned to a customer
            if (!$('#vr-users-select').val()) {
                $('input[name="purchaser_nominative"]').val(event?.params?.customer || '');
                $('input[name="purchaser_mail"]').val(event?.params?.email || '');
                $('input[name="purchaser_phone"]').val(event?.params?.phone || '');
            }
        });

        $(function() {
            let openModal;
            if (typeof vreOpenJModal === 'function') {
                openModal = vreOpenJModal;
            } else {
                openModal = (id, url, jqmodal) => { <?php echo VREApplication::getInstance()->bootOpenModalJS(); ?> }
            }

            $('#room-relation-create-btn, #room-relation-update-btn').on('click', () => {
                openModal('vbo-room-relation', null, true);
            });

            $('#room-relation-close-btn').on('click', () => {
                $('#jmodal-vbo-room-relation').modal('hide');
            });

            $('#room-relation-remove-btn').on('click', () => {
                if (confirm(Joomla.JText._('VRSYSTEMCONFIRMATIONMSG'))) {
                    $(window).trigger('room.cleared');
                }

                // auto-dismiss modal on clear
                $('#jmodal-vbo-room-relation').modal('hide');

                // revert layout to unselected
                $('#has-relation-with-room').hide();
                $('#no-relation-with-room').show();

                // unset selected relation
                $('input[name="vbo_id_order"]').val(0);
                $('input[name="vbo_id_order_room"]').val(0);
            });
        });
    })(jQuery);
</script>
