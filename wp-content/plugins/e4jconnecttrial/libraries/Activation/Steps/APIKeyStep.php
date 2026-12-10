<?php
/** 
 * @package     E4jConnect Trial - Libraries
 * @subpackage  activation
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2023 E4J s.r.l. All Rights Reserved.
 * @license     http://www.gnu.org/licenses/gpl-2.0.html GNU/GPL
 * @link        https://vikwp.com
 */

namespace E4JConnect\Trial\Activation\Steps;

// No direct access
defined('ABSPATH') or die('No script kiddies please!');

use E4JConnect\Trial\Activation\ProcessStepAware;

/**
 * This step is used to validate the API key and obtain the channel that will be
 * used to complete the TRIAL activation.
 * 
 * @since 1.0
 */
class APIKeyStep extends ProcessStepAware
{
    /**
     * Class constructor.
     */
    public function __construct()
    {
        /**
         * Apply filters to manipulate the post data and the headers at runtime.
         * Needed to inform the receiver that the license need to be validated
         * in a slightly different way (via e4jConnect).
         * 
         * It is mandatory to keep this filter active to let the user continue
         * receiving future updates, as the booking engine will be probably
         * purchased outside VikWP.
         *
         * @param  array  $data      The post data array.
         * @param  array  &$headers  An associative array of HTTP directives.
         * @param  string $action    The name of the action to manipulate.
         */
        add_filter('vikbooking_license_before_post', function($post, &$headers, $action)
        {
            // check whether we are validating an e4jConnect API Key
            if (!strcasecmp($post['key'] ?? '', $this->getData()->apikey))
            {
                // extend headers
                $headers['X-VIKAPI-VALIDATION']      = 'e4jconnect.trial';
                $headers['X-E4JCONNECT-TRIAL-EMAIL'] = $this->getData()->email;
            }

            return $post;
        }, 10, 3);
    }

    /**
     * @inheritDoc
     */
    public function getIcon()
    {
        return '<i class="' . htmlspecialchars(\VikBookingIcons::i('key')) . '"></i>';
    }

    /**
     * @inheritDoc
     */
    public function getName()
    {
        return __('API Key', 'e4jconnecttrial');
    }

    /**
     * @inheritDoc
     */
    public function getDescription()
    {
        return __('Upon requesting the activation of the Trial period you must have received your activation key. Enter it here along with your e-mail address.', 'e4jconnecttrial');
    }

    /**
     * @inheritDoc
     */
    public function getHelp()
    {
        return __('<p>Your API key and email address are required to start the Trial activation process. Make sure to use the same email address as the one provided to obtain the API key.</p>', 'e4jconnecttrial');
    }

    /**
     * @inheritDoc
     */
    public function getSummary()
    {
        $data = $this->getData();

        // no summary needed for this task
        return $data->apikey . ' / ' . $data->email;
    }

    /**
     * @inheritDoc
     */
    public function isCompleted()
    {
        // fetch data
        $data = $this->getData();

        // make sure the API key, the e-mail address and the channels have been saved
        // within the configuration of the plugin
        return $data->apikey && $data->email && $data->channels;
    }

    /**
     * @inheritDoc
     */
    public function process(array $args = [])
    {
        if (empty($args['apikey']) || empty($args['email']))
        {
            throw new \InvalidArgumentException(__('Missing required fields.', 'e4jconnecttrial'), 400);
        }

        // init HTTP transport
        $http = new \JHttp;

        // validation endpoint
        $url = 'https://e4jconnect.com/index.php?option=com_e4jconnect&task=trial.validate';

        // build post data
        $data = [
            'apikey' => $args['apikey'],
            'email'  => $args['email'],
            'domain' => \JUri::root(),
            'ip'     => \JFactory::getApplication()->input->server->getString('REMOTE_ADDR', '127.0.0.1'),
        ];

        // build request headers
        $headers = [
            'sslverify' => false,
        ];

        // start the request
        $response = $http->post($url, $data, $headers);

        if ($response->code != 200)
        {
            // an error has occurred, propagate it
            throw new \RuntimeException($response->body, $response->code);
        }

        // decode response body
        $body = json_decode($response->body);

        if ($body === null)
        {
            // the received response is invalid, the server might not respond properly
            throw new \UnexpectedValueException(__('Invalid response received.', 'e4jconnecttrial'), 500);
        }

        // activate channels
        $channels = [];

        foreach ($body->channels as $channel)
        {
            if ($channel->validthru < time())
            {
                // skip channel in case it is expired
                continue;
            }

            // register channel details
            $channels[$channel->uniquekey] = $channel->product;
        }

        if (!$channels)
        {
            // no valid channels
            throw new \DomainException(__('This subscription is not eligible for the trial activation', 'e4jconnecttrial'), 406);
        }

        // access configuration
        $config = \VBOFactory::getConfig();

        // register API Key and email
        $config->set('e4jconnect_trial_apikey', $args['apikey']);
        $config->set('e4jconnect_trial_email', $args['email']);

        // register channels
        $config->set('e4jconnect_trial_channels', $channels);

        /**
         * Track the completion of this step on the user activity.
         * 
         * @since 1.1
         */
        (new \E4JConnect\Trial\Helpers\ActivityTracker)->pin('The user registered the API Key on ' . \JUri::root() . '.');

        return true;
    }

    /**
     * @inheritDoc
     */
    public function undo()
    {
        // clear only the registered channels, so that the form will auto-fill the API Key and e-mail
        \VBOFactory::getConfig()->set('e4jconnect_trial_channels', '');
    }

    /**
     * Returns the details fetched after completing this step.
     * 
     * @return  object
     */
    public function getData()
    {
        // access configuration
        $config = \VBOFactory::getConfig();

        // recover saved data
        $data = new \stdClass;
        $data->apikey   = $config->get('e4jconnect_trial_apikey', '');
        $data->email    = $config->get('e4jconnect_trial_email', '');
        $data->channels = $config->getArray('e4jconnect_trial_channels', []);

        return $data;
    }
}
