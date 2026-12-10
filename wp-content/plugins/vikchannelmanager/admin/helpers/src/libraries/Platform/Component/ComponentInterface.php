<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2022 e4j - Extensionsforjoomla.com. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\Platform\Component;

defined('ABSPATH') or die('No script kiddies please!');

/**
 * Platform component wrapper interface.
 * 
 * @since 1.9.27
 */
interface ComponentInterface
{
    /**
     * Returns the component name.
     * 
     * @return  string
     */
    public function getName();

    /**
     * Checks whether this component matches the specified one.
     * 
     * @param   string  $name  The name to match.
     * 
     * @return  bool    True if equals, false otherwise.
     */
    public function is(string $name);

    /**
     * Checks whether this component exists and is enabled.
     * 
     * @return  bool  True if enabled, false otherwise.
     */
    public function isEnabled();

    /**
     * Boots the component by auto-loading all the required dependencies.
     * 
     * @return  void
     */
    public function boot();
}
