<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      e4j - Extensionsforjoomla.com
 * @copyright   Copyright (C) 2018 e4j - Extensionsforjoomla.com. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

// No direct access to this file
defined('ABSPATH') or die('No script kiddies please!');

?>

<div class="vcmwizardcontainer">
	
	<div class="vcmwizardapicontainer">
		
		<div class="vcmwizardapititlediv">
			<?php echo JText::_('VCMWIZARDAPIKEYTITLE'); ?>
		</div>
		
		<div class="vcmwizardapilabeldiv">
			<?php echo JText::_('VCMWIZARDAPIKEYLABEL'); ?>
		</div>
	
		<div class="vcmwizardapikeydiv">
			
			<div class="vcmapikeytextdiv">
				<div class="vcmorderapikeydiv">
					<div class="vcmorderapikeyinner">
						<span class="vcmorderapikeylabspan"><?php echo JText::_('VCMAPIKEY'); ?></span>
						<div class="vcmorderapikeyinner-wizard">
							<span><?php echo class_exists('VikBookingIcons') ? '<i class="' . VikBookingIcons::i('key') . '"></i>' : ''; ?></span>
							<input class="vcmorderapikeyvalinput" name="apikey" size="28" id="vcmapikeytext" placeholder="API Key"/>
						</div>
					</div>
				</div>
			</div>
			
			<div class="vcmapikeyactiondiv">
				<button type="button" class="btn btn-primary" id="activate-apikey-btn"><?php echo JText::_('VCMWIZARDINSERTBUTTON'); ?></button>
			</div>
			
		</div>
		
		<div class="vcmwizarderrordiv">
			
		</div>

		<div class="vcm-wizard-getapikey">
			<span class="vcm-wizard-getapikey-info">
				<?php echo JText::sprintf('VCMWIZGETAPIKEY', '<a href="https://e4jconnect.com" target="_blank">e4jConnect.com</a>'); ?>
			</span>
		</div>
		
	</div>

</div>

<script>
	(function($) {
		'use strict';

		const validateApiKey = (apiKey) => {
			return new Promise((resolve, reject) => {
				VBOCore.doAjax(
					'<?php echo VCMFactory::getPlatform()->getUri()->ajax('index.php?option=com_vikchannelmanager&task=wizard_store_api_key'); ?>',
					{
						apikey: apiKey,
					},
					(response) => {
						if (response.substr(0, 9) == 'e4j.error') {
							reject(response.substr(10));
						} else {
							resolve(response);
						}
					},
					(error) => {
						reject(error.responseText || error.statusText || 'Connection lost.');
					}
				);
			});
		}

		$(function() {
			$('#activate-apikey-btn').on('click', function() {
				$('#vcmapikeytext').prop('readonly', true);
				$(this).prop('disabled', true);

				$('.vcmwizarderrordiv').html('').hide();
				$('#vcmapikeytext').removeClass('vcmapirefused').addClass('vcmapiloading');
				
				const apikey = $('#vcmapikeytext').val();

				validateApiKey(apikey).then((response) => {
					document.location.href = '<?php echo VCMFactory::getPlatform()->getUri()->admin('index.php?option=com_vikchannelmanager&fromwizard=1'); ?>';
				}).catch((error) => {
					$('.vcmwizarderrordiv').html(error).show();
					$('#vcmapikeytext').addClass('vcmapirefused').prop('readonly', false);
					$(this).prop('disabled', false);
				}).finally(() => {
					$('#vcmapikeytext').removeClass('vcmapiloading');
				});
			});
		});

	})(jQuery);
</script>