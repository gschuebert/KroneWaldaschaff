<?php
/** 
 * @package     E4jConnect Trial - Libraries
 * @subpackage  helpers
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2023 E4J s.r.l. All Rights Reserved.
 * @license     http://www.gnu.org/licenses/gpl-2.0.html GNU/GPL
 * @link        https://vikwp.com
 */

namespace E4JConnect\Trial\Helpers;

// No direct access
defined('ABSPATH') or die('No script kiddies please!');

/**
 * Helper class used to inform E4jConnect about the user activity during
 * the whole activation process.
 *
 * @since 1.1
 */
class ActivityTracker
{
    /**
     * Posts the provided log to E4jConnect.
     * The system will be able to pin a log only once the user will have submitted its API Key,
     * otherwise we wouldn't be able to recognize the proper trial account.
     * 
     * @param   string  $log  The message that we want to pin.
     * 
     * @return  bool    True on success, false otherwise.
     */
    public function pin(string $log)
    {
        try
        {
            // obtain the API Key specified by the user, if any
            $apiKey = \E4JConnect\Trial\Activation\ProcessFactory::getChain()->getStep('apikey')->getData()->apikey ?? null;
        }
        catch (\Exception $error)
        {
            // API Key step missing?
            $apiKey = null;
        }

        if (!$apiKey)
        {
            // missing API Key, do not go ahead
            return false;
        }

        // make POST request to E4jConnect
        $response = (new \JHttp)->post(
            // end-point URL
            'https://e4jconnect.com/index.php?option=com_e4jconnect&task=tracklog',
            // POST body
            [
                'apikey' => base64_encode($apiKey),
                'log'    => $log,
            ],
            // POST headers
            [
                // we don't need to verify the certificate of a trusted domain
                'sslverify' => false,
            ]
        );

        // check whether the connection was successul
        return $response->code == 200;
    }
}
