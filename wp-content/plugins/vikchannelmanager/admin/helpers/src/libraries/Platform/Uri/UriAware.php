<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2022 e4j - Extensionsforjoomla.com. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Platform\Uri;

defined('ABSPATH') or die('No script kiddies please!');

/**
 * Adapter used to implement URI commons methods between the platform interfaces.
 * 
 * @since 1.8.11
 * @since 1.9.27  Moved from VCMPlatformUriAware
 */
abstract class UriAware implements UriInterface
{
    /**
     * @inheritDoc
     */
    public function getUrlFromPath($path, bool $relative = false)
    {
        // get platform base path
        $base = $this->getAbsolutePath();

        if (strpos($path, $base) !== 0)
        {
            // The path doesn't start with the base path of the site...
            // Probably the path cannot be reached via URL.
            return null;
        }

        // remove initial path
        $path = str_replace($base, '', $path);
        // remove initial directory separator
        $path = preg_replace("/^[\/\\\\]/", '', $path);

        if (DIRECTORY_SEPARATOR === '\\')
        {
            // replace Windows DS
            $path = preg_replace("[\\\\]", '/', $path);
        }

        if ($relative)
        {
            return $path;
        }

        // rebuild URL
        return \JUri::root() . $path;
    }

    /**
     * Returns the platform base path.
     *
     * @return  string
     */
    abstract protected function getAbsolutePath();
}
