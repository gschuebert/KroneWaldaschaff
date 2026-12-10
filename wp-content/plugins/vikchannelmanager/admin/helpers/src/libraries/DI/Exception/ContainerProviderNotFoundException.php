<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\DI\Exception;

defined('ABSPATH') or die('No script kiddies please!');

use E4J\VCM\Psr\Container\NotFoundExceptionInterface;

/**
 * No provider was found in the container.
 * 
 * @since 1.9.27
 */
class ContainerProviderNotFoundException extends \RuntimeException implements NotFoundExceptionInterface
{

}
