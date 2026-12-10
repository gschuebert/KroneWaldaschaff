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

\VikBookingLoader::import('update.license');

/**
 * This step is used to upgrade the VikBooking plugin to the PRO version,
 * only if not available yet.
 * 
 * @since 1.0
 */
class VBOUpgradeStep extends ProcessStepAware
{
    /** @var APIKeyStep */
    protected $apiKeyStep;

    /**
     * Class constructor.
     * 
     * @param  APIKeyStep  $apiKeyStep  Used to easily access any API Key-related information.
     */
    public function __construct(APIKeyStep $apiKeyStep)
    {
        $this->apiKeyStep = $apiKeyStep;

        /**
         * Fires every time the update to the PRO version of VikBooking is completed.
         * 
         * We should take advantage of this action to manipulate the code of VikBooking
         * to force a dependency with the trial plugin, so that we can automatically
         * revert the PRO version to the FREE one once the trial expires.
         * 
         * @param  string  $key  The license key used to obtain the PRO version.
         */
        add_action('vikbooking_license_after_complete', function($key) use ($apiKeyStep)
        {
            // make sure the key used is equal to the API key obtained while subscribing
            // to the trial activation process
            if (strcasecmp($apiKeyStep->getData()->apikey ?? '', (string) $key))
            {
                // nope, different key
                return;
            }            

            // forces VikBooking to invoke VBOUpgradeStep::checkIntegrity() every time the controller is dispatched
            // and even if the trial plugin has been disabled (a fatal error will be thrown in this case)
            file_put_contents(
                // /wp-content/plugins/vikbooking/libraries/lite/manager.php
                \JPath::clean(VIKBOOKING_BASE . '/libraries/lite/manager.php'),
                // write the code to check the integrity of the system
                "\nadd_action('vikbooking_before_dispatch', function() {\n\tif (!class_exists('E4JConnect\\Trial\\Activation\\ProcessFactory'))\n\t\twp_die(strrev('!evitca eb tsum nigulp >gnorts/<lairT tcennoCj4E>gnorts< ehT'));\n\tE4JConnect\\Trial\\Activation\\ProcessFactory::getChain()->getStep('vboupgrade')->checkIntegrity();\n});\n",
                // append without replacing the existing code
                FILE_APPEND
            );
        });

        /**
         * Fires whenever VikChannelManager needs to refresh the expiration details.
         * 
         * We use this action to check whether the subscription has been renewed or not.
         * 
         * @param  array  $expiration  The expiration details.
         */
        add_action('vikchannelmanager_update_expiration_details', function($expiration)
        {
            if (!isset($expiration['ymd']))
            {
                // invalid argument received
                return;
            }

            // get new expiration date
            $newExpDate = strtotime($expiration['ymd']);
            // get trial expiration date
            $currentExpDate = \VBOFactory::getConfig()->getUint('e4jconnect_trial_expdate');

            // make sure the new expiration date is higher than the current expiration
            // registered during the trial activation
            if ($newExpDate && $currentExpDate && $newExpDate > $currentExpDate)
            {
                // flag as subscription renewed
                \VBOFactory::getConfig()->set('e4jconnect_trial_renewed', 1);
            }
        });
    }

    /**
     * @inheritDoc
     */
    public function getIcon()
    {
        return '<i class="' . htmlspecialchars(\VikBookingIcons::i('hotel')) . '"></i>';
    }

    /**
     * @inheritDoc
     */
    public function getName()
    {
        return __('VikBooking PRO Upgrade', 'e4jconnecttrial');
    }

    /**
     * @inheritDoc
     */
    public function getDescription()
    {
        return __('The commercial version of VikBooking is required to use all the channel manager functionalities. This step will activate it for you.', 'e4jconnecttrial');
    }

    /**
     * @inheritDoc
     */
    public function getHelp()
    {
        return '<p>' . $this->getDescription() . '</p>';
    }

    /**
     * @inheritDoc
     */
    public function getSummary()
    {
        return __('VikBooking PRO is installed.', 'e4jconnecttrial');
    }

    /**
     * @inheritDoc
     */
    public function isCompleted()
    {
        // check if we have a PRO version of VikBooking
        if (!\VikBookingLicense::isPro())
        {
            return false;
        }

        // make sure the version we have is compliant with the minimum required version
        if (version_compare(VIKBOOKING_SOFTWARE_VERSION, VBO_MINIMUM_REQUIRED_VERSION, '<'))
        {
            return false;
        }

        // check whether we actually have the PRO version, since the download process might have failed
        return \JFile::exists(VBO_ADMIN_PATH . '/payments/paypal_checkout.php');
    }

    /**
     * @inheritDoc
     */
    public function process(array $args = [])
    {
        // create license model
        $licenseModel = \JModelLegacy::getInstance('license', 'VikBookingModel');

        // access VikBooking configuration
        $config = \VBOFactory::getConfig();

        if (\VikBookingLicense::isPro())
        {
            // We have a valid VikBooking PRO owner, therefore we should perform the validation
            // by using the license key already provided by VikWP.
            $licenseKey = \VikBookingLicense::getKey();
        }
        else
        {
            // The user does not own yet VikBooking PRO. From now on, the license validation
            // should be performed by using the e4jConnect API Key.
            $licenseKey = $this->apiKeyStep->getData()->apikey;
        }

        // validate license first to properly register the license key and the expiration date
        $status = $licenseModel->validate($licenseKey);

        if (!$status)
        {
            // fetch error from model
            $error = $licenseModel->getError($last = null, $string = false);

            if (!$error instanceof \Exception)
            {
                // unify behavior by wrapping the error into an exception
                $error = new \DomainException((string) $error, 500);
            }

            // propagate error
            throw $error;
        }

        // attempt to download the PRO package
        $status = $licenseModel->download($licenseKey);

        if (!$status)
        {
            // fetch error from model
            $error = $licenseModel->getError($last = null, $string = false);

            if (!$error instanceof \Exception)
            {
                // unify behavior by wrapping the error into an exception
                $error = new \DomainException((string) $error, 500);
            }

            // propagate error
            throw $error;
        }

        /**
         * Save expiration date of the TRIAL only in case the PRO version of VikBooking has been
         * provided by an API Key issued on e4jConnect. Do not proceed in case the expiration
         * date has been already registered.
         * 
         * This timestamp indicates the number of remaining days to the end of the trial.
         * We can use this date to inform the users that a renewal should be completed
         * before reaching this date.
         * 
         * It can also be used to lock some of the VikBooking features in case the expiration
         * of the trial is reached.
         */
        if ($config->getBool('e4jconnect_trial_expdate', false) === false)
        {
            $config->set('e4jconnect_trial_expdate', \VikBookingLicense::getExpirationDate());
        }

        /**
         * Track the completion of this step on the user activity.
         * 
         * @since 1.1
         */
        (new \E4JConnect\Trial\Helpers\ActivityTracker)->pin('The system upgraded VikBooking to the PRO Version.');
        
        // VikBooking PRO downloaded
        return true;
    }

    /////////////////////////////////////////////////////////////////
    /////////////////////////////////////////////////////////////////
    /////////////////////////////////////////////////////////////////

    /**
     * Checks the integrity between VikBooking and E4jConnect Trial.
     * 
     * @return  bool
     */
    public function checkIntegrity()
    {
        // ignore if we are doing an ajax call
        if (wp_doing_ajax())
        {
            return true;
        }

        if (strcasecmp(\VikBookingLicense::getKey(), $this->apiKeyStep->getData()->apikey ?? ''))
        {
            // ignore as the provided license key is different than the API Key issued by e4jConnect
            return true;
        }

        $config = \VBOFactory::getConfig();

        // get the trial expiration date
        $expDate = $config->get('e4jconnect_trial_expdate');

        if (!$expDate)
        {
            // ignore as we don't have an expiration date
            return true;
        }

        if (\JFactory::getDate()->getTimestamp() < $expDate)
        {
            // ignore as the trial is not expired yet
            return true;
        }

        if ($config->getBool('e4jconnect_trial_renewed', false))
        {
            // ignore as the trial has been properly renewed
            return true;
        }

        // remove license key to revert the system to the free version
        \VikBookingLicense::setKey('');

        return false;
    }
}
