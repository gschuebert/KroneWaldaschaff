<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Collection;

defined('ABSPATH') or die('No script kiddies please!');

/**
 * @inheritDoc
 * 
 * @since 1.9.27
 */
class ProviderCollection extends ItemsCollection
{
    /**
     * Class constructor.
     * 
     * @param  DatasetProvider  $provider  The provider used to inject the objects.
     */
    public function __construct(DatasetProvider $provider)
    {
        parent::__construct($provider->getData());
    }
}
