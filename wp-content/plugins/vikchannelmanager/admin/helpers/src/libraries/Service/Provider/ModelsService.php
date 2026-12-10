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
use E4J\VCM\RMS\Snapshots\SnapshotModel;

/**
 * Dependency-injection provider for the models service setup.
 *
 * @since 1.9.27
 */
class ModelsService implements ServiceProviderInterface
{
    /**
     * @inheritDoc
     */
    public function register(Container $container)
    {
        $container->set('vikchannelmanager.models.bookings.relations', function(array $options = []) {
            return new \E4J\VCM\Integrations\Order\Models\BookingRelationModel($options);
        })->share(true);
    }
}
