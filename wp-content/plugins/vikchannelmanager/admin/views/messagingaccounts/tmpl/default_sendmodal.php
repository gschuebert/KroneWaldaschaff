<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

// No direct access to this file
defined('ABSPATH') or die('No script kiddies please!');

?>

<div class="vcm-send-tpl-mess-wrapper" style="display: none;">
    <div class="vcm-send-tpl-mess-helper">
        <p class="info"><?php echo JText::_('VCM_MESSAGE_TEMPLATE_CSW_HELP'); ?></p>
        <div class="vcm-admin-container">
            <div class="vcm-params-container">
                <div class="vcm-params-block">
                    <div class="vcm-param-container">
                        <div class="vcm-param-label"><?php echo JText::_('VCM_MESSAGE_TEMPLATE'); ?></div>
                        <div class="vcm-param-setting">
                            <span class="vcm-send-tpl-mess-name"></span>
                        </div>
                    </div>
                    <div class="vcm-param-container">
                        <div class="vcm-param-label">
                            <label for="sendtpl-recipient-phone-number"><?php VikBookingIcons::e('mobile'); ?> <?php echo JText::_('VCMTACHOTELPHONE'); ?></label>
                        </div>
                        <div class="vcm-param-setting">
                        <?php
                        echo VikBooking::getVboApplication()->printPhoneInputField(
                            [
                                'name'  => 'recipient_phone_number',
                                'id'    => 'sendtpl-recipient-phone-number',
                                'value' => '',
                            ], [
                                'nationalMode'     => false,
                                'fullNumberOnBlur' => true,
                            ]
                        );
                        ?>
                        </div>
                    </div>
                    <div class="vcm-param-container">
                        <div class="vcm-param-label">
                            <label for="vcm-send-tpl-mess-idorder"><?php echo JText::_('VCM_RESERVATION'); ?></label>
                        </div>
                        <div class="vcm-param-setting">
                            <div class="vbo-singleselect-inline-elems-wrap vbo-search-elems-wrap">
                            <?php
                            echo VikBooking::getVboApplication()->renderSearchElementsDropDown([
                                'id'          => 'vcm-send-tpl-mess-idorder',
                                'elements'    => 'bookings',
                                'allow_clear' => true,
                                'placeholder' => 'Select a booking',
                                'attributes'  => [
                                    'name' => 'send_tpl_mess_idorder',
                                ],
                                'style_selection' => true,
                                'selected_id'     => true,
                                'selection_class' => 'vbo-sel2-selected-search-elem-full',
                                'selected_value'  => null,
                                'selection_click_widget' => 'booking_details',
                            ]);
                            ?>
                            </div>
                            <span class="vcm-param-setting-comment"><?php echo sprintf('%s. %s', JText::_('VCM_OPTIONAL'), 'The message template will be built with the selected booking details.'); ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    VBOCore.DOMLoaded(() => {

        /**
         * @param  tplWrapper  Expected node with "vcm-wa-tpl-conf-wrap" class.
         */
        window.openSendTemplateModal = (tplWrapper) => {
            let wabaId = tplWrapper.getAttribute('data-wa-acc-id');
            let phoneId = tplWrapper.getAttribute('data-wa-phone-id');
            let tplId = tplWrapper.getAttribute('data-wa-tpl-id');
            let configId = tplWrapper.getAttribute('data-config-id');

            // set message template name
            document.querySelector('.vcm-send-tpl-mess-name').textContent = `${tplWrapper.getAttribute('data-wa-tpl-name')} (${tplWrapper.getAttribute('data-wa-tpl-lang')})`;

            let cancelBtn = document.createElement('button');
            cancelBtn.setAttribute('type', 'button');
            cancelBtn.classList.add('btn');
            cancelBtn.textContent = <?php echo json_encode(JText::_('CANCEL')); ?>;
            cancelBtn.addEventListener('click', () => {
                VBOCore.emitEvent('vcm-wa-tpl-send-tophone-dismiss');
            });

            let sendTplMessBtn = document.createElement('button');
            sendTplMessBtn.setAttribute('type', 'button');
            sendTplMessBtn.classList.add('btn', 'btn-success');
            sendTplMessBtn.innerHTML = '<?php VikBookingIcons::e('paper-plane'); ?> ' + <?php echo json_encode(JText::_('VCM_SEND_MESSAGE_TEMPLATE')); ?>;
            sendTplMessBtn.addEventListener('click', () => {
                let phone_number = document.querySelector('input[name="recipient_phone_number"]')?.value;
                if (!phone_number || phone_number.substring(0, 1) !== '+') {
                    alert('Invalid phone number. Make sure it starts with the country code prefix.');
                    return false;
                }

                // start loading
                sendTplMessBtn.disabled = true;
                VBOCore.emitEvent('vcm-wa-tpl-send-tophone-loading');

                // make the request
                VBOCore.doAjax(
                    "<?php echo VikChannelManager::ajaxUrl('index.php?option=com_vikchannelmanager&task=whatsappmessaging.sendMessageTemplate'); ?>",
                    {
                        account_id:   wabaId,
                        phone_id:     phoneId,
                        template_id:  tplId,
                        config_id:    configId,
                        phone_number: phone_number,
                        order_id:     document.querySelector('select[name="send_tpl_mess_idorder"]')?.value,
                    },
                    (response) => {
                        // stop loading
                        VBOCore.emitEvent('vcm-wa-tpl-send-tophone-loading');

                        // display success message
                        alert('Message sent successfully!');

                        // close modal
                        VBOCore.emitEvent('vcm-wa-tpl-send-tophone-dismiss');
                    },
                    (error) => {
                        // display error
                        alert(error.responseText || error);

                        // restore initial state
                        sendTplMessBtn.disabled = false;
                        VBOCore.emitEvent('vcm-wa-tpl-send-tophone-loading');
                    }
                );
            });

            let modalBody = VBOCore.displayModal({
                suffix:        'vcm-wa-tpl-send-tophone',
                extra_class:   'vbo-modal-rounded vbo-modal-dialog',
                lock_scroll:   true,
                title:         <?php echo json_encode(JText::_('VCM_SEND_MESSAGE_TEMPLATE')); ?>,
                footer_left:   cancelBtn,
                footer_right:  sendTplMessBtn,
                dismiss_event: 'vcm-wa-tpl-send-tophone-dismiss',
                loading_event: 'vcm-wa-tpl-send-tophone-loading',
                loading_body:  '<?php VikBookingIcons::e('circle-notch', 'fa-spin fa-fw'); ?>',
                onDismiss:     () => {
                    document.querySelector('.vcm-send-tpl-mess-wrapper').append(
                        document.querySelector('.vcm-send-tpl-mess-helper')
                    );
                },
            });

            // append helper form
            (modalBody[0] || modalBody).append(
                document.querySelector('.vcm-send-tpl-mess-helper')
            );
        }
    });
</script>