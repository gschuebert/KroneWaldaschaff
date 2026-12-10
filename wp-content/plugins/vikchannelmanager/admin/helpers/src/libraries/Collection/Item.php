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
 * Generic collection item interface.
 *
 * @since 1.9.27
 */
interface Item extends \JsonSerializable
{
    /**
     * Returns the value for the specified property.
     * 
     * @param   string  $name     The property name.
     * @param   mixed   $default  The default value, in case the property is not set (NULL or empty string).
     * 
     * @return  mixed   The property value, or the default one.
     */
	public function getProperty(string $name, $default = null);
}
