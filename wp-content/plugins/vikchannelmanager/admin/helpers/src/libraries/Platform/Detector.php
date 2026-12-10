<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2022 e4j - Extensionsforjoomla.com. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Platform;

defined('ABSPATH') or die('No script kiddies please!');

/**
 * Detects the platform on which the system is running.
 * 
 * @since 1.8.16
 * @since 1.9.27  Moved from VCMPlatformDetection
 */
final class Detector
{
    /** @var string */
    private static ?string $platform = null;

    /**
     * Tells whether the current platform is WordPress.
     * 
     * @return  bool
     */
    public static function isWordPress()
    {
        return static::getPlatformName() === 'wordpress';
    }

    /**
     * Tells whether the current platform is Joomla.
     * 
     * @return  bool
     */
    public static function isJoomla()
    {
        return static::getPlatformName() === 'joomla';
    }

    /**
     * Returns the platform identifier.
     * 
     * @return  string
     * 
     * @since   1.9.27
     */
    final public static function getPlatformName()
    {
        if (static::$platform === null) {
            static::detect();
        }

        return static::$platform;
    }

    /**
     * Detects the name of the platform on which we are running the software.
     * 
     * @return  void
     */
    private static function detect()
    {
        if (defined('ABSPATH') && function_exists('wp_die')) {
            static::$platform = 'wordpress';
        } else {
            static::$platform = 'joomla';
        }
    }
}
