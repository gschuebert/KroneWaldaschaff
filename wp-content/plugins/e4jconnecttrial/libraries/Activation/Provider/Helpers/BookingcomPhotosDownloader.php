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
 * Helper trait used to download the photos from Booking.com.
 * 
 * @since 1.0
 */
trait BookingcomPhotosDownloader
{
    /**
     * Download the photos for the configured hotel ID.
     * 
     * When we obtain a 409 error (Conflict) from E4jConnect, we should ignore this step as the 
     * photos have been already downloaded somewhere else, probably during the backup generation.
     * 
     * @param   string  $apiKey
     * @param   string  $hotelId
     * 
     * @return  void
     */
    public function downloadPhotos(string $apiKey, string $hotelId)
    {
        $listings = [];

        $db = \JFactory::getDbo();

        $query = $db->getQuery(true)
            ->select('*')
            ->from($db->qn('#__vikchannelmanager_roomsxref'))
            ->where($db->qn('idchannel') . ' = ' . (int) \VikChannelManagerConfig::BOOKING);

        $db->setQuery($query);

        // map the listings as [OTA ROOM ID] -> [VBO ROOM ID]
        foreach ($db->loadObjectList() as $listing)
        {
            $listings[$listing->idroomota] = $listing->idroomvb;
        }

        if (!$listings)
        {
            // there are no listings available, save a request
            return;
        }

        $http = new \JHttp;

        // build request headers
        $headers = [
            // we don't need to verify the certificate of a trusted domain
            'sslverify' => false,
            // force timeout to 60 seconds
            'timeout' => 60,
            // login made through API Key
            'Authorization' => 'Bearer ' . base64_encode($apiKey),
        ];

        // take all the photos for the specified hotel ID
        $response = $http->get('https://e4jconnect.com/channelmanager/v2/bookingcom/photos/' . $hotelId . '?scope=trial', $headers);

        if ($response->code != 200)
        {
            if ($response->code == 409)
            {
                // conflict detected, the photos have been already downloaded somewhere else
                return;
            }

            // propagate error otherwise
            throw new \RuntimeException((string) $response->body, (int) $response->code);
        }

        // decode from JSON
        $roomPhotos = json_decode($response->body);

        if (!$roomPhotos)
        {
            // no photos available
            return;
        }

        // iterate all room photos
        foreach ($roomPhotos as $bookingRoomId => $photos)
        {
            if (!isset($listings[$bookingRoomId]))
            {
                // room not mapped in VikChannelManager
                continue;
            }

            $images = [];

            // download at most 10 photos per room
            foreach (array_slice($photos, 0, 10) as $photo)
            {
                // download photo
                $response = $http->get($photo->url);

                if ($response->code != 200 || empty($response->body))
                {
                    // unable to download the photo
                    continue;
                }

                // build destination path
                $path = VBO_SITE_PATH . '/resources/uploads/';

                // save the original photo
                $bytes = \JFile::write($path . $photo->name, $response->body);

                if (!$bytes)
                {
                    // unable to save the photo, ignore
                    continue;
                }

                // create both thumbnail and big versions
                \JFile::copy($path . $photo->name, $path . 'big_' . $photo->name);
                \JFile::copy($path . $photo->name, $path . 'thumb_' . $photo->name);

                $images[] = $photo->name;
            }

            if (!$images)
            {
                // no downloaded images
                continue;
            }

            // update the room within the database
            $update = $db->getQuery(true)
                ->update('#__vikbooking_rooms')
                ->set($db->qn('img') . ' = ' . $db->q(array_shift($images)))
                ->set($db->qn('moreimgs') . ' = ' . $db->q(implode(';;', $images)))
                ->where($db->qn('id') . ' = ' . (int) $listings[$bookingRoomId]);

            $db->setQuery($update);
            $db->execute();
        }
    }
}
