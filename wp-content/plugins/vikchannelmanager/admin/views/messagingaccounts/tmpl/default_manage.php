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

JHtml::_('script', VCM_SITE_URI . 'assets/js/whatsapp-editor.js', ['version' => VIKCHANNELMANAGER_SOFTWARE_VERSION]);

JText::script('VCM_TRANSLATING');
JText::script('VCM_SAVENSUBMIT_REVIEW');
JText::script('VCM_UPDATENSUBMIT_REVIEW');
JText::script('VCM_NEW_CONFIGURATION');
JText::script('VCM_MESSAGING_TMPL_MODELS');
JText::script('VCM_AI_ASSISTANT');
JText::script('JGLOBAL_NO_MATCHING_RESULTS');
?>

<div class="vcm-macc-start-config-wrap">
    <div class="vcm-macc-start-config-inner">
        <div class="vcm-macc-start-config-help"><?php echo JText::_('VCM_MESSAGE_TEMPLATE_CSW_HELP'); ?></div>
        <button type="button" class="btn vcm-config-btn vcm-macc-start-config vcm-btn-icon-left"><?php VikBookingIcons::e('play'); ?> <?php echo JText::_('VCM_START'); ?></button>
        <?php echo JText::_('VCMOR'); ?>
        <button type="button" class="btn vcm-config-btn vcm-macc-import-config vcm-btn-icon-left"><?php VikBookingIcons::e('download'); ?> <?php echo JText::_('VCM_IMPORT'); ?></button>
    </div>
</div>

<div class="vcm-macc-start-model-picker" id="vcm-macc-start-model-picker" style="display: none;">
    <?php echo $this->loadTemplate('manage_models'); ?>
</div>

<div class="vcm-params-container vcm-macc-new-config" style="display: none;">

    <div class="vcm-params-block">

        <!-- Account -->

        <div class="vcm-param-container">
            <div class="vcm-param-label">
                <label for="tplconfig-account-phone-select"><?php echo JText::_('VCMMANAGEACCOUNTNAME'); ?></label>
            </div>
            <div class="vcm-param-setting">
                <input type="hidden" name="tplconfig[tpl_id]" value="" />
                <input type="hidden" name="tplconfig[config_id]" value="" />
                <select name="tplconfig[account_phone]" id="tplconfig-account-phone-select">
                <?php
                foreach ($this->messagingAccounts as $messagingAccount) {
                    // build account-phone ID and name
                    $accountPhoneId   = sprintf('%s__%s', (string) $messagingAccount->account_id, (string) $messagingAccount->phone_id);
                    $accountPhoneName = sprintf('%s (%s)', (string) $messagingAccount->account_name, (string) $messagingAccount->phone_number);
                    ?>
                    <option value="<?php echo $this->escape($accountPhoneId); ?>"><?php echo $accountPhoneName; ?></option>
                    <?php
                }
                ?>
                </select>
            </div>
        </div>

        <!-- Listing -->

        <div class="listings-field-wrapper">

            <div class="vcm-param-container">
                <div class="vcm-param-label">
                    <label for="tplconfig-all_listings-on"><?php echo JText::_('VCM_ALL_LISTINGS'); ?></label>
                </div>
                <div class="vcm-param-setting">
                    <?php echo VikBooking::getVboApplication()->printYesNoButtons('tplconfig[all_listings]', JText::_('VCMYES'), JText::_('VCMNO'), 1, 1, 0); ?>
                </div>
            </div>

            <div class="vcm-param-container is-child" data-type="new-config-listings" style="display: none;">
                <div class="vcm-param-label">
                    <label for="newconfiglistingsfilt"><?php echo JText::_('VCM_ALL_LISTINGS_SELECTED'); ?></label>
                </div>
                <div class="vcm-param-setting">
                    <?php
                    /**
                     * Display listings dropdown.
                     */
                    echo VikBooking::getVboApplication()->renderElementsDropDown([
                        'id'              => 'newconfiglistingsfilt',
                        'elements'        => 'listings',
                        'load_categories' => 1,
                        'placeholder'     => JText::_('VCM_FILTER_LISTINGS'),
                        'attributes'      => [
                            'name'     => 'tplconfig[listing_ids][]',
                            'multiple' => 'multiple',
                        ],
                        'selected_values' => [],
                    ]);
                    ?>
                </div>
            </div>

        </div>

        <!-- Language -->

        <div class="vcm-param-container">
            <div class="vcm-param-label">
                <label for="tplconfig-lang-code-select"><?php echo JText::_('VCMBCAHLANGUAGE'); ?></label>
            </div>
            <div class="vcm-param-setting">
                <select name="tplconfig[lang_code]" id="tplconfig-lang-code-select">
                <?php foreach ($this->knownLanguages as $tag => $lang):
                    ?>
                    <option value="<?php echo $this->escape(preg_split("/[\-_]/", $tag)[0]); ?>"><?php echo JHtml::_('esc_html', $lang['nativeName']); ?></option>
                <?php endforeach; ?>
                </select>
            </div>
        </div>

        <!-- Template -->

        <div class="vcm-param-container">
            <div class="vcm-param-label">
                <label for="tplconfig-tpl-name-input"><?php echo JText::_('VCM_MESSAGE_TEMPLATE_NAME'); ?></label>
            </div>
            <div class="vcm-param-setting">
                <input type="text" name="tplconfig[tpl_name]" value="" pattern="^[a-z_0-9]+$" id="tplconfig-tpl-name-input" />
                <input type="hidden" name="tplconfig[tpl_category]" value="" />
                <span class="vcm-param-setting-comment"><?php echo sprintf('%s. %s', JText::_('VCM_MANDATORY'), JText::_('VCM_ONLY_VISIBLE_YOU')); ?></span>
            </div>
        </div>

        <!-- Header -->

        <div class="vcm-param-container">
            <div class="vcm-param-label"><?php echo JText::_('VCM_MESSAGE_TEMPLATE_HEADER'); ?></div>
            <div class="vcm-param-setting">
                <div class="vcm-param-setting-radio">
                    <div class="vcm-param-setting-radio-el" data-type="none" data-checked="1">
                        <input type="radio" id="vcm-tpl-header-type-none" name="tplconfig[tpl_header_type]" value="" checked />
                        <label for="vcm-tpl-header-type-none"><?php echo JText::_('VCMBCAPNMEALPLAN1'); ?></label>
                    </div>
                    <div class="vcm-param-setting-radio-el" data-type="text" data-checked="0">
                        <input type="radio" id="vcm-tpl-header-type-text" name="tplconfig[tpl_header_type]" value="text" />
                        <label for="vcm-tpl-header-type-text"><?php VikBookingIcons::e('font'); ?> <?php echo JText::_('VCMDASHNOTSTEXT'); ?></label>
                    </div>
                    <div class="vcm-param-setting-radio-el" data-type="media" data-checked="0">
                        <input type="radio" id="vcm-tpl-header-type-media" name="tplconfig[tpl_header_type]" value="media" />
                        <label for="vcm-tpl-header-type-media"><?php VikBookingIcons::e('image'); ?> <?php echo JText::_('VCM_MESSAGING_MEDIA_TYPE'); ?></label>
                    </div>
                    <div class="vcm-param-setting-radio-el" data-type="location" data-checked="0">
                        <input type="radio" id="vcm-tpl-header-type-location" name="tplconfig[tpl_header_type]" value="location" />
                        <label for="vcm-tpl-header-type-location"><?php VikBookingIcons::e('map-pin'); ?> <?php echo JText::_('VCMGREVLOCATION'); ?></label>
                    </div>
                </div>
            </div>
        </div>

        <!-- Header Text -->

        <div class="vcm-param-container is-child" data-header-type="text" style="display: none;">
            <div class="vcm-param-label">
                <label for="tplconfig-header-text-input"><?php echo JText::_('VCMDASHNOTSTEXT'); ?></label>
            </div>
            <div class="vcm-param-setting">
                <input type="text" name="tplconfig[tpl_header_text]" value="<?php echo $this->escape(JText::_('MSG_BASE_SUCCESS_EXPEDIA_BC_RS')); ?>" id="tplconfig-header-text-input" />
            </div>
        </div>

        <!-- Header Media -->

        <div class="vcm-param-container is-child" data-header-type="media" style="display: none;">
            <div class="vcm-param-label">
                <label for="tplconfig-header-media-file"><?php echo JText::_('VCM_MESSAGING_MEDIA_TYPE'); ?></label>
            </div>
            <div class="vcm-param-setting">
                <input type="hidden" name="tplconfig[tpl_header_media_url]" value="" />
                <input type="hidden" name="tplconfig[tpl_header_media_handle]" value="" />
                <input type="hidden" name="tplconfig[tpl_header_media_mime]" value="" />
                <input type="hidden" name="tplconfig[tpl_header_media_format]" value="" />
                <div class="vcm-media-upload-area">
                    <input type="file" class="vcm-media-upload-input" accept=".pdf,.jpg,.jpeg,.png,.gif,.mp4,.mov" id="tplconfig-header-media-file" hidden />
                    <div class="vcm-media-upload-drag">
                        <?php echo JText::_('VCM_MESSAGING_MEDIA_UPLOAD'); ?>
                    </div>
                    <div class="vcm-media-upload-file-info" style="display: none;"></div>
                </div>
            </div>
        </div>

        <!-- Body -->

        <div class="vcm-param-container">
            <div class="vcm-param-label">
                <label for="tplconfig-body-textarea"><?php echo JText::_('VCMGREVMESSAGE'); ?></label>
            </div>
            <div class="vcm-param-setting vcm-textarea-btns-wrap">
                <div class="vcm-textarea-toolbar">
                    <a href="javascript:void(0)" class="hasTooltip" data-role="ai" title="Generate through AI">
                        <?php VikBookingIcons::e('magic'); ?>
                    </a>
                    <a href="javascript:void(0)" class="hasTooltip" data-role="bold" title="Bold">
                        <?php VikBookingIcons::e('bold'); ?>
                    </a>
                    <a href="javascript:void(0)" class="hasTooltip" data-role="italic" title="Italic">
                        <?php VikBookingIcons::e('italic'); ?>
                    </a>
                    <a href="javascript:void(0)" class="hasTooltip" data-role="del" title="Strikethrough">
                        <?php VikBookingIcons::e('strikethrough'); ?>
                    </a>
                    <a href="javascript:void(0)" class="hasTooltip" data-role="list" title="Bullet list">
                        <?php VikBookingIcons::e('list-ul'); ?>
                    </a>
                    <a href="javascript:void(0)" class="hasTooltip" data-role="quote" title="Quotation">
                        <?php VikBookingIcons::e('quote-right'); ?>
                    </a>
                    <a href="javascript:void(0)" class="hasTooltip" data-role="code" title="Monospaced">
                        <?php VikBookingIcons::e('code'); ?>
                    </a>
                </div>
                <textarea class="vcm-message-tpl-cont" name="tplconfig[tpl_body]" id="tplconfig-body-textarea"></textarea>
                <?php echo $this->loadTemplate('manage_tags'); ?>
            </div>
        </div>

        <!-- Footer -->

        <div class="vcm-param-container">
            <div class="vcm-param-label">
                <label for="tplconfig-footer-input"><?php echo JText::_('VCM_MESSAGE_TEMPLATE_FOOTER'); ?></label>
            </div>
            <div class="vcm-param-setting">
                <input type="text" name="tplconfig[tpl_footer]" value="<?php echo $this->escape(VikBooking::getFrontTitle()); ?>" id="tplconfig-footer-input" />
                <span class="vcm-param-setting-comment"><?php echo JText::_('VCM_OPTIONAL'); ?></span>
            </div>
        </div>

        <!-- CTA Button -->

        <div class="vcm-param-container">
            <div class="vcm-param-label">
                <label for="tplconfig-button_url-on"><?php echo JText::_('VCM_MESSAGING_CTA_BUTTON'); ?></label>
            </div>
            <div class="vcm-param-setting">
                <?php echo VikBooking::getVboApplication()->printYesNoButtons('tplconfig[button_url]', JText::_('VCMYES'), JText::_('VCMNO'), 0, 1, 0); ?>
                <span class="vcm-param-setting-comment"><?php echo JText::_('VCM_MESSAGING_CTA_BUTTON_DESC'); ?></span>
            </div>
        </div>

        <div class="vcm-param-container is-child" data-type="new-config-btnurltype" style="display: none;">
            <div class="vcm-param-label">
                <label for="tplconfig-button-url-type"><?php echo JText::_('VCM_MESSAGING_BUTTON_URL_TYPE'); ?></label>
            </div>
            <div class="vcm-param-setting">
                <select name="tplconfig[button_url_type]" id="tplconfig-button-url-type">
                    <option value="{{booking}}"><?php echo JText::_('VCM_MESSAGING_CTA_BUTTON_URL_BOOKING_DETAILS'); ?></option>
                    <option value="{{precheckin}}"><?php echo JText::_('VCM_MESSAGING_CTA_BUTTON_URL_PRECHECKIN'); ?></option>
                    <option value="custom"><?php echo JText::_('VCM_MESSAGING_CTA_BUTTON_URL_CUSTOM'); ?></option>
                </select>
            </div>
        </div>

        <div class="vcm-param-container is-child" data-type="new-config-btnurltype-custom" style="display: none;">
            <div class="vcm-param-label">
                &nbsp;
            </div>
            <div class="vcm-param-setting">
                <input type="text" name="tplconfig[button_url_type_custom]" />
            </div>
        </div>

        <div class="vcm-param-container is-child" data-type="new-config-btnurltext" style="display: none;">
            <div class="vcm-param-label">
                <label for="tplconfig-button-url-text"><?php echo JText::_('VCM_MESSAGING_BUTTON_TEXT'); ?></label>
            </div>
            <div class="vcm-param-setting">
                <input type="text" name="tplconfig[button_url_txt]" value="Booking Details" id="tplconfig-button-url-text" maxlength="25" />
            </div>
        </div>

        <!-- Phone Button -->

        <div class="vcm-param-container">
            <div class="vcm-param-label">
                <label for="tplconfig-button_phone-on"><?php echo JText::_('VCM_MESSAGING_PHONE_NUMBER_BUTTON'); ?></label>
            </div>
            <div class="vcm-param-setting">
                <?php echo VikBooking::getVboApplication()->printYesNoButtons('tplconfig[button_phone]', JText::_('VCMYES'), JText::_('VCMNO'), 0, 1, 0); ?>
                <span class="vcm-param-setting-comment"><?php echo JText::_('VCM_MESSAGING_PHONE_NUMBER_BUTTON_DESC'); ?></span>
            </div>
        </div>

        <div class="vcm-param-container is-child" data-type="new-config-btnphonetel" style="display: none;">
            <div class="vcm-param-label">
                <label for="tplconfig-button-phone-tel"><?php echo JText::_('VCMTACHOTELPHONE'); ?></label>
            </div>
            <div class="vcm-param-setting">
                <input type="text" name="tplconfig[button_phone_tel]" id="tplconfig-button-phone-tel" />
            </div>
        </div>

        <div class="vcm-param-container is-child" data-type="new-config-btnphonetext" style="display: none;">
            <div class="vcm-param-label">
                <label for="tplconfig-button-phone-text"><?php echo JText::_('VCM_MESSAGING_BUTTON_TEXT'); ?></label>
            </div>
            <div class="vcm-param-setting">
                <input type="text" name="tplconfig[button_phone_txt]" value="Call us" id="tplconfig-button-phone-text" maxlength="25" />
            </div>
        </div>

        <!-- Actions -->

        <div class="vcm-param-container vcm-param-container-btns">
            <div class="vcm-param-setting">
                <button type="button" class="btn vcm-cancel-newtpl"><?php echo JText::_('CANCEL'); ?></button>
                <button type="button" class="btn btn-success btn-large vcm-savesubmit-tpl vcm-btn-icon-left"><?php VikBookingIcons::e('paper-plane'); ?> <?php echo JText::_('VCM_SAVENSUBMIT_REVIEW'); ?></button>
            </div>
        </div>

    </div>

</div>

<script>
    (function($, w) {
        'use strict';

        let shouldImport = false;

        w.fillMessagingTemplate = (configId, tplData, mode) => {
            if (mode === 'edit' || mode === 'import') {
                // set fields to identify the update request
                document.querySelector('input[name="tplconfig[tpl_id]"]').value = tplData.id;
                document.querySelector('input[name="tplconfig[config_id]"]').value = configId;
            } else {
                document.querySelector('input[name="tplconfig[tpl_id]"]').value = '';
                document.querySelector('input[name="tplconfig[config_id]"]').value = '';
            }

            shouldImport = mode === 'import';

            // populate field values
            document.querySelector('select[name="tplconfig[account_phone]"]').value = tplData?.account_phone || '';
            document.querySelector('input[name="tplconfig[all_listings]"]').checked = !(tplData?.listings || []).length;
            document.querySelector('select[name="tplconfig[lang_code]"]').value = (tplData?.lang_code || '').split(/[\-_]/)[0];
            document.querySelector('input[name="tplconfig[tpl_name]"]').value = tplData?.name || '';
            document.querySelector('input[name="tplconfig[tpl_category]"]').value = tplData?.category || '';
            document.querySelector('textarea[name="tplconfig[tpl_body]"]').value = tplData?.components?.body?.content || '';
            document.querySelector('input[name="tplconfig[tpl_footer]"]').value = tplData?.components?.footer?.content || '';

            let btnUrlType = tplData?.components?.buttons?.url?.type || '{{booking}}';
            let btnUrl = tplData?.components?.buttons?.url?.value || '';
            let isCustom = !btnUrlType.match(/^{{/);

            // URL button
            document.querySelector('input[name="tplconfig[button_url]"]').checked = tplData?.components?.buttons?.url?.enabled ? true : false;
            document.querySelector('input[name="tplconfig[button_url]"]').dispatchEvent(new Event('change'));
            document.querySelector('select[name="tplconfig[button_url_type]"]').value = isCustom ? 'custom' : btnUrlType;
            document.querySelector('select[name="tplconfig[button_url_type]"]').dispatchEvent(new Event('change'));
            document.querySelector('input[name="tplconfig[button_url_type_custom]"]').value = isCustom ? btnUrl : '';
            document.querySelector('input[name="tplconfig[button_url_txt]"]').value = tplData?.components?.buttons?.url?.content || 'Booking Details';
            document.querySelector('input[name="tplconfig[button_url_txt]"]').dispatchEvent(new Event('change'));

            // Phone button
            document.querySelector('input[name="tplconfig[button_phone]"]').checked = tplData?.components?.buttons?.phone?.enabled ? true : false;
            document.querySelector('input[name="tplconfig[button_phone]"]').dispatchEvent(new Event('change'));
            document.querySelector('input[name="tplconfig[button_phone_tel]"]').value = tplData?.components?.buttons?.phone?.value || '';
            document.querySelector('input[name="tplconfig[button_phone_txt]"]').value = tplData?.components?.buttons?.phone?.content || 'Call us';
            document.querySelector('input[name="tplconfig[button_phone_txt]"]').dispatchEvent(new Event('change'));

            // populate selected listings
            let listingsSelectEl = document.querySelector('select#newconfiglistingsfilt');
            Array.from(listingsSelectEl.options).forEach((option) => {
                option.selected = (tplData?.listings || []).map(l => parseInt(l)).includes(parseInt(option.value));
            });
            listingsSelectEl.dispatchEvent(new Event('change'));
            
            document.querySelector('input[name="tplconfig[all_listings]"]').dispatchEvent(new Event('change'));

            // allow listings management only in creation mode
            if (mode === 'new') {
                document.querySelector('.listings-field-wrapper').style.display = '';
            } else {
                document.querySelector('.listings-field-wrapper').style.display = 'none';
            }

            if (tplData?.components?.header?.format === 'text') {
                // text header component
                document.querySelector('#vcm-tpl-header-type-text').checked = true;
                document.querySelector('input[name="tplconfig[tpl_header_text]"]').value = tplData.components.header?.content || '';
                document.querySelector('#vcm-tpl-header-type-text').dispatchEvent(new Event('change'));
            } else {
                document.querySelector('#vcm-tpl-header-type-text').checked = false;
                document.querySelector('input[name="tplconfig[tpl_header_text]"]').value = '';
            }

            if (tplData?.components?.header?.format && tplData?.components?.header?.handle) {
                // media header component
                document.querySelector('#vcm-tpl-header-type-media').checked = true;
                document.querySelector('input[name="tplconfig[tpl_header_media_url]"]').value = tplData.components.header?.content || '';
                document.querySelector('input[name="tplconfig[tpl_header_media_handle]"]').value = tplData.components.header.handle;
                document.querySelector('input[name="tplconfig[tpl_header_media_mime]"]').value = tplData.components.header?.mime || '';
                document.querySelector('input[name="tplconfig[tpl_header_media_format]"]').value = tplData.components.header.format;
                document.querySelector('#vcm-tpl-header-type-media').dispatchEvent(new Event('change'));
                let uploadArea  = document.querySelector('.vcm-media-upload-area');
                let uploadFinfo = document.querySelector('.vcm-media-upload-file-info');
                uploadArea.classList.add('success');
                uploadFinfo.textContent = tplData.components.header.content.split('/').reverse()[0] || '';
                uploadFinfo.style.display = '';

                if (mode !== 'edit' && tplData?.account_phone && tplData.components.header?.content) {
                    // refresh handle as we are using an already uploaded file
                    refreshMediaHandle(tplData.account_phone.split('__')[0], tplData.components.header.content).then((refresh) => {
                        // refresh media details
                        document.querySelector('input[name="tplconfig[tpl_header_media_handle]"]').value = refresh.handle;
                        document.querySelector('input[name="tplconfig[tpl_header_media_mime]"]').value = refresh.mime_type;
                        document.querySelector('input[name="tplconfig[tpl_header_media_format]"]').value = refresh.media_format;
                    }).catch((error) => {
                        // ignore error and log warning
                        console.warn('Media handle refresh failed.', error);
                    });
                }
            } else {
                document.querySelector('#vcm-tpl-header-type-media').checked = false;
                document.querySelector('input[name="tplconfig[tpl_header_media_url]"]').value = '';
                document.querySelector('input[name="tplconfig[tpl_header_media_handle]"]').value = '';
                document.querySelector('input[name="tplconfig[tpl_header_media_mime]"]').value = '';
                document.querySelector('input[name="tplconfig[tpl_header_media_format]"]').value = '';
                let uploadArea  = document.querySelector('.vcm-media-upload-area');
                let uploadFinfo = document.querySelector('.vcm-media-upload-file-info');
                uploadArea.classList.remove('success');
                uploadFinfo.textContent = '';
                uploadFinfo.style.display = 'none';
            }

            if (tplData?.components?.header?.format === 'location') {
                document.querySelector('#vcm-tpl-header-type-location').checked = true;
                document.querySelector('#vcm-tpl-header-type-location').dispatchEvent(new Event('change'));
            } else {
                document.querySelector('#vcm-tpl-header-type-location').checked = false;
            }

            if (!tplData?.components?.header?.format) {
                document.querySelector('#vcm-tpl-header-type-none').checked = true;
                document.querySelector('#vcm-tpl-header-type-none').dispatchEvent(new Event('change'));
            } else {
                document.querySelector('#vcm-tpl-header-type-none').checked = false;
            }

            // make "read-only" those input elements that cannot be modified
            document.querySelector('input[name="tplconfig[tpl_name]"]').readOnly = mode !== 'new';
            document.querySelector('input[name="tplconfig[tpl_name]"]').disabled = mode !== 'new';

            // disable user interactions with select elements that cannot be modified
            document.querySelector('select[name="tplconfig[account_phone]"]').disabled = mode !== 'new';

            // disable language code only if we are NOT in translate mode (or creation)
            document.querySelector('select[name="tplconfig[lang_code]"]').disabled = mode === 'edit';
        }

        /**
         * Prepares the management panel for the specified template data.
         * 
         * @param   string  configId
         * @param   object  tplData
         * @param   string  mode      (edit or translate)
         * 
         * @return  void
         */
        w.editMessagingTemplate = (configId, tplData, mode) => {
            fillMessagingTemplate(configId, tplData, mode);

            // trigger input event on text-area to update the preview
            document.querySelector('textarea[name="tplconfig[tpl_body]"]').dispatchEvent(new Event('input'));

            let title, saveBtn;

            if (mode === 'new') {
                title = '<?php VikBookingIcons::e('plus-circle'); ?> ' + Joomla.JText._('VCM_NEW_CONFIGURATION');
                saveBtn = Joomla.JText._('VCM_SAVENSUBMIT_REVIEW');
            } else if (mode === 'translate') {
                title = '<?php VikBookingIcons::e('language'); ?> ' + <?php echo json_encode(sprintf('%s - %s', JText::_('VCM_MESSAGE_TEMPLATE'), JText::_('VCM_TRANSLATE'))); ?>;
                saveBtn = Joomla.JText._('VCM_SAVENSUBMIT_REVIEW');
            } else {
                title = '<?php VikBookingIcons::e('edit'); ?> ' + <?php echo json_encode(sprintf('%s - %s', JText::_('VCM_MESSAGE_TEMPLATE'), JText::_('EDIT'))); ?>;
                saveBtn = Joomla.JText._('VCM_UPDATENSUBMIT_REVIEW');
            }

            // rename save button
            document.querySelector('.vcm-savesubmit-tpl').innerHTML = '<?php VikBookingIcons::e('paper-plane'); ?> ' + saveBtn;

            // change section title for editing
            document.querySelector('.vcm-wa-newconfig-box').querySelector('legend.adminlegend').innerHTML = title;

            // hide models picker
            document.getElementById('vcm-macc-start-model-picker').style.display = 'none';

            // open management panel
            document.querySelector('.vcm-macc-start-config-wrap').style.display = 'none';
            document.querySelector('.vcm-macc-new-config').style.display = '';
            // show preview box
            document.querySelector('.vcm-wa-preview-box').style.display = '';

            // auto-scroll to the configuration box
            document.querySelector('.vcm-wa-newconfig-box').scrollIntoView({
                behavior: 'smooth',
                block: 'start',
            });
        }

        /**
         * Asks AI to translate the specified text.
         */
        const aiTranslate = (text, language) => {
            return new Promise((resolve, reject) => {
                VBOCore.doAjax(
                    "<?php echo VikChannelManager::ajaxUrl('index.php?option=com_vikchannelmanager&task=ai.translate'); ?>",
                    {
                        text: text,
                        locale: language,
                    },
                    (response) => {
                        resolve(response.translated);
                    },
                    (error) => {
                        if (typeof error === 'string') {
                            error = {responseText: error};
                        }

                        reject(error.responseText || error.statusText || 'Connection lost!');
                    }
                );
            });
        }

        let remoteTemplates = null;

        /**
         * Load remote templates.
         */
        const loadRemoteTemplates = () => {
            return new Promise((resolve, reject) => {
                if (Array.isArray(remoteTemplates)) {
                    // templates already loaded, resolve immediately
                    resolve(remoteTemplates);
                    return;
                }

                // make request to load templates
                VBOCore.doAjax(
                    "<?php echo VikChannelManager::ajaxUrl('index.php?option=com_vikchannelmanager&task=whatsappmessaging.loadRemoteTemplates'); ?>",
                    {
                        waba: w.getSelectedMessagingAccounts().map(a => a.account),
                    },
                    (response) => {
                        remoteTemplates = response.templates;
                        resolve(remoteTemplates);
                    },
                    (error) => {
                        if (typeof error === 'string') {
                            error = {responseText: error};
                        }

                        reject(error.responseText || error.statusText || 'Connection lost!');
                    }
                );
            });
        }

        /**
         * Load remote template.
         */
        const loadRemoteTemplate = (wabaId, tmplId) => {
            return new Promise((resolve, reject) => {
                // make request to load template
                VBOCore.doAjax(
                    "<?php echo VikChannelManager::ajaxUrl('index.php?option=com_vikchannelmanager&task=whatsappmessaging.loadRemoteTemplate'); ?>",
                    {
                        waba: wabaId,
                        tmpl: tmplId,
                    },
                    (response) => {
                        resolve(response.template);
                    },
                    (error) => {
                        if (typeof error === 'string') {
                            error = {responseText: error};
                        }

                        reject(error.responseText || error.statusText || 'Connection lost!');
                    }
                );
            });
        }

        /**
         * Download media handle.
         */
        const downloadMediaHandle = (mediaHandle) => {
            return new Promise((resolve, reject) => {
                // make request to load template
                VBOCore.doAjax(
                    "<?php echo VikChannelManager::ajaxUrl('index.php?option=com_vikchannelmanager&task=whatsappmessaging.downloadMediaHandle'); ?>",
                    {
                        media_handle: mediaHandle,
                    },
                    (response) => {
                        resolve(response);
                    },
                    (error) => {
                        if (typeof error === 'string') {
                            error = {responseText: error};
                        }

                        reject(error.responseText || error.statusText || 'Connection lost!');
                    }
                );
            });
        }

        /**
         * Refreshes the WhatsApp media handle for an already uploaded file.
         */
        const refreshMediaHandle = (wabaId, mediaUri) => {
            return new Promise((resolve, reject) => {
                // make request to load template
                VBOCore.doAjax(
                    "<?php echo VikChannelManager::ajaxUrl('index.php?option=com_vikchannelmanager&task=whatsappmessaging.refreshMediaHandle'); ?>",
                    {
                        account_id: wabaId,
                        media: mediaUri,
                    },
                    (response) => {
                        resolve(response);
                    },
                    (error) => {
                        if (typeof error === 'string') {
                            error = {responseText: error};
                        }

                        reject(error.responseText || error.statusText || 'Connection lost!');
                    }
                );
            });
        }

        VBOCore.DOMLoaded(() => {

            /**
             * Start template management.
             */
            const startConfigBtn = document.querySelector('.vcm-macc-start-config');
            startConfigBtn.addEventListener('click', () => {
                // change section title
                document.querySelector('.vcm-wa-newconfig-box').querySelector('legend.adminlegend').innerHTML = '<?php VikBookingIcons::e('palette'); ?> ' + Joomla.JText._('VCM_NEW_CONFIGURATION') + ' - ' + Joomla.JText._('VCM_MESSAGING_TMPL_MODELS');

                // hide start panel
                document.querySelector('.vcm-macc-start-config-wrap').style.display = 'none';
                // show models picker
                document.getElementById('vcm-macc-start-model-picker').style.display = '';

                // auto-scroll to the models box
                document.querySelector('.vcm-wa-newconfig-box').scrollIntoView({
                    behavior: 'smooth',
                    block: 'start',
                });
            });

            /**
             * Cancel template management.
             */
            document.querySelector('.vcm-cancel-newtpl').addEventListener('click', () => {
                document.querySelector('.vcm-macc-new-config').style.display = 'none';
                // hide preview box
                document.querySelector('.vcm-wa-preview-box').style.display = 'none';
                // hide models picker
                document.getElementById('vcm-macc-start-model-picker').style.display = 'none';

                // display start button container
                startConfigBtn.closest('.vcm-macc-start-config-wrap').style.display = '';
            });

            /**
             * All listings toggle button.
             */
            const newConfigListingsToggleBtn = document.querySelector('input[type="checkbox"][name*="all_listings"]')
            newConfigListingsToggleBtn.addEventListener('change', () => {
                let listingsFilterEl = document.querySelector('.vcm-param-container[data-type="new-config-listings"]');
                if (newConfigListingsToggleBtn.checked) {
                    listingsFilterEl.style.display = 'none';
                } else {
                    listingsFilterEl.style.display = '';
                }
            });

            /**
             * CTA URL toggle button.
             */
            const newConfigUrlToggleBtn = document.querySelector('input[type="checkbox"][name="tplconfig[button_url]"]')
            newConfigUrlToggleBtn.addEventListener('change', () => {
                let ctaBtnTypeEl = document.querySelector('.vcm-param-container[data-type="new-config-btnurltype"]');
                let ctaBtnTextEl = document.querySelector('.vcm-param-container[data-type="new-config-btnurltext"]');

                if (newConfigUrlToggleBtn.checked) {
                    ctaBtnTypeEl.style.display = '';
                    ctaBtnTextEl.style.display = '';
                } else {
                    ctaBtnTypeEl.style.display = 'none';
                    ctaBtnTextEl.style.display = 'none';
                }
                VBOCore.emitEvent('vcm-wa-tpl-preview-update');
            });

            /**
             * CTA URL type select.
             */
            const newConfigUrlTypeSelect = document.querySelector('select[name="tplconfig[button_url_type]"]')
            newConfigUrlTypeSelect.addEventListener('change', () => {
                if (newConfigUrlTypeSelect.value === '{{booking}}') {
                    document.querySelector('input[name="tplconfig[button_url_txt]').value = 'Booking Details';
                } else if (newConfigUrlTypeSelect.value === '{{precheckin}}') {
                    document.querySelector('input[name="tplconfig[button_url_txt]').value = 'Pre Check-in';
                } else {
                    document.querySelector('input[name="tplconfig[button_url_txt]').value = 'More Details';
                }

                if (newConfigUrlTypeSelect.value === 'custom') {
                    document.querySelector('.vcm-param-container[data-type="new-config-btnurltype-custom"]').style.display = '';
                    document.querySelector('input[name="tplconfig[button_url_type_custom]"]').focus();
                } else {
                    document.querySelector('.vcm-param-container[data-type="new-config-btnurltype-custom"]').style.display = 'none';
                    document.querySelector('input[name="tplconfig[button_url_type_custom]"]').value = '';
                }
                
                VBOCore.emitEvent('vcm-wa-tpl-preview-update');
            });

            /**
             * Phone number toggle button.
             */
            const newConfigPhoneToggleBtn = document.querySelector('input[type="checkbox"][name="tplconfig[button_phone]"]')
            newConfigPhoneToggleBtn.addEventListener('change', () => {
                let phoneBtnValueEl = document.querySelector('.vcm-param-container[data-type="new-config-btnphonetel"]');
                let phoneBtnTextEl = document.querySelector('.vcm-param-container[data-type="new-config-btnphonetext"]');

                if (newConfigPhoneToggleBtn.checked) {
                    phoneBtnValueEl.style.display = '';
                    phoneBtnTextEl.style.display = '';
                    document.querySelector('input[name="tplconfig[button_phone_tel]"]').focus();
                } else {
                    phoneBtnValueEl.style.display = 'none';
                    phoneBtnTextEl.style.display = 'none';
                }
                VBOCore.emitEvent('vcm-wa-tpl-preview-update');
            });

            /**
             * Switch header type (text/media).
             */
            document.querySelectorAll('input[type="radio"][name="tplconfig[tpl_header_type]"]').forEach((radioEl) => {
                radioEl.addEventListener('change', () => {
                    let mediaType = radioEl.value;
                    let headerTextEl = document.querySelector('.vcm-param-container[data-header-type="text"]');
                    let headerMediaEl = document.querySelector('.vcm-param-container[data-header-type="media"]');
                    let mediaWrapEl = radioEl.closest('.vcm-param-setting-radio-el');

                    document.querySelectorAll('.vcm-param-setting-radio-el[data-type]').forEach((el) => el.setAttribute('data-checked', 0));
                    radioEl.closest('.vcm-param-setting-radio-el[data-type]').setAttribute('data-checked', 1);

                    if (mediaType === 'text') {
                        headerTextEl.style.display = '';
                    } else {
                        headerTextEl.style.display = 'none';
                    }

                    if (mediaType === 'media') {
                        headerMediaEl.style.display = '';
                    } else {
                        headerMediaEl.style.display = 'none';
                    }

                    VBOCore.emitEvent('vcm-wa-tpl-preview-update');
                });
            });

            /**
             * Media file upload.
             */
            const uploadArea  = document.querySelector('.vcm-media-upload-area');
            const uploadInput = document.querySelector('.vcm-media-upload-input');
            const uploadClick = document.querySelector('.vcm-media-upload-drag a');
            const uploadFinfo = document.querySelector('.vcm-media-upload-file-info');

            const uploadMediaFile = async (file) => {
                // restart initial values
                uploadArea.classList.remove('success', 'failed');
                uploadFinfo.textContent = '';
                uploadFinfo.style.display = 'none';

                let currentAccount = document.querySelector('select[name="tplconfig[account_phone]"]')?.value;
                if (!currentAccount) {
                    alert('Please select a business account.');
                    return;
                }

                let accountData = currentAccount.split('__');

                uploadArea.classList.add('uploading');
                uploadFinfo.textContent = 'Uploading...';
                uploadFinfo.style.display = '';

                let formData = new FormData();
                formData.append('media', file);
                formData.append('scope', 'message_template');
                formData.append('account_id', accountData[0]);
                formData.append('phone_id', accountData[1]);

                try {
                    let response = await fetch('<?php echo VikChannelManager::ajaxUrl('index.php?option=com_vikchannelmanager&task=whatsappmessaging.uploadMediaHandle'); ?>', {
                        method: 'POST',
                        headers: {
                            'X-CSRF-Token': '<?php echo JSession::getFormToken(); ?>',
                        },
                        body: formData,
                    });

                    if (!response.ok) {
                        let resultError = await response.text().catch(() => null);
                        throw new Error(resultError || 'Upload failed. Please try again.');
                    }

                    let result = await response.json().catch(() => null);

                    document.querySelector('input[name="tplconfig[tpl_header_media_url]"]').value = result.url;
                    document.querySelector('input[name="tplconfig[tpl_header_media_handle]"]').value = result.handle;
                    document.querySelector('input[name="tplconfig[tpl_header_media_mime]"]').value = result.mime_type;
                    document.querySelector('input[name="tplconfig[tpl_header_media_format]"]').value = result.media_format;

                    uploadArea.classList.remove('uploading');
                    uploadArea.classList.add('success');
                    uploadFinfo.textContent = file.name;
                } catch (error) {
                    document.querySelector('input[name="tplconfig[tpl_header_media_url]"]').value = '';
                    document.querySelector('input[name="tplconfig[tpl_header_media_handle]"]').value = '';
                    document.querySelector('input[name="tplconfig[tpl_header_media_mime]"]').value = '';
                    document.querySelector('input[name="tplconfig[tpl_header_media_format]"]').value = '';

                    uploadArea.classList.remove('uploading');
                    uploadArea.classList.add('failed');
                    uploadFinfo.textContent = error;
                }

                VBOCore.emitEvent('vcm-wa-tpl-preview-update');
            };

            uploadClick.addEventListener('click', (e) => {
                e.stopPropagation();
                e.preventDefault();
                uploadInput.click();
            });

            uploadInput.addEventListener('change', () => {
                if (uploadInput.files.length) {
                    uploadMediaFile(uploadInput.files[0]);
                }
            });

            uploadArea.addEventListener('dragover', (e) => {
                e.preventDefault();
                uploadArea.classList.add('dragover');
            });

            uploadArea.addEventListener('dragleave', () => {
                uploadArea.classList.remove('dragover');
            });

            uploadArea.addEventListener('drop', (e) => {
                e.preventDefault();
                uploadArea.classList.remove('dragover');
                if (e.dataTransfer.files.length) {
                    uploadMediaFile(e.dataTransfer.files[0]);
                }
            });

            /**
             * Text-area input event.
             */
            const textAreaEl = document.querySelector('textarea.vcm-message-tpl-cont');
            textAreaEl.addEventListener('input', () => {
                let currentText = textAreaEl.value;

                // inform other listeners that the editor value has changed
                VBOCore.emitEvent('vcm-wa-tpl-editor-update', {text: currentText});

                // fire preview update
                VBOCore.emitEvent('vcm-wa-tpl-preview-update');
            });
            // trigger event upon page loading
            textAreaEl.dispatchEvent(new Event('input'));

            /**
             * Header text input event.
             */
            document.querySelector('input[name="tplconfig[tpl_header_text]"]').addEventListener('input', () => {
                VBOCore.emitEvent('vcm-wa-tpl-preview-update');
            });

            /**
             * Footer text input event.
             */
            document.querySelector('input[name="tplconfig[tpl_footer]"]').addEventListener('input', () => {
                VBOCore.emitEvent('vcm-wa-tpl-preview-update');
            });

            /**
             * CTA button text input event.
             */
            document.querySelector('input[name="tplconfig[button_url_txt]"]').addEventListener('input', () => {
                VBOCore.emitEvent('vcm-wa-tpl-preview-update');
            });

            /**
             * Phone button text input event.
             */
            document.querySelector('input[name="tplconfig[button_phone_txt]"]').addEventListener('input', () => {
                VBOCore.emitEvent('vcm-wa-tpl-preview-update');
            });

            /**
             * Template name blur event for normalization.
             */
            const tplNameEl = document.querySelector('input[name="tplconfig[tpl_name]"]');
            tplNameEl.addEventListener('blur', () => {
                tplNameEl.value = String(tplNameEl.value).toLowerCase().replaceAll(' ', '_').replace(/[^a-z_0-9]/g, '');
            });

            /**
             * Save (or update) and submit template for review.
             */
            const saveNSubmitEl = document.querySelector('.vcm-savesubmit-tpl');
            saveNSubmitEl.addEventListener('click', (event) => {
                // make sure we don't have unsupported tags
                if (document.querySelector('.vcm-wa-tpl-prevw-message .unsupported-tag')) {
                    alert('Unsupported tag parameters detected in the message template. Please remove or change them.');
                    return false;
                }

                let loadingCls = '<?php echo VikBookingIcons::i('circle-notch', 'fa-spin fa-fw'); ?>';
                let resetCls = '<?php echo VikBookingIcons::i('paper-plane'); ?>';
                let btnIconEl = saveNSubmitEl.querySelector('i');
                btnIconEl.setAttribute('class', '');
                btnIconEl.classList.add(...loadingCls.split(' '));
                saveNSubmitEl.disabled = true;

                VBOCore.doAjax(
                    "<?php echo VikChannelManager::ajaxUrl('index.php?option=com_vikchannelmanager&task=whatsappmessaging.saveSubmitMessageTemplate'); ?>",
                    {
                        data: {
                            account_phone_id:        document.querySelector('select[name="tplconfig[account_phone]"]')?.value,
                            all_listings:            document.querySelector('input[name="tplconfig[all_listings]"]')?.checked ? 1 : 0,
                            listing_ids:             Array.from(document.querySelector('select[name="tplconfig[listing_ids][]"]').options).filter(opt => opt.selected).map(opt => opt.value),
                            lang_code:               document.querySelector('select[name="tplconfig[lang_code]"]')?.value,
                            tpl_name:                document.querySelector('input[name="tplconfig[tpl_name]"]')?.value,
                            tpl_category:            document.querySelector('input[name="tplconfig[tpl_category]"]')?.value,
                            tpl_header_type:         document.querySelector('input[name="tplconfig[tpl_header_type]"]:checked')?.value,
                            tpl_header_text:         document.querySelector('input[name="tplconfig[tpl_header_text]"]')?.value,
                            tpl_header_media_url:    document.querySelector('input[name="tplconfig[tpl_header_media_url]"]')?.value,
                            tpl_header_media_handle: document.querySelector('input[name="tplconfig[tpl_header_media_handle]"]')?.value,
                            tpl_header_media_mime:   document.querySelector('input[name="tplconfig[tpl_header_media_mime]"]')?.value,
                            tpl_header_media_format: document.querySelector('input[name="tplconfig[tpl_header_media_format]"]')?.value,
                            tpl_body:                document.querySelector('textarea[name="tplconfig[tpl_body]"]')?.value,
                            tpl_footer:              document.querySelector('input[name="tplconfig[tpl_footer]"]')?.value,
                            tpl_button_url:          document.querySelector('input[name="tplconfig[button_url]"]')?.checked ? 1 : 0,
                            tpl_button_url_type:     document.querySelector('select[name="tplconfig[button_url_type]"]')?.value,
                            tpl_button_url_custom:   document.querySelector('input[name="tplconfig[button_url_type_custom]"]')?.value,
                            tpl_button_url_txt:      document.querySelector('input[name="tplconfig[button_url_txt]"]')?.value,
                            tpl_button_phone:        document.querySelector('input[name="tplconfig[button_phone]"]')?.checked ? 1 : 0,
                            tpl_button_phone_tel:    document.querySelector('input[name="tplconfig[button_phone_tel]"]')?.value,
                            tpl_button_phone_txt:    document.querySelector('input[name="tplconfig[button_phone_txt]"]')?.value,
                        },
                        tpl_id: document.querySelector('input[name="tplconfig[tpl_id]"]')?.value || null,
                        config_id: document.querySelector('input[name="tplconfig[config_id]"]')?.value || null,
                        import: shouldImport ? 1 : 0,
                    },
                    (response) => {
                        // reload the page
                        location.reload();
                    },
                    (error) => {
                        // display error
                        alert(error.responseText || error);
                        // restore initial state
                        saveNSubmitEl.disabled = false;
                        btnIconEl.setAttribute('class', '');
                        btnIconEl.classList.add(...resetCls.split(' '));
                    }
                );
            });

            /**
             * Import template.
             */
            const importConfigBtn = document.querySelector('.vcm-macc-import-config');
            importConfigBtn.addEventListener('click', () => {
                // build modal buttons
                const cancelBtn = document.createElement('button');
                cancelBtn.setAttribute('type', 'button');
                cancelBtn.classList.add('btn');
                cancelBtn.innerText = <?php echo json_encode(JText::_('VBANNULLA')); ?>;
                cancelBtn.addEventListener('click', () => {
                    VBOCore.emitEvent('vcm-messaging-tmpl-import-dismiss');
                });

                const applyBtn = document.createElement('button');
                applyBtn.setAttribute('type', 'button');
                applyBtn.classList.add('btn', 'btn-success');
                applyBtn.innerText = <?php echo json_encode(JText::_('VCM_IMPORT')); ?>;
                applyBtn.style.display = 'none';
                applyBtn.disabled = true;
                applyBtn.addEventListener('click', (e) => {
                    const radio = document.querySelector('input[name="tmpl_importable_id"]:checked');

                    const wabaId = radio.closest('[data-account-id]').getAttribute('data-account-id');
                    const tmplId = radio.value;

                    // start loading animation
                    VBOCore.emitEvent('vcm-messaging-tmpl-import-loading');
                    applyBtn.disabled = true;

                    loadRemoteTemplate(wabaId, tmplId).then((template) => {
                        // auto-dismiss modal
                        VBOCore.emitEvent('vcm-messaging-tmpl-import-dismiss');

                        const components = {};

                        (template.components || []).forEach((comp) => {
                            switch (comp.type.toUpperCase()) {
                                case 'HEADER':
                                    components.header = {
                                        format: comp.format.toLowerCase(),
                                    };

                                    switch (comp.format.toUpperCase()) {
                                        case 'TEXT':
                                            components.header.content = comp.text;
                                            break;

                                        case 'LOCATION':
                                            components.header.content = '📍Location';
                                            break;

                                        default:
                                            components.header.content = ''; // URL to original file
                                            components.header.handle = comp.example.header_handle[0];
                                            components.header.mime = ''; // file MIME type
                                    }
                                    break;

                                case 'BODY':
                                case 'FOOTER':
                                    components[comp.type.toLowerCase()] = {
                                        format: 'text',
                                        content: comp.text,
                                    };
                                    break;

                                case 'BUTTONS':
                                    components.buttons = {};

                                    comp.buttons.forEach((btn) => {
                                        switch (btn.type.toUpperCase()) {
                                            case 'URL':
                                                components.buttons.url = {
                                                    enabled: true,
                                                    content: btn.text,
                                                    value: btn.url,
                                                };
                                                break;

                                            case 'PHONE_NUMBER':
                                                components.buttons.phone = {
                                                    enabled: true,
                                                    content: btn.text,
                                                    value: btn.phone_number,
                                                };
                                                break;
                                        }
                                    });
                                    break;
                            }
                        });

                        const formData = {
                            id: template.id,
                            name: template.name,
                            lang_code: template.language,
                            category: template.category,
                            // get first option matching the selected WABA ID
                            account_phone: document.getElementById('tplconfig-account-phone-select').querySelector('option[value^="' + wabaId + '__"]')?.value,
                            components: components,
                        };

                        // open management form
                        editMessagingTemplate(null, formData, 'import');

                        if (components?.header?.handle) {
                            let uploadArea  = document.querySelector('.vcm-media-upload-area');
                            let uploadFinfo = document.querySelector('.vcm-media-upload-file-info');

                            uploadArea.classList.remove('success');
                            uploadArea.classList.add('uploading');
                            uploadFinfo.textContent = 'Downloading...';

                            // download media file locally
                            downloadMediaHandle(components.header.handle).then(async (media) => {
                                // update hidden fields
                                document.querySelector('input[name="tplconfig[tpl_header_media_url]"]').value = media.url;
                                document.querySelector('input[name="tplconfig[tpl_header_media_mime]"]').value = media.mime;

                                // refresh media handle as the file hasn't been actually uploaded
                                const refresh = await refreshMediaHandle(wabaId, media.url);

                                // refresh media handle as well
                                document.querySelector('input[name="tplconfig[tpl_header_media_handle]"]').value = refresh.handle;

                                // update contents
                                uploadArea.classList.remove('uploading');
                                uploadArea.classList.add('success');
                                uploadFinfo.textContent = media.name;

                                // refresh preview
                                VBOCore.emitEvent('vcm-wa-tpl-preview-update');
                            }).catch((error) => {
                                console.warn('Media download failed.', error);

                                // reset values
                                document.querySelector('input[name="tplconfig[tpl_header_media_url]"]').value = '';
                                document.querySelector('input[name="tplconfig[tpl_header_media_mime]"]').value = '';
                                document.querySelector('input[name="tplconfig[tpl_header_media_handle]"]').value = '';
                                document.querySelector('input[name="tplconfig[tpl_header_media_format]"]').value = '';

                                // update contents
                                uploadArea.classList.remove('uploading');
                                uploadArea.classList.add('failed');
                                uploadFinfo.textContent = error;

                                // refresh preview
                                VBOCore.emitEvent('vcm-wa-tpl-preview-update');
                            });
                        }
                    }).catch((error) => {
                        alert(error);

                        // stop loading animation
                        VBOCore.emitEvent('vcm-messaging-tmpl-import-loading');
                        applyBtn.disabled = false;
                    });
                });

                // display modal
                const modal = VBOCore.displayModal({
                    suffix: 'vcm-messaging-tmpl-import',
                    extra_class: 'vbo-modal-rounded vbo-modal-dialog',
                    title: <?php echo json_encode(JText::_('VCM_IMPORT')); ?>,
                    lock_scroll: true,
                    footer_left: cancelBtn,
                    footer_right: applyBtn,
                    loading_event: 'vcm-messaging-tmpl-import-loading',
                    dismiss_event: 'vcm-messaging-tmpl-import-dismiss',
                });

                // start loading animation
                VBOCore.emitEvent('vcm-messaging-tmpl-import-loading');

                // load templates
                loadRemoteTemplates().then((templates) => {
                    // filter the templates to preserve only the ones that haven't been imported yet
                    templates = templates.filter((tmpl) => {
                        // preserve only if the DOM doesn't contain an element with matching parameters
                        return !document.querySelector(`.vcm-wa-tpl-conf-wrap[data-wa-acc-id="${tmpl.account_id}"][data-wa-tpl-name="${tmpl.name}"][data-wa-tpl-lang="${tmpl.language}"]`);
                    });

                    let modalBody;

                    if (templates.length) {
                        // create modal body list
                        modalBody = document.createElement('div');
                        modalBody.className = 'vcm-messaging-tmpl-import-body';

                        templates.forEach((tmpl) => {
                            let statusStyle = 'warning';

                            if (tmpl.status.toUpperCase() === 'APPROVED') {
                                statusStyle = 'success';
                            } else if (['REJECTED', 'DISABLED'].includes(tmpl.status.toUpperCase())) {
                                statusStyle = 'error';
                            }

                            // create template record
                            const tmplEl = document.createElement('label');
                            tmplEl.className = 'vcm-messaging-tmpl-importable' + (statusStyle === 'success' ? '' : ' disabled');
                            tmplEl.setAttribute('data-account-id', tmpl.account_id);
                            tmplEl.setAttribute('for', 'tmpl-radio-' + tmpl.id);

                            // create selectable radio node
                            const pickerEl = document.createElement('input');
                            pickerEl.setAttribute('type', 'radio');
                            pickerEl.setAttribute('name', 'tmpl_importable_id');
                            pickerEl.setAttribute('id', 'tmpl-radio-' + tmpl.id);
                            pickerEl.setAttribute('value', tmpl.id);
                            pickerEl.disabled = tmpl.status.toUpperCase() !== 'APPROVED';
                            tmplEl.append(pickerEl);

                            pickerEl.addEventListener('click', (event) => {
                                applyBtn.style.display = '';
                                applyBtn.disabled = false;

                                document.querySelector('.vcm-messaging-tmpl-importable.selected')?.classList?.remove('selected');
                                tmplEl.classList.add('selected');
                            });

                            // create name/category wrapper
                            const tmplMainEl = document.createElement('div');
                            tmplMainEl.className = 'tmpl-imp-main';
                            tmplEl.append(tmplMainEl);

                            // create name node
                            const tmplNameEl = document.createElement('div');
                            tmplNameEl.className = 'tmpl-imp-name';
                            tmplNameEl.innerText = tmpl.name;
                            tmplMainEl.append(tmplNameEl);

                            // create category node
                            const tmplCatEl = document.createElement('div');
                            tmplCatEl.className = 'tmpl-imp-category';
                            tmplCatEl.innerText = tmpl.category;
                            tmplMainEl.append(tmplCatEl);

                            // create status node
                            const tmplStatusEl = document.createElement('div');
                            tmplStatusEl.className = 'tmpl-imp-status';
                            tmplStatusEl.innerHTML = `<span class="badge badge-${statusStyle}">${tmpl.status.replace(/_/g, ' ')}</span>`;
                            tmplEl.append(tmplStatusEl);

                            const langMatches = (tmpl.langtag || tmpl.language).match(/^[a-z]{2,3}[\-_]([a-z]{2,2})$/i);
                            let code2 = tmpl.language.substr(0, 2);

                            if (langMatches) {
                                // we have a langtag, extract country
                                code2 = langMatches[1];
                            }

                            // create language node
                            const tmplLangEl = document.createElement('img');
                            tmplLangEl.src = '<?php echo VCM_ADMIN_URI; ?>assets/css/flags/' + code2.toLowerCase() + '.png';
                            tmplLangEl.style.maxWidth = '20px';
                            tmplEl.append(tmplLangEl);

                            // append template to modal list
                            modalBody.append(tmplEl);
                        });
                    } else {
                        // no available templates
                        modalBody = document.createElement('p');
                        modalBody.className = 'warn';
                        modalBody.innerText = Joomla.JText._('JGLOBAL_NO_MATCHING_RESULTS');
                    }

                    // append templates to modal body
                    (modal[0] || modal).append(modalBody);

                    // stop loading animation
                    VBOCore.emitEvent('vcm-messaging-tmpl-import-loading');
                }).catch((error) => {
                    alert(error);

                    // auto-dismiss modal
                    VBOCore.emitEvent('vcm-messaging-tmpl-import-dismiss');
                });
            });

            w.waEditor = new VCMWhatsAppEditor(document.getElementById('tplconfig-body-textarea'));

            // register AI editor tool
            w.waEditor.register('ai', () => {
                // render modal widget
                VBOCore.handleDisplayWidgetNotification({
                    widget_id: 'aitools',
                }, {
                    scope: 'writer',
                    // prompt: {
                    //     message: 'Write something...',
                    //     submit: 0,
                    // },
                    modal_options: {
                        suffix: 'vcm-ai-tools-writer-helper',
                        title: Joomla.JText._('VCM_AI_ASSISTANT'),
                        lock_scroll: true,
                        enlargeable: false,
                        // do NOT replace "vbo-" with "vcm-"
                        dismiss_event: 'vbo-ai-tools-writer-content-picked',
                        onDimiss: () => {
                            VBOCore.emitEvent('vbo-ai-tools-writer-content-dismissed');
                        },
                    },
                });
            });

            // observe AI gen picked event
            document.addEventListener('vbo-ai-tools-writer-content-picked', (event) => {
                // replace editor value with generated content
                w.waEditor.setValue(event.detail.original);
            });

            /**
             * Editor buttons.
             */
            document.querySelectorAll('.vcm-textarea-toolbar a[data-role]').forEach((btn) => {
                btn.addEventListener('click', (event) => {
                    waEditor.execute(btn.getAttribute('data-role'));
                });
            });

            <?php if ($this->aiSupported): ?>
                /**
                 * Translate fields on language change.
                 */
                document.getElementById('tplconfig-lang-code-select').addEventListener('change', (event) => {
                    // get selected language (text)
                    const langNativeName = event.target.selectedOptions[0].text;

                    // define list of translatable fields
                    const translatableFields = [
                        'tplconfig-header-text-input',
                        'tplconfig-body-textarea',
                        'tplconfig-button-url-text',
                        'tplconfig-button-phone-text',
                    ];

                    translatableFields.forEach((fieldId) => {
                        const field = document.getElementById(fieldId);

                        // do not translate in case the value is empty
                        if (!field.value) {
                            return false;
                        }

                        let prevValue = field.value;

                        field.value = '';
                        field.readOnly = true;
                        field.setAttribute('placeholder', Joomla.JText._('VCM_TRANSLATING'));

                        aiTranslate(prevValue, langNativeName).then((translation) => {
                            // update field value with received translation
                            field.value = translation;

                            // trigger input event on text-area to update the preview
                            document.querySelector('textarea[name="tplconfig[tpl_body]"]').dispatchEvent(new Event('input'));
                        }).catch((error) => {
                            // restore previous value
                            field.value = prevValue;

                            // do not warn the user in case of failures
                            console.warn(error)
                        }).finally(() => {
                            field.readOnly = false;
                            field.setAttribute('placeholder', '');
                        });
                    });
                });
            <?php endif; ?>
        });
    })(jQuery, window);
</script>