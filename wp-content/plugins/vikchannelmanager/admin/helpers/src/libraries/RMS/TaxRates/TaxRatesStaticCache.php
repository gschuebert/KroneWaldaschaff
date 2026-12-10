<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\RMS\TaxRates;

defined('ABSPATH') or die('No script kiddies please!');

use E4J\VCM\Collection\DatasetCacheProvider;
use E4J\VCM\Collection\DatasetCacheTrait;

/**
 * Stores the tax rates into a static cache.
 * 
 * @since 1.9.27
 */
class TaxRatesStaticCache extends DatasetCacheProvider
{
    use DatasetCacheTrait;
}
