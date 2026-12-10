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

// obtain the real deactivation URL
$deactivate_url = !empty($displayData['url']) ? $displayData['url'] : '#';

// obtain the "contact us" URL
$contact_url = !empty($displayData['contactus']) ? $displayData['contactus'] : '#';

?>

<style>
    .thickbox-loading {
        height: auto !important;
    }
    #TB_ajaxContent {
        width: calc(100% - 30px) !important;
        height: calc(100% - 45px) !important;
    }
    .th-box-body {
        height: calc(100% - 45px);
    }
    .th-box-footer {
        text-align: right;
    }

    .th-box-body div.form-field {
        margin: 5px 0;
    }

    .th-box-body blockquote {
        color: #7f8fa4;
        font-size: inherit;
        padding: 8px 24px;
        border-left: 4px solid #eaeaea;
        background: #fff;
    }
</style>

<div id="e4jconnecttrial-deactivate-confirm" style="display: none;">

    <div class="th-box-body">

        <h2>
            <?php 
            _e(
                'Confirm deactivation',
                'e4jconnecttrial'
            );
            ?>
        </h2>
        
        <p>
            <?php
            _e(
                'The usage of VikBooking is strictly related to this plugin. If you deactivate it and/or uninstall it, VikBooking might not work as expected.',
                'e4jconnecttrial'    
            );
            ?>
        </p>

        <p>
            <?php
            _e(
                'This plugin is required to keep receiving updates for VikBooking, because your license key was issued by E4jConnect and it is equal to your API Key.',
                'e4jconnecttrial'    
            );
            ?>
        </p>

        <p>
            <?php
            _e(
                'Please proceed with the deactivation only if you actually want to deactivate and/or uninstall VikBooking as well.',
                'e4jconnecttrial'    
            );
            ?>
        </p>

        <p>
            <input type="checkbox" value="1" id="e4jconnecttrial-keep-vbo-pro" />

            <label for="e4jconnecttrial-keep-vbo-pro">
                <?php
                _e(
                    'I want to cancel my subscription and keep using the PRO version of VikBooking.',
                    'e4jconnecttrial'    
                );
                ?>
            </label>
        </p>

        <blockquote style="display: none;" id="e4jconnecttrial-keep-vbo-pro-moreinfo">
            <?php
            echo sprintf(
                __(
                    'Please contact us from <a href="%s" target="_blank">E4jConnect</a> to check whether you are eligible to keep using VikBooking PRO, or if you should purchase a license.',
                    'e4jconnecttrial'
                ),
                $contact_url
            );
            ?>
        </blockquote>

    </div>

    <div class="th-box-footer">
        <a href="<?php echo esc_url($deactivate_url); ?>" class="button button-primary" id="e4jconnecttrial-deactivate-button">
            <?php echo __('Deactivate'); ?>
        </a>
    </div>

</div>

<script>
    (function($) {
        'use strict';

        $(function() {
            $('#e4jconnecttrial-keep-vbo-pro').on('change', function() {
                if ($(this).is(':checked')) {
                    $('#e4jconnecttrial-keep-vbo-pro-moreinfo').show();
                    $('#e4jconnecttrial-deactivate-button').addClass('disabled');
                } else {
                    $('#e4jconnecttrial-keep-vbo-pro-moreinfo').hide();
                    $('#e4jconnecttrial-deactivate-button').removeClass('disabled');
                }
            });
        });
    })(jQuery);
</script>