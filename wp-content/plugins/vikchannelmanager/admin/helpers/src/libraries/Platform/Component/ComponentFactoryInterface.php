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
 * Declares all the component factory methods that may differ between every supported platform.
 * 
 * @since 1.9.27
 */
interface ComponentFactoryInterface
{
    /**
     * Returns the instance of the active component.
     * 
     * @return  ComponentInterface
     * 
     * @throws  \Exception
     */
    public function getActive();

    /**
     * Creates a new platform component according to the specified name.
     * 
     * @param   string  $name  The component identifier.
     * 
     * @return  ComponentInterface
     * 
     * @throws  \Exception
     */
    public function create(string $name);
}
