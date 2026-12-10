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

<div class="vcm-wa-tpl-prevw-container">
    <div class="vcm-wa-tpl-prevw-container-inner">
        <div class="vcm-wa-tpl-prevw-content">
            <div class="vcm-wa-tpl-prevw-content-inner">
                <div class="vcm-wa-tpl-prevw-content-body">
                    <div class="vcm-wa-tpl-prevw-header">
                        <?php echo VikBooking::getFrontTitle(); ?>
                    </div>
                    <div class="vcm-wa-tpl-prevw-message">
                        ...
                    </div>
                    <div class="vcm-wa-tpl-prevw-footer">
                        <span class="vcm-wa-tpl-prevw-footer-lbl"><?php echo VikBooking::getFrontTitle(); ?></span>
                        <span class="vcm-wa-tpl-prevw-footer-time"><?php echo date('H:i'); ?></span>
                    </div>
                </div>
                <div class="vcm-wa-tpl-prevw-action cta-url" style="display: none;">
                    <a href="javascript:void(0)"><?php VikBookingIcons::e('external-link'); ?> <span>Booking Details</span></a>
                </div>
                <div class="vcm-wa-tpl-prevw-action cta-phone" style="display: none;">
                    <a href="javascript:void(0)"><?php VikBookingIcons::e('phone'); ?> <span>Call us</span></a>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    (function() {
        'use strict';

        const tagsMockup = <?php echo json_encode($this->tagsMockup); ?>;

        const locationMockup = {
            name: <?php echo json_encode(VikBooking::getFrontTitle()); ?>,
            address: 'Main Street Area 10, City 00001, RM',
            image: '<?php echo VCM_ADMIN_URI . 'assets/css/images/map-placeholder.jpg'; ?>',
        };

        const locationStaticPreviewImage = '<?php echo VCM_ADMIN_URI . 'assets/css/images/map-placeholder.jpg'; ?>';

        VBOCore.DOMLoaded(() => {
            let currentHeaderType = null;
            let currentMediaFormat = null;

            /**
             * Update template message preview.
             */
            const tplPreviewEl = document.querySelector('.vcm-wa-tpl-prevw-container');
            document.addEventListener('vcm-wa-tpl-preview-update', VBOCore.debounceEvent(() => {
                // update time
                let dt = new Date;
                tplPreviewEl.querySelector('.vcm-wa-tpl-prevw-footer-time').textContent = dt.toLocaleTimeString([], {hour: '2-digit', minute: '2-digit'});

                // header text or media
                let headerType = document.querySelector('input[name="tplconfig[tpl_header_type]"]:checked')?.value || '';
                let previewHeader = tplPreviewEl.querySelector('.vcm-wa-tpl-prevw-header');

                if (currentHeaderType != headerType) {
                    previewHeader.innerHTML = '';
                }

                currentHeaderType = headerType;

                if (headerType === 'media') {
                    // detect media format
                    let previewMediaMime = document.querySelector('input[name="tplconfig[tpl_header_media_mime]"]')?.value;
                    let previewMediaFormat = document.querySelector('input[name="tplconfig[tpl_header_media_format]"]')?.value;
                    let previewHeaderUrl = document.querySelector('input[name="tplconfig[tpl_header_media_url]"]')?.value;

                    if (currentMediaFormat != previewMediaFormat) {
                        previewHeader.innerHTML = '';
                    }

                    currentMediaFormat = previewMediaFormat;

                    // parse media details
                    if (previewHeaderUrl) {
                        // we've got a media file to render
                        if (previewMediaFormat === 'image') {
                            // image
                            let currentPreviewUrl = previewHeader.querySelector('img');
                            if (!currentPreviewUrl || currentPreviewUrl.getAttribute('src') != previewHeaderUrl) {
                                if (currentPreviewUrl) {
                                    currentPreviewUrl.setAttribute('src', previewHeaderUrl);
                                } else {
                                    let previewImgEl = document.createElement('img');
                                    previewImgEl.setAttribute('src', previewHeaderUrl);
                                    previewHeader.append(previewImgEl);
                                }
                            }
                        } else if (previewMediaFormat === 'video') {
                            // video
                            let currentPreviewUrl = previewHeader.querySelector('source');
                            if (!currentPreviewUrl || (currentPreviewUrl.getAttribute('src') || currentPreviewUrl?.src) != previewHeaderUrl) {
                                let previewVideoEl;

                                if (!currentPreviewUrl) {
                                    previewVideoEl = document.createElement('video');
                                    previewVideoEl.controls = true;    
                                } else {
                                    previewVideoEl = previewHeader.querySelector('video');
                                    currentPreviewUrl.remove();
                                }
                                
                                let previewSourceEl = document.createElement('source');
                                previewSourceEl.src = previewHeaderUrl;
                                previewSourceEl.type = previewMediaMime;
                                previewVideoEl.append(previewSourceEl);
                                previewHeader.append(previewVideoEl);
                            }
                        } else {
                            // document (generic link to file)
                            let currentPreviewUrl = previewHeader.querySelector('a');
                            if (!currentPreviewUrl || currentPreviewUrl.getAttribute('href') != previewHeaderUrl) {
                                if (currentPreviewUrl) {
                                    currentPreviewUrl.setAttribute('href', previewHeaderUrl);
                                } else {
                                    let previewDocEl = document.createElement('div');
                                    previewDocEl.classList.add('vcm-wa-tpl-prevw-header-doc');
                                    previewHeader.append(previewDocEl);

                                    let previewDocIcon = document.createElement('i');
                                    previewDocIcon.className = '<?php echo VikBookingIcons::i('file-pdf'); ?>';
                                    previewDocEl.append(previewDocIcon);

                                    let previewDocFile = document.createElement('strong');
                                    previewDocFile.textContent = previewHeaderUrl.split('/').pop();
                                    previewDocEl.append(previewDocFile);

                                    let previewDocLink = document.createElement('a');
                                    previewDocLink.setAttribute('href', previewHeaderUrl);
                                    previewDocLink.setAttribute('target', '_blank');
                                    previewDocLink.innerHTML = '<?php VikBookingIcons::e('arrow-alt-circle-down'); ?>';
                                    previewDocEl.append(previewDocLink);
                                }
                            }
                        }
                    } else {
                        previewHeader.innerHTML = '';
                    }
                } else if (headerType === 'text') {
                    // text
                    const textSpan = document.createElement('span');
                    textSpan.textContent = document.querySelector('input[name="tplconfig[tpl_header_text]"]')?.value || '';

                    previewHeader.innerHTML = '';
                    previewHeader.append(textSpan);
                } else if (headerType === 'location') {
                    previewHeader.querySelector('span')?.remove();

                    // display map, only in case it hasn't been added yet
                    if (!previewHeader.querySelector('.location-preview')) {
                        let previewLocationEl = document.createElement('div');
                        previewLocationEl.classList.add('location-preview');

                        let locationImageEl = document.createElement('img');
                        locationImageEl.setAttribute('src', locationMockup.image);
                        previewLocationEl.append(locationImageEl);

                        let locationAddrEl = document.createElement('div');
                        locationAddrEl.classList.add('location-details');
                        locationAddrEl.innerHTML = `<strong>${locationMockup.name}</strong><br><small>${locationMockup.address}</small>`;
                        previewLocationEl.append(locationAddrEl);

                        previewHeader.replaceChildren(previewLocationEl);
                    }
                } else if (!headerType) {
                    // no header
                    previewHeader.innerHTML = '';
                }

                // render WhatsApp markup
                let bodyText = VCMWhatsAppEditor.preview(
                    document.querySelector('textarea[name="tplconfig[tpl_body]"]')?.value || '...',
                    tagsMockup
                );

                // highlight as unsupported the tags left in the body
                bodyText = bodyText.replace(/{{[a-z0-9_\-]+}}/g, (tag) => {
                    return `<span class="unsupported-tag">${tag}</span>`;
                });

                // body text
                tplPreviewEl.querySelector('.vcm-wa-tpl-prevw-message').innerHTML = bodyText;

                // footer text
                tplPreviewEl.querySelector('.vcm-wa-tpl-prevw-footer-lbl').textContent = document.querySelector('input[name="tplconfig[tpl_footer]"]')?.value || '';

                // button URL
                let btnUrlComponentEl = tplPreviewEl.querySelector('.vcm-wa-tpl-prevw-action.cta-url');
                if (document.querySelector('input[name="tplconfig[button_url]"]')?.checked) {
                    btnUrlComponentEl.style.display = '';
                    btnUrlComponentEl.querySelector('span').textContent = document.querySelector('input[name="tplconfig[button_url_txt]"]')?.value || '';
                } else {
                    btnUrlComponentEl.style.display = 'none';
                }

                // button phone
                let btnTelComponentEl = tplPreviewEl.querySelector('.vcm-wa-tpl-prevw-action.cta-phone');
                if (document.querySelector('input[name="tplconfig[button_phone]"]')?.checked) {
                    btnTelComponentEl.style.display = '';
                    btnTelComponentEl.querySelector('span').textContent = document.querySelector('input[name="tplconfig[button_phone_txt]"]')?.value || '';
                } else {
                    btnTelComponentEl.style.display = 'none';
                }
            }, 250));

            // trigger upon page loaded
            VBOCore.emitEvent('vcm-wa-tpl-preview-update');
        });
    })();
</script>