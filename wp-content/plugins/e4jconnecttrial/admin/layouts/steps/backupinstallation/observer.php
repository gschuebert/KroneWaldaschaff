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

    <div class="backup-install-status">
        <?php _e('Installing the downloaded package...', 'e4jconnecttrial'); ?>
    </div>

</div>

<script>
    (function($) {
        'use strict';

        const observeInstallation = () => {
            // process step
            E4JConnectTrialProcessor.process('<?php echo $step->getID(); ?>', {
                // do not pass the consent here because we don't want to start this process
                // again in case the other session ended with an error
            }).then((response) => {
                if (!response) {
                    setTimeout(() => {
                        // process still running, check again in 15 seconds
                        observeInstallation();
                    }, 15000);
                }
            }).catch((error) => {
                // do nothing on error
            });
        }

        $(function() {
            // immediately look for the restore completion
            observeInstallation();
        });
    })(jQuery);
</script>