<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2022 e4j - Extensionsforjoomla.com. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

// No direct access
defined('ABSPATH') or die('No script kiddies please!');

use E4J\VCM\DI\Container;

/**
 * Factory application class.
 *
 * @since 	1.8.11
 */
final class VCMFactory
{
	/**
	 * Application configuration handler.
	 *
	 * @var VCMConfigRegistry
	 */
	private static $config;

	/**
	 * Application platform handler.
	 *
	 * @var E4J\VCM\Platform\PlatformInterface
	 */
	private static $platform;

	/**
	 * Chat asynchronous processors mediator.
	 * 
	 * @var VCMChatAsyncMediator
	 */
	private static $chatAsyncMediator;

	/**
	 * Global container object.
	 *
	 * @var Container
	 * @since 1.9.27
	 */
	private static $container;

	/**
	 * Class constructor.
	 * @private This object cannot be instantiated. 
	 */
	private function __construct()
	{
		// never called
	}

	/**
	 * Class cloner.
	 * @private This object cannot be cloned.
	 */
	private function __clone()
	{
		// never called
	}

	/**
	 * Returns the current configuration object.
	 *
	 * @return 	VCMConfigRegistry
	 */
	public static function getConfig()
	{
		// check if config class is already instantiated
		if (is_null(static::$config))
		{
			// cache instantiation
			static::$config = new VCMConfigRegistryDatabase([
				'db' => JFactory::getDbo(),
			]);
		}

		return static::$config;
	}

	/**
	 * Returns the current platform handler.
	 *
	 * @return 	E4J\VCM\Platform\PlatformInterface
	 */
	public static function getPlatform()
	{
		// check if platform class is already instantiated
		if (is_null(static::$platform))
		{
			if (E4J\VCM\Platform\Detector::isWordPress())
			{
				// running WordPress platform
				static::$platform = new E4J\VCM\Platform\CMS\WordPressPlatform;
			}
			else
			{
				// running Joomla platform
				static::$platform = new E4J\VCM\Platform\CMS\JoomlaPlatform;
			}
		}

		return static::$platform;
	}

	/**
	 * Returns the chat asynchronous processors mediator.
	 *
	 * @return 	VCMChatAsyncMediator
	 */
	public static function getChatAsyncMediator()
	{
		if (is_null(static::$chatAsyncMediator))
		{
			// save queue jobs within the database
			$asyncQueue = new VCMChatAsyncQueueDatabase;

			// create internal logger
			$logger = new VCMLogDriverJsonlines(
				// groups logs by day
				VBO_MEDIA_PATH . '/logs/ai/async-chat/' . JHtml::_('date', 'now', 'Y-m-d') . '.php',
				[
					// auto-delete log files that were updated more than 4 weeks ago
					'gc_threshold' => '-4 weeks',
				]
			);

			// create new mediator
			static::$chatAsyncMediator = new VCMChatAsyncMediator($asyncQueue, $logger);

			// attach processors
			static::$chatAsyncMediator->attachProcessor(new VCMChatAsyncProcessorTaskmanager);
			static::$chatAsyncMediator->attachProcessor(new VCMChatAsyncProcessorSelflearning);
			static::$chatAsyncMediator->attachProcessor(new VCMChatAsyncProcessorPhonedetection);
		}

		return static::$chatAsyncMediator;
	}

	/**
	 * Returns the global service container object, only creating it if it doesn't already exist.
	 *
	 * @return  Container
	 * 
	 * @since   1.9.27
	 */
	public static function getContainer()
	{
		if (!static::$container)
		{
			// create the default container during the first set up
			static::$container = (new Container)
				->registerServiceProvider(new \E4J\VCM\Service\Provider\IntegrationsService)
				->registerServiceProvider(new \E4J\VCM\Service\Provider\LoggerService)
				->registerServiceProvider(new \E4J\VCM\Service\Provider\ModelsService)
				->registerServiceProvider(new \E4J\VCM\Service\Provider\PNDService)
				->registerServiceProvider(new \E4J\VCM\Service\Provider\RMSService);

			/**
			 * Third-party plugins can subscribe to this hook to alter at runtime the
			 * resources registered for depending-injection auto-binding.
			 * 
			 * @param   Container  $container
			 * 
			 * @return  void
			 * 
			 * @since   1.9.27
			 */
			static::getPlatform()->getDispatcher()->trigger('onSetupContainer', [static::$container]);
		}

		return static::$container;
	}
}
