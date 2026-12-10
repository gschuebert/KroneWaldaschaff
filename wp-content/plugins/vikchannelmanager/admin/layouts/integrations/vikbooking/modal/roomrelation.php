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
 * @var  string  $modalId    The attribute ID used to create the modal.
 * @var  string  $date       The check-in date to filter the bookings.
 * @var  string  $ajaxUrl    The URL used to perform AJAX requests.
 * @var  string  $mailField  The selector used to access the customer e-mail field.
 * @var  mixed   $selected   Either an object containing the selected value (id_order and id_order_room).
 *                           Null in case of empty selection.
 */
extract($displayData);

JText::script('VCM_VBO_COUNT_N_ROOMS');
JText::script('VCM_VBO_ASSIGN_ROOM_BTN');
JText::script('VCMSELECT');
JText::script('JGLOBAL_NO_MATCHING_RESULTS');

?>

<style>
	#room-relation-table .rooms-container {
		display: flex;
		justify-content: center;
		flex-wrap: wrap;
	}
	#room-relation-table .room-details {
		padding: 16px 10px;
		border: 2px solid #bbb;
		border-radius: 4px;
		background-color: #f1f2f8;
		text-align: center;
		margin: 8px;
		width: calc(calc(100% / 3) - 16px);
	}
	#room-relation-table .room-details > * {
		margin: 4px 0;
	}
</style>

<div style="padding:10px">
	
	<table class="order-status-table" id="room-relation-table">

		<thead>
			<tr>
				<!-- ID -->
				<th style="text-align: left;"><?php echo JText::_('VBDASHUPRESONE'); ?></th>
				<!-- Room -->
				<th style="text-align: left;"><?php echo JText::_('VBCSVROOM'); ?></th>
				<!-- Check-in -->
				<th style="text-align: left;"><?php echo JText::_('VBDASHUPRESTHREE'); ?></th>
				<!-- Check-out -->
				<th style="text-align: left;"><?php echo JText::_('VBDASHUPRESFOUR'); ?></th>
				<!-- Customer -->
				<th style="text-align: left;"><?php echo JText::_('VBOCUSTOMER'); ?></th>
				<!-- SELECTED -->
				<th style="text-align: center;">&nbsp;</th>
				<!-- ACTION -->
				<th style="text-align: right;">&nbsp;</th>
			</tr>
		</thead>

		<tbody></tbody>

	</table>

</div>

<script>
	(function($) {
		'use strict';

		let selectedValue = <?php echo !empty($selected) ? json_encode($selected) : 'null'; ?>;

		const loadEligibleVikBookingReservations = () => {
			return new Promise((resolve, reject) => {
				UIAjax.do(
					'<?php echo VBOFactory::getPlatform()->getUri()->ajax('index.php?option=com_vikbooking&task=roombooking.eligible'); ?>',
					{
						date: '<?php echo $date; ?>',
					},
					(data) => {
						if (Array.isArray(data)) {
							if (data.length) {
								resolve(data);
							} else {
								reject(Joomla.JText._('JGLOBAL_NO_MATCHING_RESULTS'));
							}
						} else {
							reject('Malformed response.');
						}
					},
					(error) => {
						try {
							reject(JSON.parse(error.responseText).message || 'Error');
						} catch (e) {
							reject(error.responseText || 'Error');
						}
					}
				);
			});
		}

		$(function() {
			const table = $('#room-relation-table');

			$('#<?php echo $modalId; ?>').on('show', () => {
				if (selectedValue) {
					$('#room-relation-remove-btn').show();
				} else {
					$('#room-relation-remove-btn').hide();
				}

				loadEligibleVikBookingReservations().then((orders) => {
					// reset rows
					table.find('tbody').html('');

					const purchaserEmail = $('<?php echo $mailField; ?>').val();

					orders.forEach((order) => {
						let tr = $('<tr></tr>');

						// attach order ID
						tr.append($('<td style="text-align: left;"></td>').text(order.id));

						// attach room ID
						let roomTD = $('<td style="text-align: left;"></td>');

						if (order.rooms.length == 1) {
							// add room name
							roomTD.append($('<span></span>').text(order.rooms[0].name));

							if (order.rooms[0].unit) {
								roomTD.append(
									$('<span class="badge badge-info" style="margin-left: 4px; vertical-align: middle;"></span>')
										.text(order.rooms[0].unit)
								);
							}
						} else {
							roomTD.text(Joomla.JText._('VCM_VBO_COUNT_N_ROOMS').replace(/%d/, order.rooms.length));
						}

						tr.append(roomTD);

						// attach check-in
						tr.append(
							$('<td style="text-align: left;"></td>')
								.append('<i class="fas fa-sign-in-alt" style="margin-right: 4px;"></i>')
								.append($('<span></span>').text(order.checkin))
						);

						// attach check-out
						tr.append(
							$('<td style="text-align: left;"></td>')
								.append('<i class="fas fa-sign-out-alt" style="margin-right: 4px;"></i>')
								.append($('<span></span>').text(order.checkout))
						);

						// attach customer
						if (order.rooms.length && order.rooms[0].traveler) {
							tr.append(
								$('<td style="text-align: left;"></td>')
									.append($('<div></div>').text(order.rooms[0].traveler))
									.append($('<div class="small"></div>').text(order.email))
							);
						} else {
							tr.append($('<td style="text-align: left;"></td>').text(order.email));
						}

						// attach selected badge
						tr.append($('<td class="room-selected" style="text-align: center;"></td>'));

						// attach action
						tr.append(
							$('<td style="text-align: right;"></td>').html(
								$('<button type="button" class="btn btn-primary root-button"></button>')
									.attr('data-order', order.id)
									.attr('data-room', order.rooms.length == 1 ? order.rooms[0].idOrderRoom : 0)
									.attr('data-customer', order.rooms.length == 1 ? order.rooms[0].traveler : 0)
									.attr('data-email', order.email)
									.attr('data-phone', order.phone)
									.addClass(order.rooms.length > 1 ? 'select-room' : 'pick-room')
									.text(Joomla.JText._(
										order.rooms.length > 1 ? 'VCMSELECT' : 'VCM_VBO_ASSIGN_ROOM_BTN'
									))
							)
						);

						if (purchaserEmail && purchaserEmail.toLowerCase() === order.email.toLowerCase()) {
							// display at the beginning
							table.find('tbody').prepend(tr);
						} else {
							// append at the end
							table.find('tbody').append(tr);
						}

						if (order.rooms.length > 1) {
							let boxes = $('<div class="rooms-container"></div>');

							order.rooms.forEach((room) => {
								let box = $('<div class="room-details"></div>');

								// attach room name
								box.append($('<div class="room-name"></div>').text(room.name));

								// attach room identifier
								if (room.unit) {
									box.append(
										$('<div class="room-unit"></div>')
											.append($('<span class="badge badge-info"></span>').text(room.unit))
									);
								}

								// attach room traveler name
								box.append($('<div class="room-customer"></div>').text(room.traveler));

								// attach action
								box.append(
									$('<button type="button" class="btn btn-primary pick-room"></button>')
										.attr('data-order', order.id)
										.attr('data-room', room.idOrderRoom)
										.attr('data-customer', room.traveler)
										.attr('data-email', order.email)
										.attr('data-phone', order.phone)
										.text(Joomla.JText._('VCM_VBO_ASSIGN_ROOM_BTN'))
								);

								boxes.append(box);	
							});

							let roomTR = $('<tr class="track-comment hidden-phone" style="display:none;"></tr>');
							roomTR.attr('data-order', order.id);
							roomTR.append($('<td colspan="7"></td>').html(boxes));
							roomTR.insertAfter(tr);
						}
					});

					if (selectedValue) {
						let btn = table.find('button.root-button')
							.filter('[data-order="' + selectedValue.id_order + '"]')
							.filter('[data-room="' + selectedValue.id_order_room + '"]');

						if (btn.length) {
							btn.prop('disabled', true);
						} else {
							btn = table.find('button.root-button.select-room')
								.filter('[data-order="' + selectedValue.id_order + '"]')
								.trigger('click');

							table.find('button.pick-room')
								.filter('[data-order="' + selectedValue.id_order + '"]')
								.filter('[data-room="' + selectedValue.id_order_room + '"]')
								.replaceWith('<i class="fas fa-check-circle ok fa-2x"></i>');
						}

						btn.closest('td').prev().append('<i class="fas fa-check-circle ok fa-2x"></i>');
					}
				}).catch((error) => {
					setTimeout(() => {
						alert(error);

						// auto-dismiss modal on error
						$('#<?php echo $modalId; ?>').modal('hide');
					}, 256);
				});
			});

			$(document).on('click', 'button.select-room[data-order]', (event) => {
				let idOrder = $(event.target).attr('data-order');

				$('button.select-room[data-order]').prop('disabled', false);
				$(event.target).prop('disabled', true);

				table.find('.track-comment').hide();
				table.find('.track-comment[data-order="' + idOrder + '"]').show();
			});

			$(document).on('click', 'button.pick-room[data-order][data-room]', (event) => {
				selectedValue = {
					id_order: $(event.target).attr('data-order'),
					id_order_room: $(event.target).attr('data-room'),
				};

				// inject received selected details within the event to dispatch
				const selectEvent = $.Event('room.selected');
				
				selectEvent.params = Object.assign({
					customer: $(event.target).attr('data-customer'),
					email: $(event.target).attr('data-email'),
					phone: $(event.target).attr('data-phone'),
				}, selectedValue);

				// trigger event
				$(window).trigger(selectEvent);

				// auto-dismiss modal on select
				$('#<?php echo $modalId; ?>').modal('hide');
			});

			$(window).on('room.cleared', () => {
				// clear selected value
				selectedValue = null;
			});
		});
	})(jQuery);
</script>