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
 * @var  array        $hotel_id  The selected hotel ID(s).
 * @var  string       $error     The last faced error message.
 * @var  ProcessStep  $step      The step to prompt.
 */
extract($displayData);

?>

<div class="e4jct-step-description">
    <p><?php _e('Your next step is to enable the connection between <strong>E4jConnect</strong> and <strong>Booking.com</strong>. Complete the activation with your Hotel account to proceed.', 'e4jconnecttrial'); ?></p>

    <p>
        <?php _e('Make sure to connect all the hotel IDs specified in the following textarea, whether it\'s just one or more.', 'e4jconnecttrial'); ?>
    </p>
</div>

<div class="e4jct-step-content" id="bookingcom-provider-form">

    <div class="step-field">
        <textarea
            id="step_bookingcom_hotelid"
            placeholder="<?php echo $this->escape(__('Hotel ID', 'e4jconnecttrial')); ?>"
            <?php echo $hotel_id ? 'readonly' : '' ?>
        ><?php echo esc_html(implode(', ', $hotel_id)); ?></textarea>

        <p style="margin-top: 6px;"><?php _e('Enter here all your Hotel IDs separated by a comma or one per line. Make sure you typed the correct Hotel IDs, because after clicking the connect button you won\'t be able to change it.', 'e4jconnecttrial'); ?></p>
    </div>

    <div id="bookingcom-connect-failed" class="failed" style="<?php echo $error ? '' : 'display: none;'; ?>">
        <p><?php echo $error; ?></p>
    </div>

    <div id="bookingcom-loading-text" style="display: none;">
        <p><?php _e('Waiting for the connection with Booking.com...', 'e4jconnecttrial'); ?></p>
    </div>

    <?php if (!$error): ?>
        <?php if (!$hotel_id): ?>
            <div class="step-field" id="bookingcom-consent-wrapper" style="display: none;">
                <input
                    type="checkbox"
                    id="step_bookingcom_consent"
                    value="1"
                />

                <label for="step_bookingcom_consent">
                    <?php _e('I confirm to have provided one or more Booking.com Hotel IDs and NOT my "Legal Entity ID".', 'e4jconnecttrial'); ?>
                </label>
            </div>
        <?php endif; ?>

        <div class="e4jct-step-footer" id="bookingcom-button-wrapper" <?php echo $hotel_id ? '' : 'style="display: none;"'; ?>>
            <a
                id="booking-widget"
                class="bui-button"
                href="https://admin.booking.com/?groups_redirect=%2Fhotel%2Fhoteladmin%2Fextranet_ng%2Fmanage%2Fchannel-manager%2Fwidget.html?provider_id=571"
                data-provider-name="E4JConnect"
                data-widget-width="900"
            >
                <span class="bui-button__text"><?php _e('Connect with Booking.com', 'e4jconnecttrial'); ?></span>
            </a>
        </div>

        <script src="https://bstatic.com/psb/provdash/js/booking-widget.js" async defer></script>
    <?php endif; ?>

</div>

<script>
    (function($) {
        'use strict';

        let threadActive = false;

        const checkConnection = () => {
            threadActive = true;

            $('#bookingcom-loading-text').show();

            // process step
            E4JConnectTrialProcessor.process('<?php echo $step->getID(); ?>', {
                hotel_id: $('#step_bookingcom_hotelid').val(),
            }).then((response) => {
                if (!response) {
                    setTimeout(() => {
                        // still waiting for the authorization
                        checkConnection();
                    }, 10000);
                }
            }).catch((error) => {
                $('#bookingcom-loading-text').hide();

                if (error.status == 406) {
                    // the selected property is already connected
                    $('#bookingcom-connect-failed p').text(error.responseText || error.statusText || error);
                    $('#bookingcom-connect-failed').show();
                    // hide the connection button
                    $('#bookingcom-button-wrapper').hide();
                } else {
                    threadActive = false;

                    setTimeout(() => {
                        // display error message and stop process
                        alert(error.responseText || error.statusText || error);
                    }, 32);
                }
            });
        }

        $(function() {
            // immediately check the connection in case the Hotel ID has been provided
            <?php if ($hotel_id && !$error): ?>
                checkConnection();
            <?php endif; ?>

            $('#step_bookingcom_hotelid').on('keyup', function(event) {
                const hotelIds = $(this).val();

                if (!(hotelIds || '').toString().match(/^([1-9][0-9]{3,}\s*(,|\n|$)\s*)+$/)) {
                    // the provided Hotel IDs are not valid
                    // $('#bookingcom-button-wrapper').hide();
                    $('#bookingcom-consent-wrapper').hide();
                } else {
                    // $('#bookingcom-button-wrapper').show();
                    $('#bookingcom-consent-wrapper').show();
                }
            });

            $('#step_bookingcom_consent').on('change', function(event) {
                if ($(this).is(':checked')) {
                    $(this).prop('disabled', true);
                    $('#bookingcom-button-wrapper').show();
                } else {
                    $('#bookingcom-button-wrapper').hide();
                }
            });

            $('#booking-widget').on('click', () => {
                if (threadActive === false) {
                    checkConnection();
                }
            });
        });
    })(jQuery);
</script>