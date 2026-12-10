<?php
/** 
 * @package     E4jConnect Trial - admin
 * @subpackage  layouts
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2023 E4J s.r.l. All Rights Reserved.
 * @license     http://www.gnu.org/licenses/gpl-2.0.html GNU/GPL
 * @link        https://vikwp.com
 */

// No direct access to this file
defined('ABSPATH') or die('No script kiddies please!');

/**
 * Obtain vars from arguments received in the layout file.
 * 
 * @var  ProcessStep  $step  The step to prompt.
 */
extract($displayData);

?>

<div class="e4jct-step-description">
    <?php echo $step->getDescription(); ?>
</div>

<div class="e4jct-step-content">

    <?php if (E4JCONNECTTRIAL_DEBUG): ?>
        <div class="notice notice-warning inline">
            <p style="margin: 10px 0;">The plugin is in <strong>DEBUG</strong> mode. Some post-installation hooks may not run correctly after completing this step.</p>
        </div>
    <?php endif; ?>

    <div class="backup-install-consent">
        <div class="step-field">
            <input
                type="checkbox"
                id="step_backup_install_consent"
                value="1"
            />

            <label for="step_backup_install_consent">
                <?php _e('I confirm that I want to proceed with the data installation in VikBooking.', 'e4jconnecttrial'); ?>
            </label>
        </div>

        <div class="e4jct-step-footer">
            <button type="button" class="btn btn-primary" id="step_backup_install_process" disabled>
                <?php echo __('Install', 'e4jconnecttrial'); ?>
            </button>

            <?php
            /**
             * Adds the possibility to skip the backup installation to manually configure
             * both VikBooking and VikChannelManager.
             * 
             * @since 1.1.6
             */
            ?>
            <div style="text-align: center; padding: 10px 0 20px 0;">
                <a href="javascript:void(0)" id="backup-install-manually"><?php _e('Click here to proceed manually otherwise.', 'e4jconnecttrial'); ?></a>
            </div>
        </div>

        <div class="e4jct-step-help">
            <?php _e('Note that your WordPress contents won\'t be touched.', 'e4jconnecttrial'); ?>
        </div>
    </div>

    <div class="backup-install-status" style="display: none;">
        <?php _e('Installing the downloaded package...', 'e4jconnecttrial'); ?>
    </div>

    <div class="backup-install-failed failed" style="display: none;">
        <p><?php _e('Something went wrong! If you think it may be due to a temporary error, click the button below to retry. Otherwise, please contact us.', 'e4jconnecttrial'); ?></p>
        
        <div class="e4jct-step-footer">
            <button class="btn btn-primary" id="backup-install-retry"><?php _e('Retry', 'e4jconnecttrial'); ?></button>
        </div>
    </div>

    <div class="backup-archive-corrupted failed" style="display: none;">
        <p><?php _e('It looks like the downloaded package is corrupted. Please click the button below to retry the download.', 'e4jconnecttrial'); ?></p>
        
        <div class="e4jct-step-footer">
            <button class="btn btn-primary" id="backup-install-download-retry"><?php _e('Retry', 'e4jconnecttrial'); ?></button>
        </div>
    </div>

</div>

<script>
    (function($) {
        'use strict';

        const doInstall = () => {
            // process step
            E4JConnectTrialProcessor.process('<?php echo $step->getID(); ?>', {
                consent: $('#step_backup_install_consent').is(':checked') ? 1 : 0,
            }).then((response) => {
                // do nothing on success
            }).catch((error) => {
                setTimeout(() => {
                    // display error message
                    alert(error.responseText || error.statusText || error);

                    // switch content on failure
                    $('.backup-install-status').hide();

                    if (error.status == 422) {
                        // retry the package download
                        $('.backup-archive-corrupted').show();
                    } else {
                        // retry the installation
                        $('.backup-install-failed').show();
                    }
                }, 32);
            });
        }

        const skipInstall = () => {
            // process step
            E4JConnectTrialProcessor.process('<?php echo $step->getID(); ?>', {
                skip: 1,
            }).then((response) => {
                // do nothing on success
            }).catch((error) => {
                setTimeout(() => {
                    // display error message
                    alert(error.responseText || error.statusText || error);
                }, 32);
            });
        }

        $(function() {
            $('#step_backup_install_consent').on('change', function() {
                $('#step_backup_install_process').prop('disabled', $(this).is(':checked') ? false : true);
            });

            $('#step_backup_install_process').on('click', () => {
                $('.backup-install-consent').hide();
                $('.backup-install-status').show();

                // start package installation
                doInstall();
            });

            $('#backup-install-retry').on('click', () => {
                // restore content on retry
                $('.backup-install-failed').hide();
                $('.backup-install-status').show();

                // retry process
                doInstall();
            });

            $('#backup-install-download-retry').on('click', () => {
                $(this).prop('disabled', true);

                // back to the download step
                E4JConnectTrialProcessor.restore('backupdownload', '<?php echo $step->getID(); ?>');
            });

            $('#backup-install-manually').on('click', () => {
                // ask a confirmation from the user
                let confirmed = confirm('<?php echo addslashes(__('You should go ahead only if you don\'t want to lose the contents you have in VikBooking. The channel manager will have to be manually configured. Do you want to proceed?', 'e4jconnecttrial')); ?>');

                if (confirmed) {
                    // skip the package installation
                    skipInstall();
                }
            });
        });
    })(jQuery);
</script>