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

use E4J\VCM\Platform\Component\ComponentFactoryInterface;

/**
 * Implements the component factory interface for the WordPress platform.
 * 
 * @since 1.9.27
 */
class ComponentFactory implements ComponentFactoryInterface
{
    /**
     * @inheritDoc
     */
    public function getActive()
    {
        // get component according to the current option
        return $this->create(\JFactory::getApplication()->input->get('option', ''));
    }

    /**
     * @inheritDoc
     */
    public function create(string $name)
    {
        $name = preg_replace("/^com_/i", '', $name);

        switch (strtolower($name))
        {
            case 'vikappointments':
                return new Components\VikAppointmentsComponent;
                
            case 'vikbooking':
                return new Components\VikBookingComponent;
                
            case 'vikrestaurants':
                return new Components\VikRestaurantsComponent;
        }

        // component not supported, use a null pointer
        return new Components\CMSComponent($name);
    }
}
