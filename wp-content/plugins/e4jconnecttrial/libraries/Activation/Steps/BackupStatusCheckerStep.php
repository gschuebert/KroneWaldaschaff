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
use E4JConnect\Trial\Activation\Exception\BackupFailedException;

/**
 * This step is used to check the status of the backup generation on the E4J Connect servers.
 * 
 * @since 1.0
 */
class BackupStatusCheckerStep extends ProcessStepAware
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
        return '<i class="' . htmlspecialchars(\VikBookingIcons::i('file-archive')) . '"></i>';
    }

    /**
     * @inheritDoc
     */
    public function getName()
    {
        return __('Data Collection', 'e4jconnecttrial');
    }

    /**
     * @inheritDoc
     */
    public function getDescription()
    {
        return __('The system is collecting data from your account. This process may take several minutes to complete. Take a break and enjoy your website. You\'ll receive a notification once ready.', 'e4jconnecttrial');
    }

    /**
     * @inheritDoc
     */
    public function getHelp()
    {
        return __('<p>E4jConnect will prepare the data required for the Trial activation to populate the website with your channel contents (rooms, photos, availability, rates, reservations and so on).</p><p>The information will be compressed into a remote archive.</p>', 'e4jconnecttrial');
    }

    /**
     * @inheritDoc
     */
    public function getSummary()
    {
        return __('Package created successfully.', 'e4jconnecttrial');
    }

    /**
     * @inheritDoc
     */
    public function isCompleted()
    {
        // fetch backup data
        $backup = $this->getBackup();

        // make sure the backup has been completed and we have the name of the archive to download
        return $backup->status === 1 && $backup->filename;
    }

    /**
     * @inheritDoc
     */
    public function process(array $args = [])
    {
        // obtain API Key and e-mail
        $data = $this->apiKeyStep->getData();

        $config = \VBOFactory::getConfig();

        $http = new \JHttp;

        try
        {
            $data = [
                'apikey' => $data->apikey,
                'email'  => $data->email,
                'ip'     => \JFactory::getApplication()->input->server->getString('REMOTE_ADDR', '127.0.0.1'),
            ];

            $headers = [
                'sslverify' => false,
            ];

            // check the status of the backup generation
            $response = $http->post('https://hotels.e4jconnect.com/channelmanager/v2/trial/backup/check-status', $data, $headers);

            if ($response->code != 200)
            {
                // an error has occurred, propagate it as an exception
                throw new \RuntimeException(strip_tags($response->body), $response->code);
            }

            $body = json_decode($response->body);

            if ($body === null)
            {
                // the received response is invalid, the server might not respond properly
                throw new \UnexpectedValueException(__('Invalid response received.', 'e4jconnecttrial'), 500);
            }

            // immediately update the backup status
            $config->set('e4jconnect_trial_backup_status', $body->status);
        }
        catch (\Exception $e)
        {
            // in case of 404 error (backup not found), propagate the exception as it doesn't
            // make sense to keep checking the progress of the backup generation
            if ($e->getCode() == 404)
            {
                // this would lead to a 404 HTTP error, which will propose to the user to
                // retry connecting to the chosen host account
                throw $e;
            }

            // We cannot fail here because we are just facing an error with the connection to the server,
            // but this does not necessarily mean that also the backup generation failed. Therefore, instead
            // of stopping the whole step, we just need to update the current task summary and try again.

            // create a placeholder to preserve the same behavior
            $body = new \stdClass;
            $body->status  = 2;
            $body->summary = '<em style="color: #900;">' . ($e->getMessage() ?: 'Unknown temporary error.') . '</em>';
        }

        // update the task summary
        $config->set('e4jconnect_trial_backup_summary', $body->summary);

        // check whether the backup has been completed
        if ($body->status == 1)
        {
            // yep, save the name of the backup to download
            $config->set('e4jconnect_trial_backup_filename', $body->filename);
            $config->set('e4jconnect_trial_backup_size', $body->size);

            /**
             * Track the completion of this step on the user activity.
             * 
             * @since 1.1
             */
            (new \E4JConnect\Trial\Helpers\ActivityTracker)->pin('The trial backup has been generated successfully.');

            // complete the step and refresh the chain
            return true;
        }
        else if ($body->status == 0)
        {
            // the backup failed, we need to abort this step
            throw new BackupFailedException($body->summary, 500);
        }

        if (empty($body->summary))
        {
            // always return a default summary when not available
            $body->summary = __('Checking the status of your package...', 'e4jconnecttrial');
        }

        // register the translations handler
        $language = \JFactory::getLanguage();
        $language->attachHandler(new \E4JConnect\Trial\WordPress\Language\BackupStatusHandler, 'e4jconnecttrial');

        // make sure we do support a translation for the given task ID
        if ($language->hasKey($body->task ?? ''))
        {
            // replace the summary with our translation
            $body->summary = $language->_($body->task);
        }

        // backup still running, return a short description of the current task
        return [
            'task'    => $body->task ?? null,
            'summary' => $body->summary,
        ];
    }

    /**
     * @inheritDoc
     */
    public function undo()
    {
        $config = \VBOFactory::getConfig();

        // clear the backup status
        $config->set('e4jconnect_trial_backup_summary', '');
        $config->set('e4jconnect_trial_backup_status', 2);
        $config->set('e4jconnect_trial_backup_filename', '');
        $config->set('e4jconnect_trial_backup_size', 0);
    }

    /**
     * Returns a few details about the generated backup (or to complete).
     * 
     * @return  object
     */
    public function getBackup()
    {
        $config = \VBOFactory::getConfig();

        $backup = new \stdClass;
        $backup->summary  = $config->getString('e4jconnect_trial_backup_summary', '');
        $backup->status   = $config->getUint('e4jconnect_trial_backup_status', 2);
        $backup->filename = $config->getString('e4jconnect_trial_backup_filename', '');
        $backup->size     = $config->getUint('e4jconnect_trial_backup_size', 0);

        /**
         * Removed OS-reserved characters from the name of the file, since the
         * colon might force the OS to prevent the creation of the file.
         * 
         * @since 1.2.2
         */
        $backup->safefilename = str_replace(':', '-', $backup->filename);

        return $backup;
    }

    /**
     * Creates the URL that the users can use to reach us in case of error.
     * 
     * @return  string 
     */
    public function contactUs()
    {
        $user = \JFactory::getUser();

        // try to auto-fill the fields of the contact form
        $args = [];
        $args['name']     = $user->name;
        $args['email']    = $user->email;
        $args['platform'] = 'e4jConnect';
        $args['subject']  = 'Trial Activation Failure - ' . $this->apiKeyStep->getData()->apikey;
        $args['message']  = "The data collection step got stuck for " . \JUri::root() . ".";

        // construct full URL
        $url = 'https://support.e4j.com/contact-us?' . http_build_query(['args' => $args]);

        // make sure the length of the URL does not exceed 1024 characters
        if (strlen($url) > 1024)
        {
            // re-construct full URL without the message
            unset($args['message']);
            $url = 'https://support.e4j.com/contact-us?' . http_build_query(['args' => $args]);
        }

        return $url;
    }
}
