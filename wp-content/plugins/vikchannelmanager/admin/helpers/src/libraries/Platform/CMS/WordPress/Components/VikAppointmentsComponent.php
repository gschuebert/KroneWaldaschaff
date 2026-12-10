<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2022 e4j - Extensionsforjoomla.com. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Platform\CMS\WordPress\Components;

defined('ABSPATH') or die('No script kiddies please!');

/**
 * VikAppointments component implementation for the WordPress platform.
 * 
 * @since 1.9.27
 */
class VikAppointmentsComponent extends CMSComponent
{
    /**
     * Class constructor.
     */
    final public function __construct()
    {
        parent::__construct('vikappointments');
    }

    /**
     * @inheritDoc
     */
    public function boot()
    {
        require_once \JPath::clean(WP_PLUGIN_DIR . '/vikappointments/site/helpers/libraries/autoload.php');
    }
}
