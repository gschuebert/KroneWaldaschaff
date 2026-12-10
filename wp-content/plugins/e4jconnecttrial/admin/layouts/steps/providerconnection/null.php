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

?>

<div class="e4jct-step-content">

    <p><?php _e('No channels available for the Trial activation. Please use a valid Trial API key.', 'e4jconnecttrial'); ?></p>

    <div class="e4jct-step-footer">
        <button type="button" class="btn btn-primary" id="step_providerconnection_null_retry">
            <?php echo __('Change API Key', 'e4jconnecttrial'); ?>
        </button>
    </div>

</div>

<script>
    (function($) {
        'use strict';

        $(function() {
            $('#step_providerconnection_null_retry').on('click', function(button) {
                $(button).prop('disabled', true);

                // process step
                E4JConnectTrialProcessor.restore('apikey', 'providerconnection').then(() => {
                    // do nothing on success
                }).catch((error) => {
                    // display error message
                    alert(error.responseText || error.statusText || error);
                    $(button).prop('disabled', false);
                });
            });
        });
    })(jQuery);
</script>