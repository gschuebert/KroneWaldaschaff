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
 * This step is used to install (restore) the backup previously download.
 * 
 * @since 1.0
 */
class BackupInstallationStep extends ProcessStepAware
{
    /** @var APIKeyStep */
    protected $backupStep;

    /**
     * Class constructor.
     * 
     * @param  BackupStatusCheckerStep  $backupStep  Used to easily access the name of the backup to install.
     */
    public function __construct(BackupStatusCheckerStep $backupStep)
    {
        $this->backupStep = $backupStep;
    }

    /**
     * @inheritDoc
     */
    public function getIcon()
    {
        return '<i class="' . htmlspecialchars(\VikBookingIcons::i('file-import')) . '"></i>';
    }

    /**
     * @inheritDoc
     */
    public function getName()
    {
        return __('Data Installation', 'e4jconnecttrial');
    }

    /**
     * @inheritDoc
     */
    public function getDescription()
    {
        return __('The data collected from your account is about to be installed on your website. This action will reset VikBooking to the factory settings. Please confirm you\'ve got nothing to lose.', 'e4jconnecttrial');
    }

    /**
     * @inheritDoc
     */
    public function getHelp()
    {
        return __('<p>The package previously downloaded will be finally installed on your website.</p><p>This procedure will automatically populate the listings information on your VikBooking and VikChannelManager plugins. For this reason, any previously configured value in these plugins will be reset to their factory settings.</p><p>No other contents or plugins of your WordPress website will be touched (pages, posts, medias, settings and so on). The data installation will only affect our plugins.</p>', 'e4jconnecttrial');
    }

    /**
     * @inheritDoc
     */
    public function getSummary()
    {
        return __('Data installed successfully.', 'e4jconnecttrial');
    }

    /**
     * @inheritDoc
     */
    public function prompt()
    {
        if ($this->isLocked())
        {
            // process locked, use a different layout
            $prompt = \JLayoutHelper::render('steps.' . $this->getID() . '.observer', [
                'step' => $this,
            ]);
        }
        else
        {
            // let the specific layout of this step renders the contents for not completed tasks
            $prompt = \JLayoutHelper::render('steps.' . $this->getID() . '.prompt', [
                'step' => $this,
            ]);
        }

        // render the prompt steps always in the same way
        return \JLayoutHelper::render('steps.prompt', [
            'id'          => $this->getID(),
            'name'        => $this->getName(),
            'icon'        => $this->getIcon(),
            'description' => $this->getDescription(),
            'summary'     => $this->getSummary(),
            'prompt'      => $prompt,
        ]);
    }

    /**
     * @inheritDoc
     */
    public function isCompleted()
    {
        // check whether the backup has been properly restored
        return \VBOFactory::getConfig()->getBool('e4jconnect_trial_backup_restored', false);
    }

    /**
     * @inheritDoc
     */
    public function process(array $args = [])
    {
        // make sure the restore hasn't been locked by another process
        if ($this->isLocked())
        {
            // restore locked, just repeat until the process will be completed
            return $this->isCompleted();
        }

        // make sure the user accepted the terms and conditions
        if (empty($args['consent']))
        {
            /**
             * Check if we should skip the installation of the backup.
             * In this case, both VikBooking and VikChannelManager have to
             * be manually configured.
             * 
             * @since 1.1.6
             */
            if (!empty($args['skip']))
            {
                // flag backup as restored successfully
                \VBOFactory::getConfig()->set('e4jconnect_trial_backup_restored', 1);
                return true;
            }

            // missing explicit consent, do not go ahead
            throw new \InvalidArgumentException(
                __('We need your explicit consent before to proceed.', 'e4jconnecttrial'),
                401
            );
        }

        // fetch backup data
        $backup = $this->backupStep->getBackup();

        if (empty($backup->safefilename))
        {
            // unable to find the name of the archive
            throw new \RuntimeException(
                __('Missing package file.', 'e4jconnecttrial'),
                400
            );
        }

        // make sure the request will complete even if the user closes the page
        ignore_user_abort(true);

        // lock process to prevent the restore from multiple sessions
        $this->lock();

        try
        {
            // create backup model
            $model = new \VBOModelBackup;

            // try to restore backup
            $result = $model->restore($backup->safefilename);

            if (!$result)
            {
                // get last error
                $error = $model->getError($last = null, $string = false);

                if (!$error instanceof \Exception)
                {
                    // wrap error message in an exception for a better ease of use
                    $error = new \Exception((string) $error, 500);
                }

                // propagate HTTP error
                throw $error;
            }

            // delete backup archive on completion
            $model->delete($backup->safefilename);
        }
        catch (\Exception $error)
        {
            // error caught, safely unlock the process
            $this->unlock();

            // propagate error
            throw $error;
        }

        // backup restored successfully
        \VBOFactory::getConfig()->set('e4jconnect_trial_backup_restored', 1);

        /**
         * Track the completion of this step on the user activity.
         * 
         * @since 1.1
         */
        (new \E4JConnect\Trial\Helpers\ActivityTracker)->pin('The system completed the installation of the downloaded trial backup.');

        // it is not needed to unlock the process here, as it will be automatically unlocked
        // after calling the `undo` method
        return true;
    }

    /**
     * @inheritDoc
     */
    public function undo()
    {
        $config = \VBOFactory::getConfig();

        // force backup as not restored
        $config->set('e4jconnect_trial_backup_restored', 0);
        $config->set('e4jconnect_trial_backup_restore_locked', 0);
    }

    /**
     * Locks the restore process to be executed only by this session.
     * 
     * @return  void
     */
    protected function lock()
    {
        \VBOFactory::getConfig()->set('e4jconnect_trial_backup_restore_locked', 1);
    }

    /**
     * Releases the private access to the restore process.
     * 
     * @return  void
     */
    protected function unlock()
    {
        \VBOFactory::getConfig()->set('e4jconnect_trial_backup_restore_locked', 0);
    }

    /**
     * Checks whether the restore process has been locked.
     * 
     * @return  void
     */
    protected function isLocked()
    {
        return \VBOFactory::getConfig()->getBool('e4jconnect_trial_backup_restore_locked', false);
    }
}
