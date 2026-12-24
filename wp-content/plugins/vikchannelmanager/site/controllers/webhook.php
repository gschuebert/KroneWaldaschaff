<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      Alessio Gaggii - E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE
 * @link        https://vikwp.com
 */

// No direct access to this file
defined('ABSPATH') or die('No script kiddies please!');

/**
 * VikChannelManager webhook controller endpoint.
 *
 * @since 1.9.19
 */
class VikChannelManagerControllerWebhook extends JControllerAdmin
{
	/**
	 * Processes a list of notifications posted through a JSON payload.
	 * 
	 * @return 	void
	 */
	public function process()
	{
		$app = JFactory::getApplication();

		try {
			if (!hash_equals(md5(VikChannelManager::getApiKey()), VCMAuthHelper::getBearer())) {
				// unauthorized access detected
				throw new Exception(JText::_('JERROR_ALERTNOAUTHOR'), 401);
			}

			// extract channel from payload
			$channelId = $app->input->json->get('channel');

			if (!$channelId) {
				throw new Exception('Missing channel', 400);
			}

			$channel = VikChannelManager::getChannel($channelId);

			// make sure the user owns the provided channel
			if (!$channel) {
				throw new Exception("Missing channel ($channelId) capabilities", 403);
			}

			// access all notifications from the JSON request body
			$notifications = $app->input->json->get('notifications', [], 'array');

			if (!$notifications) {
				// missing notification details
				throw new Exception('Missing notification details', 400);
			}

			$receiver = new VCMWebhookReceiver(
				new VCMWebhookFactory,
				[
					'channel' => $channel['name'],
				]
			);

			// collect notifications one by one
			foreach ($notifications as $notification) {
				// collect notification
				$receiver->collect($notification);
			}
		} catch (Throwable $error) {
			// terminate the execution with the error caught
			VCMHttpDocument::getInstance($app)->close($error->getCode(), $error->getMessage());
		}

		// notifications collected successfully
		VCMHttpDocument::getInstance($app)->json(['success' => true]);
	}
}
