<?php
/** 
 * @package     E4jConnect Trial - Libraries
 * @subpackage  activation
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2023 E4J s.r.l. All Rights Reserved.
 * @license     http://www.gnu.org/licenses/gpl-2.0.html GNU/GPL
 * @link        https://vikwp.com
 */

namespace E4JConnect\Trial\Activation\Provider\Channels;

// No direct access
defined('ABSPATH') or die('No script kiddies please!');

use E4JConnect\Trial\Activation\Provider\ProviderInterface;

/**
 * Authenticates via Booking.com.
 * 
 * @since 1.0
 */
class BookingcomProvider implements ProviderInterface
{
    // declare helper for the complete process
    use \E4JConnect\Trial\Activation\Provider\Helpers\BookingcomSynchronizer;
    use \E4JConnect\Trial\Activation\Provider\Helpers\BookingcomPhotosDownloader;

    /**
     * The connection data, including the API Key.
     * 
     * @var object 
     */
    protected $data;

    /**
     * Class constructor.
     * 
     * @param  object  $data  The connection data.
     */
    public function __construct($data)
    {
        $this->data = $data;
    }

    /**
     * @inheritDoc
     */
    public function getIconBadge()
    {
        // return 'fab fa-bootstrap';
        return 'fa-e4j fa-booking';
    }

    /**
     * @inheritDoc
     */
    public function isConnected()
    {
        // fetch the Booking.com authentication data, if any
        $settings = \VBOFactory::getConfig()->getArray('e4jconnect_trial_bookingcom_settings', []);

        // check whether the Hotel ID has been specified and the connection has been 
        // marked as authorized
        return !empty($settings['hotel_id']) && !empty($settings['authorized']);
    }

    /**
     * @inheritDoc
     */
    public function connect(array $args)
    {
        // fetch the Booking.com authentication data, if any
        $settings = \VBOFactory::getConfig()->getArray('e4jconnect_trial_bookingcom_settings', []);

        // check whether the settings already specified the hotel ID
        if (empty($settings['hotel_id']))
        {
            // nope use the hotel ID specified in request
            if (!preg_match("/^([1-9][0-9]{3,}\s*(,|\R|$)\s*)+$/", (string) ($args['hotel_id'] ?? '')))
            {
                throw new \InvalidArgumentException(__('Missing or invalid Hotel ID.', 'e4jconnecttrial'), 400);
            }

            // extract all the IDs from the received chunks
            $args['hotel_id'] = preg_split("/[^0-9]+/", $args['hotel_id']);
            // get rid of duplicates
            $args['hotel_id'] = array_values(array_unique(array_filter($args['hotel_id'])));

            // Save the hotel IDs within the configuration as an array.
            // This value cannot be updated after the first assignment.
            $settings['hotel_id'] = $args['hotel_id'];

            // update the configuration
            \VBOFactory::getConfig()->set('e4jconnect_trial_bookingcom_settings', $settings);

            // do not proceed with the request because the user just started the
            // authentication process and cannot have already completed it
            return $this;
        }

        $apiKey = $this->data->apikey ?? '';

        // build request headers
        $headers = [
            // we don't need to verify the certificate of a trusted domain
            'sslverify' => false,
            // force timeout to 60 seconds
            'timeout' => 60,
            // login made through API Key
            'Authorization' => 'Bearer ' . base64_encode($apiKey),
        ];

        // connect to the E4J Connect servers to download the next chunk of the backup
        $response = (new \JHttp)->post('https://e4jconnect.com/channelmanager/v2/trial/backup/bookingcom/activate', [
            'apikey'    => $apiKey,
            'hotel_id'  => $settings['hotel_id'],
            'notifyurl' => \JUri::root(),
            'timezone'  => \JFactory::getApplication()->get('offset', 'UTC'),
        ], $headers);

        // 412 response (Pre-condition Failed) means that the user didn't complete the connection process
        if ($response->code == 412)
        {
            // repeat check again in 10 seconds
            return $this;
        }

        if ($response->code != 200)
        {
            $error = $response->body;

            // 406 response (Not Acceptable) means that we are trying to access the details of an already connected property
            if ($response->code == 406)
            {
                // translate error message
                $error = __('The connection status for the given Hotel ID must be Pending. The selected property is already connected to the E4jConnect provider.', 'e4jconnecttrial');

                // register the error for later use
                $settings['error'] = $error;
                \VBOFactory::getConfig()->set('e4jconnect_trial_bookingcom_settings', $settings);
            }

            // an error has occurred, abort
            throw new \RuntimeException($error, $response->code);
        }

        // authorization completed, backup started
        $settings['authorized'] = true;

        // update the configuration
        \VBOFactory::getConfig()->set('e4jconnect_trial_bookingcom_settings', $settings);

        /**
         * Track the Booking.com authentication on the user activity.
         * 
         * @since 1.1
         */
        (new \E4JConnect\Trial\Helpers\ActivityTracker)->pin('The user completed the authentication with Booking.com.');

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function logout()
    {
        // remove the authentication data from the configuration
        \VBOFactory::getConfig()->set('e4jconnect_trial_bookingcom_settings', '');

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function render(array $data)
    {
        // fetch the Booking.com authentication data, if any
        $settings = \VBOFactory::getConfig()->getArray('e4jconnect_trial_bookingcom_settings', []);

        // inject hotel ID within the layout display data
        $data['hotel_id'] = (array) ($settings['hotel_id'] ?? null);
        // inject last faced error, if any
        $data['error'] = $settings['error'] ?? '';

        return \JLayoutHelper::render('steps.providerconnection.bookingcom', $data);
    }

    /**
     * @inheritDoc
     */
    public function onComplete()
    {
        // fetch the Booking.com authentication data, if any
        $settings = \VBOFactory::getConfig()->getArray('e4jconnect_trial_bookingcom_settings', []);

        // prepare request data
        $apiKey   = $this->data->apikey ?? '';
        $hotelIds = $settings['hotel_id'] ?? [];

        try
        {
            /**
             * Perform an auto-bulk to keep calendar and rates up to date.
             * 
             * @see \E4JConnect\Trial\Activation\Provider\Helpers\BookingcomSynchronizer
             */
            $this->autoBulk($apiKey);
        }
        catch (\Exception $error)
        {
            // raise an error message in case of error
            \E4JConnect\Trial\WordPress\System\MessagesQueue::getInstance()->error($error->getMessage());
        }

        foreach ((array) $hotelIds as $hotelId)
        {
            try
            {
                /**
                 * Booking.com allows the photos download only once the connection has been approved.
                 * 
                 * @see \E4JConnect\Trial\Activation\Provider\Helpers\BookingcomPhotosDownloader
                 */
                $this->downloadPhotos($apiKey, $hotelId);
            }
            catch (\Exception $error)
            {
                // raise an error message in case of error
                \E4JConnect\Trial\WordPress\System\MessagesQueue::getInstance()->warning($error->getMessage());
            }
        }
    }
}
