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

/**
 * Interface for integrations with third-party components.
 * 
 * @since 1.9.27
 */
interface Integration extends Item
{
    /**
     * Auto-boots the dependencies and hooks required to implement the integration.
     * 
     * @return  bool
     */
    public function boot();
}
