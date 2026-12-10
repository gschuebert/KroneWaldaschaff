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

$backup = $step->getBackup();

?>

<div class="e4jct-step-description">
    <?php echo $step->getDescription(); ?>
</div>

<div class="e4jct-step-content">

    <div class="backup-checker-status <?php echo $backup->status == 2 ? 'running' : 'failed'; ?>">
        <?php
        if ($backup->status == 2 || empty($backup->summary))
        {
            // display default summary when running or when the summary is empty
            echo __('Checking the status of your package...', 'e4jconnecttrial');
        }
        else
        {
            // display the last saved summary in case of error
            echo $backup->summary;
        }
        ?>
    </div>

    <div class="backup-generation-error" style="<?php echo $backup->status == 2 ? 'display: none;' : ''; ?>">
        <p><?php _e('An error has occurred while collecting the information from your host account. Please contact us for further details. Don\'t forget to mention also the error message you got.', 'e4jconnecttrial'); ?></p>
        
        <div class="e4jct-step-footer">
            <a href="<?php echo esc_url($step->contactUs()); ?>" class="btn btn-primary" target="_blank"><?php _e('Contact us', 'e4jconnecttrial'); ?></a>
        </div>
    </div>

    <div class="backup-missing-error" style="display: none;">
        <p><?php _e('It looks like the package you requested doesn\'t exist. Please try to reconnect your host account.', 'e4jconnecttrial'); ?></p>
        
        <div class="e4jct-step-footer">
            <button class="btn btn-primary" id="host-connect-retry"><?php _e('Retry', 'e4jconnecttrial'); ?></button>
        </div>
    </div>

</div>

<script>
    (function($) {
        'use strict';

        const doCheck = () => {
            // process step
            E4JConnectTrialProcessor.process('<?php echo $step->getID(); ?>', {
                // no request data
            }).then((response) => {
                if (typeof response !== 'object') {
                    return;
                }

                // process still running, update task summary
                $('.backup-checker-status').html(response.summary);

                // check status again in 15 seconds
                setTimeout(() => {
                    doCheck();
                }, 15000);
            }).catch((error) => {
                // display error message
                $('.backup-checker-status').html(error.responseText || error.statusText || error).removeClass('running').addClass('failed');

                if (error.status == 404) {
                    $('.backup-generation-error').hide();
                    $('.backup-missing-error').show();
                } else {
                    $('.backup-missing-error').hide();
                    $('.backup-generation-error').show();
                }
            });
        }

        $(function() {
            // immediately check the status of the backup
            doCheck();

            $('#host-connect-retry').on('click', function() {
                $(this).prop('disabled', true);

                // restart from the provider connection
                E4JConnectTrialProcessor.restore('providerconnection', '<?php echo $step->getID(); ?>');
            });
        });
    })(jQuery);
</script>