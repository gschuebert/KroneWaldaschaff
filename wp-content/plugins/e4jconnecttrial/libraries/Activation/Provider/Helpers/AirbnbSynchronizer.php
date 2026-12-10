<?php
/** 
 * @package     E4jConnect Trial - Libraries
 * @subpackage  activation
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2023 E4J s.r.l. All Rights Reserved.
 * @license     http://www.gnu.org/licenses/gpl-2.0.html GNU/GPL
 * @link        https://vikwp.com
 */

namespace E4JConnect\Trial\Activation\Provider\Helpers;

// No direct access
defined('ABSPATH') or die('No script kiddies please!');

/**
 * Helper trait used to transmit the listings mapping information to Airbnb in order to allow
 * third-party plugins to perform this request not only after completing the rooms mapping
 * procedure from the back-end.
 * 
 * @since 1.0
 */
trait AirbnbSynchronizer
{
    /**
     * Transmits the listings mapping information to Airbnb.
     * 
     * @return  bool  True in case something was transmitted, false otherwise.
     *                In case of no listings available (very improbable), the method
     *                returns true anyway.
     * 
     * @throws  \Exception
     */
    public function transmitListings()
    {
        $listings = [];

        $db = \JFactory::getDbo();

        $query = $db->getQuery(true)
            ->select('*')
            ->from($db->qn('#__vikchannelmanager_roomsxref'))
            ->where($db->qn('idchannel') . ' = ' . (int) \VikChannelManagerConfig::AIRBNBAPI);

        $db->setQuery($query);

        // map the listings as [OTA ROOM ID] -> [OTA ROOM NAME]
        foreach ($db->loadObjectList() as $listing)
        {
            $listings[$listing->idroomota] = $listing->otaroomname;
        }

        if (!$listings)
        {
            // there are no listings available
            return true;
        }

        if (E4JCONNECTTRIAL_DEBUG)
        {
            // do not launch the listings mapping if we are in debug mode (423 means locked)
            throw new \BadMethodCallException('Airbnb listings mapping was not launched because of the enabled DEBUG mode.', 423);
        }

        // attempt to transmit the listings information
        return \VikChannelManager::transmitListingsMapping(
            \VikChannelManager::getChannel(\VikChannelManagerConfig::AIRBNBAPI),
            $listings
        );
    }
}
