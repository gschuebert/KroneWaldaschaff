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

use E4J\VCM\RMS\TaxRates\TaxRatesCollection;
use E4J\VCM\RMS\TaxRates\TaxRatesStaticCache;
use E4J\VCM\RMS\TaxRates\Storage\Providers\TaxRatesDatabaseProvider;

/**
 * Dependency-injection provider for the RMS service setup.
 *
 * @since 1.9.27
 */
class RMSService implements ServiceProviderInterface
{
    /**
     * @inheritDoc
     */
    public function register(Container $container)
    {
        $container->alias('vikchannelmanager.rms.taxrates', TaxRatesCollection::class)
            ->set(TaxRatesCollection::class, function(array $options = []) {
                // use provided database, otherwise use global one
                $db = $options['db'] ?? \JFactory::getDbo();
                unset($options['db']);

                // create provider to load the records from the database
                $provider = new TaxRatesDatabaseProvider($db, $options);

                // construct new records collection with preferred provider
                return new TaxRatesCollection($provider);
            });
    }
}
