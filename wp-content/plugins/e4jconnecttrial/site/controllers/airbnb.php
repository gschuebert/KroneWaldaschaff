<?php
/** 
 * @package     E4jConnect Trial - Site
 * @subpackage  controllers
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2023 E4J s.r.l. All Rights Reserved.
 * @license     http://www.gnu.org/licenses/gpl-2.0.html GNU/GPL
 * @link        https://vikwp.com
 */

// No direct access
defined('ABSPATH') or die('No script kiddies please!');

/**
 * Airbnb authentication controller.
 * 
 * @since 1.0
 */
class E4jConnectTrialControllerAirbnb extends JControllerAdmin
{
    /**
     * Processes the current step.
     * 
     * @return  void
     */
    public function authenticate()
    {
        $app = JFactory::getApplication();

        try
        {
            /** @var E4JConnect\Trial\Activation\ProcessChain */
            $chain = E4JConnect\Trial\Activation\ProcessFactory::getChain();

            /** @var E4JConnect\Trial\Activation\ProcessStep */
            $apiKeyStep = $chain->getStep('apikey');

            // fetch registered API Key
            $apiKey = $apiKeyStep->getData()->apikey;

            if (!$apiKey)
            {
                // method called too early
                throw new RuntimeException('API Key not registered yet', 401);
            }

            // get validation token
            $token = $app->input->getString('e4jauth', '');

            if (!$token || strcasecmp($token, md5($apiKey)))
            {
                // the signature does not match (possible hack attempt?)
                throw new RuntimeException('Invalid hash', 403);
            }

            // obtain provider settings
            $settings = $app->input->get('settings', [], 'array');

            if (!$settings)
            {
                // missing auth data
                throw new RuntimeException('Missing authentication data', 400);
            }

            // manually process the provider connection step here
            $chain->getStep('providerconnection')->process($settings);
        }
        catch (Exception $e)
        {
            // an error as occurred, propagate it safely to the caller
            VBOHttpDocument::getInstance($app)->close($e->getCode() ?: 500, $e->getMessage());
        }

        // close without output
        $app->close();
    }
}
