<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2022 e4j - Extensionsforjoomla.com. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Platform\CMS\WordPress;

defined('ABSPATH') or die('No script kiddies please!');

use E4J\VCM\Platform\PageRouter\PageRouterInterface;

/**
 * Implements the page router interface for the WordPress platform.
 * 
 * @since 1.8.11
 * @since 1.9.27  Moved from VCMPlatformOrgWordpressPagerouter
 */
class PageRouter implements PageRouterInterface
{
    /**
     * @inheritDoc
     */
    public function findProperPageId(array $views, $args = null)
    {
        $model = \JModel::getInstance('vikbooking', 'shortcodes', 'admin');

        $lang = null;
        if (is_string($args) && !empty($args))
        {
            // support for previous method signature
            $lang = $args;
        }
        elseif (is_array($args) && !empty($args['lang']))
        {
            $lang = $args['lang'];
            unset($args['lang']);
        }

        $itemid = $model->best($views, $lang);

        if ($itemid)
        {
            return (int) $itemid;
        }

        return 0;
    }
}
