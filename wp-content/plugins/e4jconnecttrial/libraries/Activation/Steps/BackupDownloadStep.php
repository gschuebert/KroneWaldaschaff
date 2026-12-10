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
 * This step is used to download the generated backup from the E4J Connect servers.
 * 
 * @since 1.0
 */
class BackupDownloadStep extends ProcessStepAware
{
    /** @var APIKeyStep */
    protected $backupStep;

    /**
     * Class constructor.
     * 
     * @param  BackupStatusCheckerStep  $backupStep  Used to easily access the download link of the backup.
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
        return '<i class="' . htmlspecialchars(\VikBookingIcons::i('download')) . '"></i>';
    }

    /**
     * @inheritDoc
     */
    public function getName()
    {
        return __('Package Download', 'e4jconnecttrial');
    }

    /**
     * @inheritDoc
     */
    public function getDescription()
    {
        return __('Your data has been collected successfully. Please wait for the download to finish.', 'e4jconnecttrial');
    }

    /**
     * @inheritDoc
     */
    public function getHelp()
    {
        return __('<p>The data collected by E4jConnect from your channel account will be temporarily downloaded onto your website for later installation.</p>', 'e4jconnecttrial');
    }

    /**
     * @inheritDoc
     */
    public function getSummary()
    {
        return __('Package downloaded successfully.', 'e4jconnecttrial');
    }

    /**
     * @inheritDoc
     */
    public function isCompleted()
    {
        $config = \VBOFactory::getConfig();

        // Check whether the backup has been downloaded.
        // It is not enough to verify the existence of the backup file because it
        // might not be complete.
        if ($config->getBool('e4jconnect_trial_backup_downloaded', false) === false)
        {
            return false;
        }

        // Make sure the backup archive exists or that we already restored the backup.
        // This is needed as the next step always deletes the backup on completion, which will
        // lead to an infinite loop because of the non-existence of the backup.
        return $config->getBool('e4jconnect_trial_backup_restored', false) || \JFile::exists($this->getBackupPath());
    }

    /**
     * @inheritDoc
     */
    public function process(array $args = [])
    {
        $config = \VBOFactory::getConfig();

        // construct the destination path of the backup
        $filePath = $this->getBackupPath();

        // make sure the download hasn't been locked by another process
        if ($this->isLocked())
        {
            // download locked, just evaluate the download progress
            $progress = $this->checkProgress($filePath);

            // refresh the process in case we reached the 100% completion
            return $progress->progress == 100 ? true : $progress;
        }

        // check whether the backup has been flagged as downloaded
        if ($config->getBool('e4jconnect_trial_backup_downloaded', false) === true)
        {
            // If we are here, the backup has been probably deleted manually.
            // We should now restart from the beginning.
            $this->undo();
        }

        try
        {
            // lock process to prevent the download from multiple sessions
            $this->lock();

            // do not use a time limit
            set_time_limit(0);
            // make sure the request will complete even if the user closes the page
            ignore_user_abort(true);

            // init HTTP transport
            $http = new \JHttp;

            // prepare the post data
            $post = [
                // this is the name of the backup to download (DO NOT even try to think you'll be able to guess another one...)
                'filename' => $this->backupStep->getBackup()->filename,
                // the current offset of already downloaded chunks
                'offset' => ($offset = $config->getUint('e4jconnect_trial_backup_download_chunk_offset', 0)),
            ];

            // build request headers
            $headers = [
                // we don't need to verify the certificate of a trusted domain
                'sslverify' => false,
                // force timeout to 60 seconds
                'timeout' => 60,
            ];

            // connect to the E4J Connect servers to download the next chunk of the backup
            $response = $http->post('https://hotels.e4jconnect.com/channelmanager/v2/trial/backup/download', $post, $headers);

            if ($response->code != 200)
            {
                // unable to download the chunk
                throw new \RuntimeException($response->body, $response->code);
            }

            if ($response->body)
            {
                // open file in append mode
                $fp = fopen($filePath, 'a');

                /**
                 * Make sure the file resource has been opened successfully.
                 * 
                 * @since 1.2.1
                 */
                if (!$fp)
                {
                    // abort
                    throw new \RuntimeException(
                        sprintf(__('Unable to create the download file on the local machine: %s.', 'e4jconnecttrial'), $filePath),
                        401
                    );
                }

                // divide the whole string in chunks of 2^12 bytes
                $chunks = str_split($response->body, 4096);

                $bytes = 0;

                // copy chunks one by one
                foreach ($chunks as $chunk)
                {
                    // attempt to write the buffer into the file
                    $bytes += fwrite($fp, $chunk, strlen($chunk));
                }

                // close file pointer
                fclose($fp);

                if (!$bytes)
                {
                    // An error has occurred while writing the file.
                    // It is not safe to continue with the download as the file may result corrupted.
                    // In this case it is better to always restart from the beginning.
                    $this->undo();

                    // abort
                    throw new \RuntimeException(
                        sprintf(__('Unable to save package into: %s.'. 'e4jconnecttrial'), $filePath),
                        403
                    );
                }

                // increase current offset
                $config->set('e4jconnect_trial_backup_download_chunk_offset', $offset + 1);

                // unlock after terminating the request
                $this->unlock();

                // evaluate the download progress
                return $this->checkProgress($filePath);
            }
        }
        catch (\Exception $error)
        {
            // error caught, safely unlock the process
            $this->unlock();

            // propagate error
            throw $error;
        }

        // no remaining chunks to download, create a flag for the successful backup download
        $config->set('e4jconnect_trial_backup_downloaded', 1);

        // always unlock the backup process on complete
        $this->unlock();

        /**
         * Track the completion of this step on the user activity.
         * 
         * @since 1.1
         */
        (new \E4JConnect\Trial\Helpers\ActivityTracker)->pin('The system completed the download of the trial backup.');

        // download completed, backup ready
        return true;
    }

    /**
     * @inheritDoc
     */
    public function undo()
    {
        $config = \VBOFactory::getConfig();

        // force backup as not downloaded
        $config->set('e4jconnect_trial_backup_downloaded', 0);
        $config->set('e4jconnect_trial_backup_download_chunk_offset', 0);

        try
        {
            // fetch backup path
            $path = $this->getBackupPath();

            // in case the backup exists, delete it
            if (\JFile::exists($path))
            {
                \JFile::delete($path);
            }
        }
        catch (\Exception $e)
        {
            // unable to deal with the destination folder
        }

        // force unlock on restore
        $this->unlock();
    }

    /**
     * Returns the absolute path where the backup should be saved.
     * Creates the parent folder in case it doesn't already exist yet.
     * 
     * @return  string  The destination folder
     * 
     * @throws  \RuntimeException
     */
    public function getBackupPath()
    {
        static $path = null;

        if ($path === null)
        {
            $config = \VBOFactory::getConfig();

            try
            {
                // check whether the backup path is writable first
                $path = $this->assertBackupPath($config->get('backupfolder', ''));
            }
            catch (\Exception $error)
            {
                // default path not writable, attempt to use a custom one
                $folder = E4JCONNECTTRIAL_BASE . '/admin/assets/tmp';

                /**
                 * We need to manually update the backup folder from the configuration
                 * of VikBooking, otherwise the next step will not be able to find the
                 * downloaded package.
                 * 
                 * @since 1.2.3
                 */
                $config->set('backupfolder', $folder);

                // check whether the new backup path is writable
                $path = $this->assertBackupPath($folder);
            }
        }

        return $path;
    }

    /**
     * Creates a suitable backup destination path, by making sure the folder
     * exists and it is writable.
     * 
     * @param   string  $folder  The selected root folder.
     * 
     * @return  string  The full destination path.
     * 
     * @throws  \RuntimeException  In case the destination folder cannot be created
     *                             or it is not writable at all.
     * 
     * @since   1.2.3
     */
    protected function assertBackupPath(string $folder)
    {
        // fetch file name from download URL
        $backup = $this->backupStep->getBackup();

        if (empty($backup->filename))
        {
            // unable to extract the package name from the backup data
            throw new \RuntimeException(
                __('Missing package file.', 'e4jconnecttrial'),
                400
            );
        }

        if (!$folder)
        {
            // folder not specified, use the temporary folder
            $folder = \JFactory::getApplication()->get('tmp_path');
        }

        if (!\JFolder::exists($folder))
        {
            // folder not found, create it now
            if (!\JFolder::create($folder))
            {
                // cannot create the destination folder
                throw new \RuntimeException(
                    sprintf(__('Unable to create the folder to save the package: %s.', 'e4jconnecttrial'), $folder),
                    403
                );
            }
        }
            
        // make sure we can save in this folder
        if (!is_writable($folder))
        {
            // cannot create the destination folder
            throw new \RuntimeException(
                sprintf(__('The package destination folder is not writable: %s.', 'e4jconnecttrial'), $folder),
                403
            );
        }

        // construct full path
        return \JPath::clean($folder . '/' . $backup->safefilename);
    }

    /**
     * Locks the download process to be executed only by this session.
     * 
     * @return  void
     */
    protected function lock()
    {
        \VBOFactory::getConfig()->set('e4jconnect_trial_backup_download_locked', 1);
    }

    /**
     * Releases the private access to the download process.
     * 
     * @return  void
     */
    protected function unlock()
    {
        \VBOFactory::getConfig()->set('e4jconnect_trial_backup_download_locked', 0);
    }

    /**
     * Checks whether the download process has been locked.
     * 
     * @return  void
     */
    protected function isLocked()
    {
        return \VBOFactory::getConfig()->getBool('e4jconnect_trial_backup_download_locked', false);
    }

    /**
     * Calculates the download progress.
     * 
     * @param   string  $path  The path where the backup is going to be saved.
     * 
     * @return  object  The progress information.
     */
    protected function checkProgress(string $path)
    {
        $return = new \stdClass;

        // register sizes
        $return->totalSize   = (int) $this->backupStep->getBackup()->size;
        $return->currentSize = \JFile::exists($path) ? filesize($path) : 0;

        // calculate progress according to $totalSize : 100 = $currentSize : X
        $return->progress = floor($return->currentSize * 100 / $return->totalSize);

        // format some texts
        $return->texts = new \stdClass;
        $return->texts->total   = \JHtml::_('number.bytes', $return->totalSize);
        $return->texts->current = \JHtml::_('number.bytes', $return->currentSize);
        $return->texts->label   = sprintf(
            __('Downloaded %s of %s (%d%%)', 'e4jconnecttrial'),
            $return->texts->current,
            $return->texts->total,
            $return->progress
        );

        return $return;
    }
}
