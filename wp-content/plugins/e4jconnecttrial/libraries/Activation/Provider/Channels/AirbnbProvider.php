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
 * Authenticates via Airbnb.
 * 
 * @since 1.0
 */
class AirbnbProvider implements ProviderInterface
{
    // declare helper for the complete process
    use \E4JConnect\Trial\Activation\Provider\Helpers\AirbnbSynchronizer;

    /**
     * @inheritDoc
     */
    public function getIconBadge()
    {
        return 'fab fa-airbnb';
    }

    /**
     * @inheritDoc
     */
    public function isConnected()
    {
        // fetch the Airbnb authentication data, if any
        $settings = \VBOFactory::getConfig()->getArray('e4jconnect_trial_airbnb_settings', []);

        // make sure both the user ID and the refresh token have been saved
        return !empty($settings['user_id']) && !empty($settings['refresh_token']);
    }

    /**
     * @inheritDoc
     */
    public function connect(array $args)
    {
        // save the provided arguments within the configuration
        \VBOFactory::getConfig()->set('e4jconnect_trial_airbnb_settings', $args);

        /**
         * Track the Airbnb authentication on the user activity.
         * 
         * @since 1.1
         */
        (new \E4JConnect\Trial\Helpers\ActivityTracker)->pin('The user completed the authentication with Airbnb.');

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function logout()
    {
        // remove the authentication data from the configuration
        \VBOFactory::getConfig()->set('e4jconnect_trial_airbnb_settings', '');

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function render(array $data)
    {
        $data['clientid'] = '3idtbv74127qu7wf8uooiwwvj';
        $data['state']    = base64_encode(
            implode(';', [
                $data['apikey'] ?? '',
                \JUri::root(),
                'wp',
                \JFactory::getApplication()->get('offset', 'UTC'),
                1,
            ])
        );

        return \JLayoutHelper::render('steps.providerconnection.airbnb', $data);
    }

    /**
     * @inheritDoc
     */
    public function onComplete()
    {
        $transmitted = false;

        try
        {
            /**
             * Transmit the listings information
             * 
             * @see \E4JConnect\Trial\Activation\Provider\Helpers\AirbnbSynchronizer
             */
            $transmitted = $this->transmitListings();
        }
        catch (\Exception $error)
        {
            // raise an error message in case of error
            \E4JConnect\Trial\WordPress\System\MessagesQueue::getInstance()->error($error->getMessage());
        }

        if (!$transmitted)
        {
            // raise a generic warning message
            \E4JConnect\Trial\WordPress\System\MessagesQueue::getInstance()->warning(
                __('Could not transmit the Airbnb listings information. Please synchronize them manually with VikChannelManager.', 'e4jconnecttrial')
            );
        }
    }
}
