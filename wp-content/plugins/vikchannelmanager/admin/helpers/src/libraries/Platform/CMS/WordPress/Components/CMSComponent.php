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

use E4J\VCM\Platform\Component\ComponentAware;

/**
 * Generic component implementation for the WordPress platform.
 * 
 * @since 1.9.27
 */
class CMSComponent extends ComponentAware
{
    /**
     * @inheritDoc
     */
    public function isEnabled()
    {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';

        // make sure the plugin is active
        return is_plugin_active($this->getName() . '/' . $this->getName() . '.php');
    }

    /**
     * @inheritDoc
     */
    public function boot()
    {
        // do nothing
    }
}
