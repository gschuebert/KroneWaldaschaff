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
 * @var  DateInterval  $diff    The date interval between the current time and the expiration of the TRIAL.
 * @var  string        $apikey  The API Key specified by the user.
 */
extract($displayData);

// fetch the style of the notice
if ($diff->days < 3)
{
    $style = 'error';
}
else if ($diff->days <= 7)
{
    $style = 'warning';
}
else
{
    $style = 'info';
}

if ($diff->days > 0)
{
    // equals or higher than a day
    $timeLeft = sprintf(
        _n(
            'There is <strong>%d day</strong> left until the trial period expires.',
            'There are <strong>%d days</strong> left until the trial period expires.',
            $diff->days,
            'e4jconnecttrial'
        ),
        number_format_i18n($diff->days)
    );
}
else if ($diff->h > 0)
{
    // equals or higher than an hour
    $timeLeft = sprintf(
        _n(
            'There is <strong>%d hour</strong> left until the trial period expires.',
            'There are <strong>%d hours</strong> left until the trial period expires.',
            $diff->h,
            'e4jconnecttrial'
        ),
        number_format_i18n($diff->h)
    );
}
else if ($diff->i > 0)
{
    // equals or higher than a minute
    $timeLeft = sprintf(
        _n(
            'There is <strong>%d minute</strong> left until the trial period expires.',
            'There are <strong>%d minutes</strong> left until the trial period expires.',
            $diff->i,
            'e4jconnecttrial'
        ),
        number_format_i18n($diff->i)
    );
}
else
{
    // less than a minute
    $timeLeft = sprintf(
        _n(
            'There is <strong>%d second</strong> left until the trial period expires.',
            'There are <strong>%d seconds</strong> left until the trial period expires.',
            $diff->s,
            'e4jconnecttrial'
        ),
        number_format_i18n($diff->s)
    );
}

if ($apikey)
{
    // land to the URL used to renew a subscription starting from the provided API Key
    $shopUrl = 'https://e4jconnect.com/subscribe-e4jconnect-service?task=renew_from_apikey&apikey=' . base64_encode($apikey);
}
else
{
    // API Key not yet provided, land to the default shop page
    $shopUrl = 'https://e4jconnect.com/subscribe-e4jconnect-service';
}

?>

<div class="notice notice-<?php echo $style; ?> is-dismissible" id="e4jconnect-trial-exp-notice">

    <h3><?php _e('E4jConnect Trial', 'e4jconnecttrial'); ?></h3>

    <p><?php echo $timeLeft; ?></p>

    <p>
        <?php
        echo sprintf(
            __(
                'Click <a href="%s" target="_blank">HERE</a> to confirm the activation of the E4jConnect channel manager services by placing a subscription.',
                'e4jconnecttrial'
            ),
            $shopUrl
        );
        ?>
    </p>

</div>

<script>
    (function($) {
        'use strict';

        $(function() {
            $(document).on('click', '#e4jconnect-trial-exp-notice .notice-dismiss', function() {
                const date = new Date();
                date.setHours(date.getHours() + 6);

                // register cookie to hide the banner for the next 6 hours
                document.cookie = "e4jconnect_trial_exp_notice=1; SameSite=Lax; path=/; expires=" + date.toUTCString();       
            });
        });
    })(jQuery);
</script>