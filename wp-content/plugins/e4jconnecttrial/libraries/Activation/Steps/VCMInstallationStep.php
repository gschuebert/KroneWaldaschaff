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
 * This step is used to download and install the VikChannelManager plugin,
 * only if not available yet.
 * 
 * @since 1.0
 */
class VCMInstallationStep extends ProcessStepAware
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
    }

    /**
     * @inheritDoc
     */
    public function getIcon()
    {
        return '<i class="' . htmlspecialchars(\VikBookingIcons::i('share-alt')) . '"></i>';
    }

    /**
     * @inheritDoc
     */
    public function getName()
    {
        return __('VikChannelManager Installation', 'e4jconnecttrial');
    }

    /**
     * @inheritDoc
     */
    public function getDescription()
    {
        return __('VikChannelManager allows the communication with the Booking Engine for your website as well as the synchronization of availability, rates, reservations and much more.', 'e4jconnecttrial');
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
        return __('VikChannelManager is up and running.', 'e4jconnecttrial');
    }

    /**
     * @inheritDoc
     */
    public function isCompleted()
    {
        try
        {
            /** @var \E4JConnect\Trial\Plugin\InstallerInterface */
            $installer = $this->getInstaller();
        }
        catch (\Exception $e)
        {
            // installer cannot be accessed yet
            return false;
        }

        // make sure VCM is installed and active
        if (!$installer->isInstalled() || !$installer->isActive())
        {
            // VCM not active or not installed
            return false;
        }

        // make sure the installed VikChannelManager is compliant with the minimum required version
        return $this->checkVersion();
    }

    /**
     * @inheritDoc
     */
    public function process(array $args = [])
    {
        // install VikChannelManager
        $this->getInstaller()->install();

        /**
         * Whenever VikChannelManager is activated, the plugin registers an option to be used at
         * the next page refresh to thank the user about the installation. In order to prevent
         * VikChannelManager from displaying such a message, we manually delete that option just
         * after completing the activation, so that the next page refresh won't display any
         * annoying message to the user.
         * 
         * @see VikChannelManagerInstaller::handleMessage()
         */
        delete_option('vikchannelmanager_onactivate');

        /**
         * Track the completion of this step on the user activity.
         * 
         * @since 1.1
         */
        (new \E4JConnect\Trial\Helpers\ActivityTracker)->pin('The system installed VikChannelManager.');

        // VikChannelManager installed and activated
        return true;
    }

    /**
     * Returns the details fetched after completing this step.
     * 
     * @return  \E4JConnect\Trial\Plugin\InstallerInterface
     * 
     * @throws  \DomainException
     */
    public function getInstaller()
    {
        // fetch registered API Key and e-mail
        $data = $this->apiKeyStep->getData();

        // make sure we have both the information
        if (empty($data->apikey) || empty($data->email))
        {
            throw new \DomainException(__('Missing required fields.', 'e4jconnecttrial'), 400);
        }

        // create VikChannelManager installer
        return new \E4JConnect\Trial\Plugin\Builtin\VikChannelManagerInstaller($data->apikey, $data->email);
    }

    /**
     * Checks the currently installed version (if any) of VikChannelManager against
     * the minimum required one.
     * 
     * @return  bool  True if compliant, false otherwise.
     * 
     * @throws  \RuntimeException  In case VCM is not installed or inactive.
     */
    public function checkVersion()
    {
        if (!defined('VIKCHANNELMANAGER_SOFTWARE_VERSION'))
        {
            throw new \RuntimeException('VikChannelManager is not installed', 404);
        }

        // make sure the installed VikChannelManager is compliant with the minimum required version
        return version_compare(VIKCHANNELMANAGER_SOFTWARE_VERSION, VCM_MINIMUM_REQUIRED_VERSION, '>=');
    }
}
