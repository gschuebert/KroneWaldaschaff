<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Service\Provider;

defined('ABSPATH') or die('No script kiddies please!');

use E4J\VCM\DI\Container;
use E4J\VCM\DI\ServiceProviderInterface;
use E4J\VCM\PND\Dispatcher as PushNotificationDispatcher;
use E4J\VCM\PND\E4jConnectDispatcher;
use E4J\VCM\PND\LazyDispatcher as LazyPushNotificationDispatcher;

/**
 * Dependency-injection provider for the PND service setup.
 *
 * @since 1.9.27
 */
class PNDService implements ServiceProviderInterface
{
    /**
     * @inheritDoc
     */
    public function register(Container $container)
    {
        $container->alias('vikchannelmanager.pnd', PushNotificationDispatcher::class)
            ->set(PushNotificationDispatcher::class, function(array $options = []) use ($container) {
                $logger = $options['logger'] ?? null;

                if (!$logger instanceof \VCMLogInterface) {
                    /** @var \VCMLogInterface */
                    $logger = $container->get('vikchannelmanager.logger', [
                        'scope' => 'pnd',
                    ]);
                }

                return new E4jConnectDispatcher($logger);
            });

        $container->alias('vikchannelmanager.pnd.lazy', LazyPushNotificationDispatcher::class)
            ->set(LazyPushNotificationDispatcher::class, function(array $options = []) use ($container) {
                return new LazyPushNotificationDispatcher(
                    $container->get(PushNotificationDispatcher::class, $options)
                );
            })->share(true);
    }
}
