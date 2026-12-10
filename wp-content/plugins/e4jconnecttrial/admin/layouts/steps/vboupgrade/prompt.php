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

    <div class="vbo-upgrade-status">
        <?php _e('VikBooking is upgrading to the PRO version...', 'e4jconnecttrial'); ?>
    </div>

    <div class="vbo-upgrade-failed failed" style="display: none;">
        <p><?php _e('Something went wrong! If you think it may be due to a temporary error, click the button below to retry. Otherwise, please contact us.', 'e4jconnecttrial'); ?></p>
        
        <div class="e4jct-step-footer">
            <button class="btn btn-primary" id="vbo-upgrade-retry"><?php _e('Retry', 'e4jconnecttrial'); ?></button>
        </div>
    </div>

</div>

<script>
    (function($) {
        'use strict';

        const doUpgrade = () => {
            // process step
            E4JConnectTrialProcessor.process('<?php echo $step->getID(); ?>', {
                // no request data
            }).then((response) => {
                // do nothing on success
            }).catch((error) => {
                setTimeout(() => {
                    // display error message
                    alert(error.responseText || error.statusText || error);

                    // switch content on failure
                    $('.vbo-upgrade-status').hide();
                    $('.vbo-upgrade-failed').show();
                }, 32);
            });
        }

        $(function() {
            // immediately attempt to upgrade VikBooking to the PRO version
            doUpgrade();

            $('#vbo-upgrade-retry').on('click', () => {
                // restore content on retry
                $('.vbo-upgrade-failed').hide();
                $('.vbo-upgrade-status').show();

                // retry process
                doUpgrade();
            });
        });
    })(jQuery);
</script>