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

use E4J\VCM\Platform\Component\ComponentAware;

/**
 * Generic component implementation for the Joomla platform.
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
        // trim initial "com_" prefix, if specified
        $name = strtolower(preg_replace("/^com_/", '', $this->getName()));

        // safely re-add "com_" prefix to the component name
        return \JComponentHelper::isEnabled('com_' . $name);
    }

    /**
     * @inheritDoc
     */
    public function boot()
    {
        // do nothing
    }
}
