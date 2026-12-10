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

    <div class="vcm-installation-status">
        <?php
        try
        {
            // Validate the VCM version against the minimum required one.
            // In case the plugin is not installed or inactive, an exception
            // will be thrown, meaning that VCM should be installed.
            // Otherwise, since this step is not yet completed, it is assumed
            // that an outdated version of VCM is installed.
            $step->checkVersion();
            
            // VikChannelManager installed and active, but not compliant with the minimum required version
            _e('VikChannelManager is updating to the latest version...', 'e4jconnecttrial');
        }
        catch (Exception $e)
        {
            // VikChannelManager not installed or not active
            _e('VikChannelManager is installing...', 'e4jconnecttrial');
        }
        ?>
    </div>

    <div class="vcm-installation-failed failed" style="display: none;">
        <p><?php _e('Something went wrong! If you think it may be due to a temporary error, click the button below to retry. Otherwise, please contact us.', 'e4jconnecttrial'); ?></p>
        
        <div class="e4jct-step-footer">
            <button class="btn btn-primary" id="vcm-installation-retry"><?php _e('Retry', 'e4jconnecttrial'); ?></button>
        </div>
    </div>

</div>

<script>
    (function($) {
        'use strict';

        const doInstall = () => {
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
                    $('.vcm-installation-status').hide();
                    $('.vcm-installation-failed').show();
                }, 32);
            });
        }

        $(function() {
            // immediately attempt to install VikChannelManager
            doInstall();

            $('#vcm-installation-retry').on('click', () => {
                // restore content on retry
                $('.vcm-installation-failed').hide();
                $('.vcm-installation-status').show();

                // retry process
                doInstall();
            });
        });
    })(jQuery);
</script>