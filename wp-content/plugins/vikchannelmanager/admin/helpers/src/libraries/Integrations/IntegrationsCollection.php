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

use E4J\VCM\Collection\Item;
use E4J\VCM\Collection\ItemValidator;
use E4J\VCM\Collection\ItemsCollection;

/**
 * A collection of integrations.
 * 
 * @since 1.9.27
 */
class IntegrationsCollection extends ItemsCollection
{
    use ItemValidator;

    /**
     * The logger interface.
     * 
     * @var \VCMLogInterface
     */
    protected \VCMLogInterface $logger;

    /**
     * Class constructor.
     * 
     * @param  \VCMLogInterface|null $logger
     */
    public function __construct(?\VCMLogInterface $logger = null)
    {
        if (!$logger) {
            // disable logging if not provided
            $logger = new \VCMLogDriverNull;
        }

        $this->logger = $logger;

        // construct collection with an empty list
        parent::__construct([]);
    }

    /**
     * @inheritDoc
     */
    public function add(Item $item)
    {
        $this->assertInstance($item, Integration::class);

        return parent::add($item);
    }

    /**
     * Auto-boots all the supported integrations.
     * 
     * @return  void
     */
    public function boot()
    {
        foreach ($this as $integration) {
            try {
                // try to boot the integration
                $integration->boot();
            } catch (\Throwable $error) {
                // safely catch the error and register a log
                $this->logger->error("An error has occurred while booting **{integration}**.\n> {error}", [
                    'integration' => get_class($integration),
                    'error' => $error->getMessage(),
                ]);
            }
        }
    }
}
