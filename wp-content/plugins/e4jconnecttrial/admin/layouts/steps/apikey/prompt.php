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

// fetch saved data, if any
$data = $step->getData();

?>

<div class="e4jct-step-description">
    <?php echo $step->getDescription(); ?>
</div>

<div class="e4jct-step-content">

    <div class="step-field">
        <input
            type="text"
            id="step_apikey_apikey"
            value="<?php echo $this->escape($data->apikey); ?>"
            placeholder="<?php echo $this->escape(__('Trial API Key', 'e4jconnecttrial')); ?>"
        />
    </div>

    <div class="step-field">
        <input
            type="email"
            id="step_apikey_email"
            value="<?php echo $this->escape($data->email); ?>"
            placeholder="<?php echo $this->escape(__('E-mail', 'e4jconnecttrial')); ?>"
        />
    </div>

    <div class="e4jct-step-footer">
        <button type="button" class="btn btn-primary" id="step_apikey_process">
            <?php echo __('Validate', 'e4jconnecttrial'); ?>
        </button>
    </div>

</div>

<script>
    (function($) {
        'use strict';

        $(function() {
            $('#step_apikey_process').on('click', function(button) {
                $(button).prop('disabled', true);

                // process step
                E4JConnectTrialProcessor.process('<?php echo $step->getID(); ?>', {
                    apikey: $('#step_apikey_apikey').val().replace(/[^a-zA-Z0-9]+/g, ''),
                    email:  $('#step_apikey_email').val().trim(),
                }).then((response) => {
                    // do nothing on success
                    $(button).prop('disabled', false);
                }).catch((error) => {
                    // display error message
                    alert(error.responseText || error.statusText || error);
                    $(button).prop('disabled', false);
                });
            });
        });
    })(jQuery);
</script>