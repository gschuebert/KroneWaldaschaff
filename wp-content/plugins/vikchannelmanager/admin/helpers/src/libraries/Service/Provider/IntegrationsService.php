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
use E4J\VCM\Collection\Providers\ArrayProvider;
use E4J\VCM\Integrations\IntegrationsCollection;
use E4J\VCM\Integrations\Order\ExtraServicesManager;
use E4J\VCM\Integrations\Order\OrderRegistryInterface;
use E4J\VCM\Integrations\Order\OrderRegistryPersistor;
use E4J\VCM\Integrations\Order\Persistor\UserStatePersistor;
use E4J\VCM\Integrations\Order\Registry\CustomerOrderDetector;
use E4J\VCM\Integrations\Order\ServicesManager\DatabaseExtraServices;

/**
 * Dependency-injection provider for the Integrations service setup.
 *
 * @since 1.10
 */
class IntegrationsService implements ServiceProviderInterface
{
    /**
     * @inheritDoc
     */
    public function register(Container $container)
    {
        $container->alias('vikchannelmanager.integrations', IntegrationsCollection::class)
            ->set(IntegrationsCollection::class, function(array $options = []) use ($container) {
                $logger = $options['logger'] ?? null;

                if (!$logger instanceof \VCMLogInterface) {
                    /** @var \VCMLogInterface */
                    $logger = $container->get('vikchannelmanager.logger', [
                        'scope' => 'integrations.auto-boot',
                    ]);
                }

                /** @var E4J\VCM\Platform\Component\ComponentFactory */
                $componentFactory = \VCMFactory::getPlatform()->getComponentFactory();

                // always auto-boot VikBooking component
                $componentFactory->create('vikbooking')->boot();

                // construct new records collection
                $integrations = new IntegrationsCollection($logger);

                // register VikAppointments integration
                $integrations->add(new \E4J\VCM\Integrations\Extensions\VikAppointments\Integration(
                    $componentFactory->create('vikappointments')
                ));

                // register VikBooking integration
                $integrations->add(new \E4J\VCM\Integrations\Extensions\VikBooking\Integration(
                    $componentFactory->create('vikbooking')
                ));

                // register VikRestaurants integration
                $integrations->add(new \E4J\VCM\Integrations\Extensions\VikRestaurants\Integration(
                    $componentFactory->create('vikrestaurants')
                ));

                return $integrations;
            })->share(true);

        $container->set(OrderRegistryPersistor::class, function() {
            $persistor = new UserStatePersistor(\JFactory::getApplication());

            if (!$persistor->getRegistry()) {
                // auto-configure default registry
                $persistor->setRegistry(new CustomerOrderDetector(\JFactory::getDbo()));
            }

            return $persistor;
        })->share(true);

        $container->set(ExtraServicesManager::class, function(?OrderRegistryInterface $order = null) use ($container) {
            if (!$order) {
                /** @var OrderRegistryInterface|null */
                $order = $container->get(OrderRegistryPersistor::class)->getRegistry();
            }

            if (!$order) {
                throw new \UnexpectedValueException('Order registry cannot be NULL.', 400);
            }

            return new DatabaseExtraServices(
                $order,
                $container->get('vikchannelmanager.rms.taxrates'),
                \JFactory::getDbo()
            );
        });
    }
}
