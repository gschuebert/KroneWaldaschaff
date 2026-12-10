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

    <div class="backup-download-status">
        <?php _e('Downloading the generated package...', 'e4jconnecttrial'); ?>
    </div>

    <div class="backup-download-failed failed" style="display: none;">
        <p><?php _e('Something went wrong! If you think it may be due to a temporary error, click the button below to retry. Otherwise, please contact us.', 'e4jconnecttrial'); ?></p>
        
        <div class="e4jct-step-footer">
            <button class="btn btn-primary" id="backup-download-retry"><?php _e('Retry', 'e4jconnecttrial'); ?></button>
        </div>
    </div>

    <div class="backup-missing-error failed" style="display: none;">
        <p><?php _e('It looks like the package you requested doesn\'t exist. Please try to reconnect your host account.', 'e4jconnecttrial'); ?></p>
        
        <div class="e4jct-step-footer">
            <button class="btn btn-primary" id="host-connect-retry"><?php _e('Retry', 'e4jconnecttrial'); ?></button>
        </div>
    </div>

</div>

<script>
    (function($) {
        'use strict';

        const doDownload = () => {
            // process step
            E4JConnectTrialProcessor.process('<?php echo $step->getID(); ?>', {
                // register a unique identifier for this thread
                id: '<?php echo uniqid(); ?>',
            }).then((response) => {
                // do nothing on success
                if (response.hasOwnProperty('progress')) {
                    // refresh progress status
                    $('.backup-download-status').html(response.texts.label);

                    doDownload();
                }
            }).catch((error) => {
                setTimeout(() => {
                    // display error message
                    alert(error.responseText || error.statusText || error);

                    // switch content on failure
                    $('.backup-download-status').hide();

                    if (error.status == 404) {
                        $('.backup-download-failed').hide();
                        $('.backup-missing-error').show();
                    } else {
                        $('.backup-missing-error').hide();
                        $('.backup-download-failed').show();
                    }
                }, 32);
            });
        }

        $(function() {
            // immediately attempt to download the backup
            doDownload();

            $('#backup-download-retry').on('click', () => {
                // restore content on retry
                $('.backup-download-failed').hide();
                $('.backup-download-status').show();

                // retry process
                doDownload();
            });

            $('#host-connect-retry').on('click', function() {
                $(this).prop('disabled', true);

                // restart from the provider connection
                E4JConnectTrialProcessor.restore('providerconnection', '<?php echo $step->getID(); ?>');
            });
        });
    })(jQuery);
</script>