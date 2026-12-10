<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Integrations;

defined('ABSPATH') or die('No script kiddies please!');

use E4J\VCM\Collection\ItemAware;
use E4J\VCM\Platform\Component\ComponentInterface;

/**
 * Abstract integration wrapper for platform components.
 * 
 * @since 1.9.27
 */
abstract class ComponentIntegration extends ItemAware implements Integration
{
    /**
     * The platform component instance related to this integration.
     * 
     * @var ComponentInterface
     */
    protected ComponentInterface $component;

    /**
     * A list of sub-integrations.
     * 
     * @var IntegrationAddon[]
     */
    private array $addons = [];

    /**
     * Class constructor.
     * 
     * @param  ComponentInterface  $component
     */
    public function __construct(ComponentInterface $component)
    {
        $this->component = $component;
    }

    /**
     * @inheritDoc
     */
    final public function boot()
    {
        // make sure the component is enabled
        if (!$this->component->isEnabled()) {
            return;
        }

        // require the component dependencies first
        $this->component->boot();
        // boot the integration then
        $this->onBoot();

        // iterate registered addons
        foreach ($this->addons as $addon) {
            if ($addon->isEnabled()) {
                
                // create a custom logger for the current addon
                $this->createLoggerFor($addon);

                // in case the addon is enabled, implement it
                $addon->implement();
            }
        }
    }

    /**
     * Registers an integration add-on for later use.
     * 
     * @param   IntegrationAddon  $addon
     * 
     * @return  static
     */
    protected function registerAddon(IntegrationAddon $addon)
    {
        $this->addons[] = $addon;

        return $this;
    }

    /**
     * Creates a custom logger for the provided addon.
     * 
     * @param   IntegrationAddon  $addon
     * 
     * @return  void
     */
    protected function createLoggerFor(IntegrationAddon $addon)
    {
        if (!$addon instanceof \VCMLogAwareInterface) {
            return;
        }

        $addon->setLogger(
            \VCMFactory::getContainer()->get('vikchannelmanager.logger', [
                'scope' => 'integrations.' . $addon->getId(),
                'gc_threshold' => '-2 days',
            ])
        );
    }

    /**
     * Safe-launch after booting the component dependencies.
     * 
     * @return  void
     */
    abstract protected function onBoot();
}
