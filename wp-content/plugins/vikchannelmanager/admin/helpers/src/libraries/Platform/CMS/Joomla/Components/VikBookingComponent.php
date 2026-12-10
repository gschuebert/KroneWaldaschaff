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
 * VikBooking component implementation for the Joomla platform.
 * 
 * @since 1.9.27
 */
class VikBookingComponent extends CMSComponent
{
    /**
     * Class constructor.
     */
    final public function __construct()
    {
        parent::__construct('com_vikbooking');
    }

    /**
     * @inheritDoc
     */
    public function boot()
    {
        require_once \JPath::clean(JPATH_ADMINISTRATOR . '/components/com_vikbooking/helpers/src/autoload.php');
    }
}
