<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2022 e4j - Extensionsforjoomla.com. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Platform\CMS\Joomla\Components;

defined('ABSPATH') or die('No script kiddies please!');

/**
 * VikRestaurants component implementation for the Joomla platform.
 * 
 * @since 1.9.27
 */
class VikRestaurantsComponent extends CMSComponent
{
    /**
     * Class constructor.
     */
    final public function __construct()
    {
        parent::__construct('com_vikrestaurants');
    }

    /**
     * @inheritDoc
     */
    public function boot()
    {
        require_once \JPath::clean(JPATH_SITE . '/components/com_vikrestaurants/helpers/src/autoload.php');
    }
}
