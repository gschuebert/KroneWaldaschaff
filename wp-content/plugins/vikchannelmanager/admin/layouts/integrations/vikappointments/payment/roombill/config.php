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

?>

<script>
	(function($) {
		if (window.hasOwnProperty('VIKAPPOINTMENTS_BILL_ROOM_PAYMENT')) {
			// scripts already initialized
			return;
		}

		// register flag to avoid attaching the same callback more than once
		window['VIKAPPOINTMENTS_BILL_ROOM_PAYMENT'] = true;

		// listen every payment file change
		$(document).on('payment.load', '.vikpayparamdiv', () => {
			if ($('select[name="file"]').val() === 'room_bill') {
				// when the select payment is "room_bill", disable the "Auto-Set Order Confirmed" parameter
				$('input[name="setconfirmed"]').prop('checked', false).prop('disabled', true).trigger('change');
			} else {
				// otherwise re-enable the "Auto-Set Order Confirmed" parameter
				$('input[name="setconfirmed"]').prop('disabled', false);
			}
		});
	})(jQuery);
</script>
