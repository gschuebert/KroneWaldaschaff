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

    <div class="e4jct-step-footer">
        <button type="button" class="btn btn-primary" id="step_terminate_trial_activation">
            <?php echo __('Let\'s start', 'e4jconnecttrial'); ?>
        </button>
    </div>

    <div class="e4jct-step-help">
        <?php _e('DO NOT deactivate or uninstall this plugin unless you want to terminate the Trial period or stop using our software solution.', 'e4jconnecttrial'); ?>
    </div>

</div>

<script>
    (function($) {
        'use strict';

        const doDismiss = () => {
            // process step
            E4JConnectTrialProcessor.process('<?php echo $step->getID(); ?>', {
                
            }).then((response) => {
                // redirect to VikBooking on success
                document.location.href = 'admin.php?page=vikbooking';
            }).catch((error) => {
                setTimeout(() => {
                    // display error message
                    alert(error.responseText || error.statusText || error);
                }, 32);
            });
        }

        $(function() {
            $('#step_terminate_trial_activation').on('click', () => {
                // dismiss the activation process
                doDismiss();
            });
        });
    })(jQuery);
</script>