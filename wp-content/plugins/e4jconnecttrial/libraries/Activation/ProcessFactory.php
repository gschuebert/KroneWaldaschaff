<?php
/** 
 * @package     E4jConnect Trial - Libraries
 * @subpackage  activation
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2023 E4J s.r.l. All Rights Reserved.
 * @license     http://www.gnu.org/licenses/gpl-2.0.html GNU/GPL
 * @link        https://vikwp.com
 */

namespace E4JConnect\Trial\Activation;

// No direct access
defined('ABSPATH') or die('No script kiddies please!');

/**
 * Factory used to create the process chain.
 * 
 * @since 1.0
 */
class ProcessFactory
{
    /** @var ProcessChain */
    private static $chain;

    /**
     * Returns the process chain by creating it only if it doesn't exit yet.
     * 
     * @return  ProcessChain
     */
    public static function getChain()
    {
        if (static::$chain === null)
        {
            // init chain
            static::$chain = new ProcessChain([
                'display_futures' => true,
            ]);

            // register all the steps
            static::$chain->addStep(($apiKeyStep = new Steps\APIKeyStep));
            static::$chain->addStep(new Steps\ProviderConnectionStep($apiKeyStep));
            static::$chain->addStep(new Steps\VBOUpgradeStep($apiKeyStep));
            static::$chain->addStep(new Steps\VCMInstallationStep($apiKeyStep));
            static::$chain->addStep(($backupStep = new Steps\BackupStatusCheckerStep($apiKeyStep)));
            static::$chain->addStep(new Steps\BackupDownloadStep($backupStep));
            static::$chain->addStep(new Steps\BackupInstallationStep($backupStep));
            static::$chain->addStep(new Steps\EndingStep);
        }

        return static::$chain;
    }
}
