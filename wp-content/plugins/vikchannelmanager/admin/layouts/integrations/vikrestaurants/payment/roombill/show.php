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
 * @var  object      $booking  The booking details.
 * @var  object[]    $rooms    The booked room.
 * @var  \JRegistry  $order    The payment order details.
 * @var  \JRegistry  $params   The payment configuration.
 */
extract($displayData);

?>

<style>
	form.roombill .with-alert {
		text-align: center;
	}
	form.roombill .with-alert .notice {
		margin: 0;
	}
	form.roombill > *:first-child {
		margin-bottom: 20px;
	}
	form.roombill .roombill-continue {
		display: flex;
		align-items: center;
		justify-content: center;
		gap: 10px;
		margin: 0 auto 20px;
		max-width: 500px;
	}
	form.roombill input {
		flex: 1;
	}
</style>

<form action="<?php echo $order->get('notify_url'); ?>" method="post" class="roombill">
	
	<?php if ($rooms): ?>
		<div class="roombill-pick-room with-alert">
			<?php echo VREApplication::getInstance()->alert(JText::_('VCM_VBO_PAYMENT_ROOM_BILL_SITE_SELROOM_LABEL'), 'info'); ?>
		</div>
	<?php endif; ?>

	<?php if (!$booking): ?>
		<div class="roombill-pincode with-alert">
			<?php echo VREApplication::getInstance()->alert(JText::_('VCM_VBO_PAYMENT_ROOM_BILL_SITE_PINCODE_LABEL')); ?>
		</div>
	<?php endif; ?>

	<div class="roombill-continue">
		<?php if ($rooms): ?>
			<div class="vre-select-wrapper">
				<select name="roombill[index_ord_room]" class="vre-select required">
					<?php
					$options = [];

					$options[] = JHtml::_('select.option', '', JText::_('JGLOBAL_SELECT_AN_OPTION'));

					foreach ($rooms as $i => $room) {
						// set up room name
						$name = $room->roomName;

						if ($room->t_first_name || $room->t_last_name) {
							// include traveler name
							$name .= ' - ' . trim($room->t_first_name . ' ' . $room->t_last_name);
						}

						$options[] = JHtml::_('select.option', $i, $name);
					}

					echo JHtml::_('select.options', $options);
					?>
				</select>
			</div>
		<?php elseif (!$booking): ?>
			<input type="text" name="roombill[pincode]" class="required" placeholder="<?php echo $this->escape(JText::_('VCM_VBO_PAYMENT_ROOM_BILL_SITE_PINCODE_HINT')); ?>" />
		<?php endif; ?>

		<button type="button" class="vre-btn primary"><?php echo JText::_('VRCONTINUE'); ?></button>
	</div>

</form>

<script>
	(function($) {
		'use strict';

		$(function() {
			const formValidator = new VikFormValidator('form.roombill', 'vrrequiredfield');

			$('.roombill-continue button').on('click', () => {
				if (formValidator.validate()) {
					$(formValidator.form).submit();
				}
			});
		});
	})(jQuery);
</script>