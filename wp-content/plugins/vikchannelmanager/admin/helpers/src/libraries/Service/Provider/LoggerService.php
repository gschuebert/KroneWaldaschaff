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

/**
 * Dependency-injection provider for the Logger service setup.
 *
 * @since 1.9.27
 */
class LoggerService implements ServiceProviderInterface
{
    /**
     * @inheritDoc
     */
    public function register(Container $container)
    {
        $container->alias('vikchannelmanager.logger', \VCMLogInterface::class)
            ->set(\VCMLogInterface::class, function(array $options = []) {
                if (empty($options['scope'])) {
                    $options['scope'] = 'generic';
                }

                // convert the scope into a sub-path
                $path = str_replace('.', '/', $options['scope']);

                // use JSON Lines file logger
                return new \VCMLogDriverJsonlines(
                    // groups logs by day
                    VBO_MEDIA_PATH . '/logs/' . $path . '/' . date('Y-m-d') . '.php',
                    [
                        // auto-delete log files that were updated more than 4 weeks ago
                        'gc_threshold' => $options['gc_threshold'] ?? '-4 weeks',
                    ]
                );
            });
    }
}
