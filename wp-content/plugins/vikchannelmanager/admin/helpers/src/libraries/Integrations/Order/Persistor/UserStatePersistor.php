<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Integrations\Order\Persistor;

defined('ABSPATH') or die('No script kiddies please!');

use E4J\VCM\Integrations\Order\OrderRegistryInterface;
use E4J\VCM\Integrations\Order\OrderRegistryPersistor;
use E4J\VCM\Integrations\Order\Registry\SerializableOrderRegistry;

/**
 * Persists the order registries within the user state (session).
 * 
 * @since 1.9.27
 */
class UserStatePersistor implements OrderRegistryPersistor
{
    /** @var OrderRegistryInterface|null */
    protected ?OrderRegistryInterface $orderRegistry = null;

    /** @var \Joomla\CMS\Application */
    protected $app;

    /**
     * Class constructor.
     * 
     * @param  \Joomla\CMS\Application|null  $app
     */
    public function __construct($app = null)
    {
        $this->app = $app;

        // read serialized blob from user state
        $blob = $this->app->getUserState('vcm.integrations.registry');

        if ($blob) {
            // unserialize blob and obtain instance
            $orderRegistry = @unserialize($blob);

            if ($orderRegistry instanceof OrderRegistryInterface) {
                $this->orderRegistry = $orderRegistry;
            }
        }
    }

    /**
     * @inheritDoc
     */
    public function getRegistry()
    {
        return $this->orderRegistry;
    }

    /**
     * @inheritDoc
     */
    public function setRegistry(?OrderRegistryInterface $orderRegistry)
    {
        $this->orderRegistry = $orderRegistry;

        // serialize provided registry for later use
        $this->app->setUserState(
            'vcm.integrations.registry',
            $this->orderRegistry
                ? serialize(new SerializableOrderRegistry($this->orderRegistry))
                : null
        );
    }
}
