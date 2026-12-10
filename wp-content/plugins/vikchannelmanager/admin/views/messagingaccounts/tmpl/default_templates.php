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

$templatesCount = 0;

JText::script('VCM_N_ITEMS');
JText::script('VCM_N_ITEMS_1');
JText::script('VCM_ALL_LISTINGS');
JText::script('VCM_N_LISTINGS');

?>

<?php echo $this->loadTemplate('templates_filters'); ?>

<div class="vcm-params-container vcm-macc-configs-list">
    
    <?php foreach ($this->messagingAccounts as $messagingAccount):
        $copyAccount = clone $messagingAccount;
        unset($copyAccount->settings['configurations']);
        ?>

        <?php foreach ($messagingAccount->settings as $tpl):
            // wrap the messaging account onto a registry
            $accountRegistry = VCMWhatsappTemplateParser::getInstance([
                'name' => $tpl['name'],
                'listings' => $tpl['listings'],
            ], $copyAccount);
            ?>

            <div
                class="vcm-wa-tpl-group-wrap"
                data-wa-acc-id="<?php echo $this->escape($accountRegistry->getAccountID()); ?>"
                data-wa-phone-id="<?php echo $this->escape($accountRegistry->getPhoneID()); ?>"
                data-wa-tpl-name="<?php echo $this->escape($accountRegistry->getName()); ?>"
                data-listings="<?php echo $this->escape(json_encode($accountRegistry->getListings())); ?>"
            >

                <div class="vcm-wa-tpl-group-main">
                    
                    <div class="vcm-wa-tpl-group-left">

                        <div class="vcm-wa-tpl-conf-el vcm-wa-tpl-conf-el-icn">
                            <span><?php VikBookingIcons::e('envelope'); ?></span>
                        </div>

                        <div class="vcm-wa-tpl-conf-el vcm-wa-tpl-conf-el-name">
                            <span class="vcm-wa-tpl-name"><?php echo $accountRegistry->getName(); ?></span>
                            <span class="vcm-wa-tpl-account"><?php echo $accountRegistry->getAccountName(); ?></span>
                        </div>
                    
                    </div>

                    <div class="vcm-wa-tpl-group-right">
                        
                        <div class="vcm-wa-tpl-conf-el vcm-wa-tpl-conf-el-rooms">
                            <span class="vcm-wa-tpl-listings"><?php
                            $listingIds = $accountRegistry->getListings();
                            if (!$accountRegistry->getListings()) {
                                echo JText::_('VCM_ALL_LISTINGS');
                            } elseif (count($listingIds) < 6) {
                                echo implode(', ', $accountRegistry->getListingNames());
                            } else {
                                echo JText::sprintf('VCM_N_LISTINGS', count($accountRegistry->getListings()));
                            }
                            ?></span>
                            &nbsp;
                            <a href="javascript:void(0)" class="configure-listings-link">
                                <?php VikBookingIcons::e('cog'); ?>
                            </a>
                        </div>

                    </div>

                </div>

                <div class="vcm-wa-tpl-group-records">

                    <?php
                    foreach ($tpl['configurations'] as $configIndex => $tplConfig) {
                        $templatesCount++;

                        // wrap the template message configuration onto a registry
                        $configRegistry = VCMWhatsappTemplateParser::getInstance($tplConfig, $copyAccount, $configIndex);
                        ?>
                        <div
                            class="vcm-wa-tpl-conf-wrap"
                            data-wa-acc-id="<?php echo $this->escape($configRegistry->getAccountID()); ?>"
                            data-wa-phone-id="<?php echo $this->escape($configRegistry->getPhoneID()); ?>"
                            data-wa-tpl-id="<?php echo $this->escape($configRegistry->getMetaID()); ?>"
                            data-wa-tpl-name="<?php echo $this->escape($configRegistry->getName()); ?>"
                            data-wa-tpl-lang="<?php echo $this->escape($configRegistry->getLanguageCode()); ?>"
                            data-wa-tpl-status="<?php echo $this->escape($configRegistry->getMetaStatus()); ?>"
                            data-config-id="<?php echo $this->escape($configRegistry->getConfigIndex()); ?>"
                        >

                            <div class="vcm-wa-tpl-conf-el vcm-wa-tpl-conf-el-flag">
                                <span class="flag-badge">
                                    <?php
                                    $langtag = (string) $configRegistry->getLanguageTag($this->knownLanguages);

                                    if (preg_match("/^[a-z]{2,3}[\-_]([a-z]{2,2})$/i", $langtag, $match)) {
                                        // we have a langtag, find the last match
                                        $code2 = end($match);
                                    } else {
                                        // use the given code (only 2 chars)
                                        $code2 = substr((string) $configRegistry->getLanguageCode(), 0, 2);
                                    }
                                    ?>
                                    <img src="<?php echo VCM_ADMIN_URI . 'assets/css/flags/' . strtolower($code2) . '.png'; ?>" title="<?php echo $this->escape($this->knownLanguages[$langtag]['name'] ?? $code2); ?>" class="hasTooltip" style="max-width: 20px;" />
                                </span>
                            </div>

                            <div class="vcm-wa-tpl-conf-el vcm-wa-tpl-conf-el-txt">
                                <span><?php echo $configRegistry->getBodyText(); ?></span>
                            </div>

                            <div class="vcm-wa-tpl-conf-el vcm-wa-tpl-conf-el-langstatus">
                                <?php
                                if ($configRegistry->isApproved()) {
                                    $badgeStatusClass = 'success';
                                } else if ($configRegistry->isRejected()) {
                                    $badgeStatusClass = 'error';
                                } else {
                                    $badgeStatusClass = 'warning';
                                }
                                ?>
                                <span class="vcm-wa-tpl-status">
                                    <span class="badge badge-<?php echo $this->escape($badgeStatusClass); ?>">
                                        <?php echo str_replace('_', ' ', $configRegistry->getMetaStatus()); ?>
                                    </span>
                                </span>
                                
                                <span class="vcm-wa-tpl-lang">
                                    <a href="javascript:void(0)" class="hasTooltip" title="<?php echo $this->escape(JText::_('VCM_TRANSLATE')); ?>">
                                        <?php VikBookingIcons::e('language'); ?> <?php echo $configRegistry->getLanguageCode(); ?>
                                    </a>
                                </span>
                            </div>

                            <div class="vcm-wa-tpl-conf-el vcm-wa-tpl-conf-el-actions">
                                <span class="vcm-wa-tpl-sync">
                                    <button type="button" class="btn btn-small btn-primary vcm-wa-tpl-sync-btn"><?php VikBookingIcons::e('sync'); ?></button>
                                </span>
                                
                                <span class="vcm-wa-tpl-send" style="<?php echo !$configRegistry->isApproved() ? 'display: none;' : ''; ?>">
                                    <button type="button" class="btn btn-small btn-success vcm-wa-tpl-send-btn"><?php VikBookingIcons::e('paper-plane'); ?></button>
                                </span>
                                
                                <span class="vcm-wa-tpl-delete">
                                    <button type="button" class="btn btn-small btn-danger vcm-wa-tpl-delete-btn"><?php VikBookingIcons::e('trash'); ?></button>
                                </span>
                            </div>

                        </div>
                        <?php
                    }
                    ?>

                </div>

            </div>

        <?php endforeach; ?>

    <?php endforeach; ?>
</div>

<div class="vcm-wa-templates-count" id="eligible-templates-count" style="<?php echo $templatesCount ? '' : 'display: none;'; ?>">
    <?php echo JText::plural('VCM_N_ITEMS', $templatesCount); ?>
</div>

<p class="warn" id="no-eligible-templates" style="<?php echo $templatesCount ? 'display: none;' : ''; ?>">
    <?php echo JText::_('JGLOBAL_NO_MATCHING_RESULTS'); ?>
</p>

<script>
    (function($) {
        'use strict';

        const loadMessageTemplate = (wabaId, phoneId, tplId, configId) => {
            return new Promise((resolve, reject) => {
                // make request
                VBOCore.doAjax(
                    "<?php echo VikChannelManager::ajaxUrl('index.php?option=com_vikchannelmanager&task=whatsappmessaging.loadMessageTemplate'); ?>",
                    {
                        account_id:  wabaId,
                        phone_id:    phoneId,
                        template_id: tplId,
                        config_id:   configId,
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

        const updateTemplateListings = (wabaId, phoneId, tplName, listings) => {
            return new Promise((resolve, reject) => {
                // make request
                VBOCore.doAjax(
                    "<?php echo VikChannelManager::ajaxUrl('index.php?option=com_vikchannelmanager&task=whatsappmessaging.updateTemplateListings'); ?>",
                    {
                        account_id: wabaId,
                        phone_id:   phoneId,
                        template:   tplName,
                        listings:   listings,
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
             * Open modal to configure the listings assigned to this template (group).
             */
            document.querySelectorAll('.vcm-wa-tpl-conf-el-rooms .configure-listings-link').forEach((link) => {
                link.addEventListener('click', (event) => {
                    // build modal buttons
                    const cancelBtn = document.createElement('button');
                    cancelBtn.setAttribute('type', 'button');
                    cancelBtn.classList.add('btn');
                    cancelBtn.innerText = <?php echo json_encode(JText::_('VBANNULLA')); ?>;
                    cancelBtn.addEventListener('click', () => {
                        VBOCore.emitEvent('vcm-messaging-assign-listing-dismiss');
                    });

                    const applyBtn = document.createElement('button');
                    applyBtn.setAttribute('type', 'button');
                    applyBtn.classList.add('btn', 'btn-success');
                    applyBtn.innerText = <?php echo json_encode(JText::_('VBAPPLY')); ?>;
                    applyBtn.addEventListener('click', (e) => {
                        // add loading animation and disable the button
                        const btnIconEl = document.createElement('i')
                        btnIconEl.className = '<?php echo VikBookingIcons::i('spinner', 'fa-spin fa-fw'); ?>';
                        applyBtn.append(btnIconEl);
                        applyBtn.disabled = true;

                        const wrapperEl = link.closest('.vcm-wa-tpl-group-wrap');

                        const wabaId = wrapperEl.getAttribute('data-wa-acc-id');
                        const phoneId = wrapperEl.getAttribute('data-wa-phone-id');
                        const tplName = wrapperEl.getAttribute('data-wa-tpl-name');
                        const listings = $('#update-listings-select').val();

                        updateTemplateListings(wabaId, phoneId, tplName, listings).then((response) => {
                            let label;

                            if (response.listings.length === 0) {
                                label = Joomla.JText._('VCM_ALL_LISTINGS');
                            } else if (response.listings.length < 6) {
                                label = response.listings.map(l => l.name).join(', ');
                            } else {
                                label = Joomla.JText._('VCM_N_LISTINGS').replace(/%d/, response.listings.length);
                            }

                            // refresh selected listings (label and IDs)
                            link.previousElementSibling.innerText = label;
                            wrapperEl.setAttribute('data-listings', JSON.stringify(response.listings.map(l => parseInt(l.id))));

                            // dismiss dialog
                            VBOCore.emitEvent('vcm-messaging-assign-listing-dismiss');
                        }).catch((error) => {
                            // display error
                            alert(error);
                        }).finally(() => {
                            // disable animation and re-enable button
                            btnIconEl.remove();
                            applyBtn.disabled = false;
                        });
                    });

                    // get modal body element
                    const body = document.querySelector('.vcm-rooms-modal-wrapper .vcm-rooms-modal-helper');

                    // display modal
                    const modal = VBOCore.displayModal({
                        suffix: 'vcm-messaging-assign-listing',
                        extra_class: 'vbo-modal-rounded vbo-modal-dialog',
                        title: <?php echo json_encode(JText::_('VBO_CONNECTED_LISTINGS')); ?>,
                        lock_scroll: true,
                        footer_left: cancelBtn,
                        footer_right: applyBtn,
                        loading_event: 'vcm-messaging-assign-listing-loading',
                        dismiss_event: 'vcm-messaging-assign-listing-dismiss',
                        onDismiss: () => {
                            // move back the helper section
                            document.querySelector('.vcm-rooms-modal-wrapper').append(body);
                        },
                    });

                    // append helper to modal body
                    (modal[0] || modal).append(body);

                    // get listings currently configured for this template
                    const listings = JSON.parse(link.closest('.vcm-wa-tpl-group-wrap').getAttribute('data-listings'));

                    // auto-fill dropdown with selected listings
                    $('#update-listings-select').val(listings).trigger('change');
                });
            });

            /**
             * Translate template data buttons.
             */
            document.querySelectorAll('.vcm-wa-tpl-lang a').forEach((translateBtn) => {
                translateBtn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    
                    let tplWrapper = translateBtn.closest('.vcm-wa-tpl-conf-wrap');
                    let wabaId = tplWrapper.getAttribute('data-wa-acc-id');
                    let phoneId = tplWrapper.getAttribute('data-wa-phone-id');
                    let tplId = tplWrapper.getAttribute('data-wa-tpl-id');
                    let configId = tplWrapper.getAttribute('data-config-id');

                    // add loading animation
                    const btnIconEl = document.createElement('i')
                    btnIconEl.className = '<?php echo VikBookingIcons::i('spinner', 'fa-spin fa-fw'); ?>';
                    translateBtn.append(btnIconEl);

                    loadMessageTemplate(wabaId, phoneId, tplId, configId).then((response) => {
                        window.editMessagingTemplate(configId, response, 'translate');
                    }).catch((error) => {
                        alert(error);
                    }).finally(() => {
                        // remove loading animation
                        btnIconEl.remove();
                    });
                });
            });

            /**
             * Sync template data buttons.
             */
            document.querySelectorAll('.vcm-wa-tpl-sync-btn').forEach((syncBtn) => {
                syncBtn.addEventListener('click', (e) => {
                    e.stopPropagation();

                    let tplWrapper = syncBtn.closest('.vcm-wa-tpl-conf-wrap');
                    let wabaId = tplWrapper.getAttribute('data-wa-acc-id');
                    let phoneId = tplWrapper.getAttribute('data-wa-phone-id');
                    let tplId = tplWrapper.getAttribute('data-wa-tpl-id');
                    let configId = tplWrapper.getAttribute('data-config-id');

                    let loadingCls = '<?php echo VikBookingIcons::i('sync', 'fa-spin fa-fw'); ?>';
                    let resetCls = '<?php echo VikBookingIcons::i('sync'); ?>';
                    let btnIconEl = syncBtn.querySelector('i');
                    btnIconEl.setAttribute('class', '');
                    btnIconEl.classList.add(...loadingCls.split(' '));
                    syncBtn.disabled = true;

                    VBOCore.doAjax(
                        "<?php echo VikChannelManager::ajaxUrl('index.php?option=com_vikchannelmanager&task=whatsappmessaging.syncMessageTemplate'); ?>",
                        {
                            account_id:  wabaId,
                            phone_id:    phoneId,
                            template_id: tplId,
                            config_id:   configId,
                        },
                        (response) => {
                            // restore button initial state
                            syncBtn.disabled = false;
                            btnIconEl.setAttribute('class', '');
                            btnIconEl.classList.add(...resetCls.split(' '));

                            // obtain the template status and status badge element
                            let tplStatus = String(response?.status || '').toUpperCase();
                            let badgeEl = tplWrapper.querySelector('.vcm-wa-tpl-status').querySelector('.badge');

                            if (!tplStatus) {
                                return;
                            }

                            badgeEl.setAttribute('class', '');
                            badgeEl.textContent = tplStatus.replace(/_/g, ' ');

                            if (tplStatus === 'APPROVED') {
                                badgeEl.classList.add('badge', 'badge-success');
                                tplWrapper.querySelector('.vcm-wa-tpl-send').style.display = '';
                            } else if (['REJECTED', 'DISABLED'].indexOf(tplStatus) != -1) {
                                badgeEl.classList.add('badge', 'badge-error');
                                tplWrapper.querySelector('.vcm-wa-tpl-send').style.display = 'none';
                            } else {
                                badgeEl.classList.add('badge', 'badge-warning');
                                tplWrapper.querySelector('.vcm-wa-tpl-send').style.display = 'none';
                            }
                        },
                        (error) => {
                            // display error
                            alert(error.responseText || error);
                            // restore initial state
                            syncBtn.disabled = false;
                            btnIconEl.setAttribute('class', '');
                            btnIconEl.classList.add(...resetCls.split(' '));
                        }
                    );
                });
            });

            /**
             * Delete template data buttons.
             */
            document.querySelectorAll('.vcm-wa-tpl-delete-btn').forEach((delBtn) => {
                delBtn.addEventListener('click', (e) => {
                    e.stopPropagation();

                    if (!confirm(<?php echo json_encode(JText::_('VCMREMOVECONFIRM')); ?>)) {
                        return;
                    }

                    let tplWrapper = delBtn.closest('.vcm-wa-tpl-conf-wrap');
                    let wabaId = tplWrapper.getAttribute('data-wa-acc-id');
                    let phoneId = tplWrapper.getAttribute('data-wa-phone-id');
                    let tplId = tplWrapper.getAttribute('data-wa-tpl-id');
                    let configId = tplWrapper.getAttribute('data-config-id');

                    let loadingCls = '<?php echo VikBookingIcons::i('sync', 'fa-spin fa-fw'); ?>';
                    let resetCls = '<?php echo VikBookingIcons::i('trash'); ?>';
                    let btnIconEl = delBtn.querySelector('i');
                    btnIconEl.setAttribute('class', '');
                    btnIconEl.classList.add(...loadingCls.split(' '));
                    delBtn.disabled = true;

                    VBOCore.doAjax(
                        "<?php echo VikChannelManager::ajaxUrl('index.php?option=com_vikchannelmanager&task=whatsappmessaging.deleteMessageTemplate'); ?>",
                        {
                            account_id:  wabaId,
                            phone_id:    phoneId,
                            template_id: tplId,
                            config_id:   configId,
                        },
                        (response) => {
                            // delete configuration container element
                            tplWrapper.remove();
                            // reload the page as configuration indexes have changed
                            location.reload();
                        },
                        (error) => {
                            // display error
                            alert(error.responseText || error);
                            // restore initial state
                            delBtn.disabled = false;
                            btnIconEl.setAttribute('class', '');
                            btnIconEl.classList.add(...resetCls.split(' '));
                        }
                    );
                });
            });

            /**
             * Send template message buttons.
             */
            document.querySelectorAll('.vcm-wa-tpl-send-btn').forEach((sendBtn) => {
                sendBtn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    window.openSendTemplateModal(sendBtn.closest('.vcm-wa-tpl-conf-wrap'));
                });
            });
        
            /**
             * Display message template configuration details.
             */
            document.querySelectorAll('.vcm-wa-tpl-conf-wrap').forEach((tplWrapper) => {
                tplWrapper.addEventListener('click', (e) => {
                    let wabaId = tplWrapper.getAttribute('data-wa-acc-id');
                    let phoneId = tplWrapper.getAttribute('data-wa-phone-id');
                    let tplId = tplWrapper.getAttribute('data-wa-tpl-id');
                    let configId = tplWrapper.getAttribute('data-config-id');

                    let tplData = {};

                    let cancelBtn = document.createElement('button');
                    cancelBtn.setAttribute('type', 'button');
                    cancelBtn.classList.add('btn');
                    cancelBtn.textContent = <?php echo json_encode(JText::_('CANCEL')); ?>;
                    cancelBtn.addEventListener('click', () => {
                        // dismiss modal
                        VBOCore.emitEvent('vcm-wa-tpl-details-dismiss');
                    });

                    let editBtn = document.createElement('button');
                    editBtn.setAttribute('type', 'button');
                    editBtn.classList.add('btn', 'btn-primary');
                    editBtn.style.display = 'none';
                    editBtn.disabled = true;
                    editBtn.textContent = <?php echo json_encode(JText::_('EDIT')); ?>;
                    editBtn.addEventListener('click', () => {
                        // dismiss modal
                        VBOCore.emitEvent('vcm-wa-tpl-details-dismiss');

                        if (!tplData?.id) {
                            alert('Missing template data for editing.');
                            return;
                        }

                        window.editMessagingTemplate(configId, tplData, 'edit');
                    });

                    let modalBody = VBOCore.displayModal({
                        suffix:        'vcm-wa-tpl-details',
                        extra_class:   'vbo-modal-rounded vbo-modal-tall',
                        lock_scroll:   true,
                        title:         <?php echo json_encode(JText::_('VCM_MESSAGE_TEMPLATE')); ?>,
                        footer_left:   cancelBtn,
                        footer_right:  editBtn,
                        dismiss_event: 'vcm-wa-tpl-details-dismiss',
                        loading_event: 'vcm-wa-tpl-details-loading',
                        loading_body:  '<?php VikBookingIcons::e('circle-notch', 'fa-spin fa-fw'); ?>',

                    });

                    // start loading
                    VBOCore.emitEvent('vcm-wa-tpl-details-loading');

                    loadMessageTemplate(wabaId, phoneId, tplId, configId).then((response) => {
                        // check if the template can be modified
                        if (response?.editable) {
                            // display and enable edit button
                            editBtn.style.display = '';
                            editBtn.disabled = false;

                            // assign template data properties
                            tplData = Object.assign({}, response);
                            delete tplData.template;
                        }

                        // build content
                        const contentContainer = document.createElement('div');
                        contentContainer.classList.add('vcm-admin-container');

                        const paramsContainer = document.createElement('div');
                        paramsContainer.classList.add('vcm-params-container');

                        const paramsBlock = document.createElement('div');
                        paramsBlock.classList.add('vcm-params-block');

                        for (const [key, dataValues] of Object.entries(response?.template || {})) {
                            // build data value
                            const paramContainer = document.createElement('div');
                            paramContainer.classList.add('vcm-param-container');

                            const paramLabel = document.createElement('div');
                            paramLabel.classList.add('vcm-param-label');
                            paramLabel.textContent = dataValues?.text;

                            let dataValueType = dataValues?.type;
                            const paramSetting = document.createElement('div');
                            paramSetting.classList.add('vcm-param-setting');
                            paramSetting.setAttribute('data-wa-field-type', dataValueType);

                            if (dataValues?.format === 'image' && dataValues?.value) {
                                paramSetting.setAttribute('data-wa-field-format', dataValues?.format);
                                let imgEl = document.createElement('img');
                                imgEl.classList.add('vcm-wa-tpl-header-img-det');
                                imgEl.setAttribute('src', dataValues.value);
                                paramSetting.append(imgEl);
                            } else if (dataValues?.format === 'video' && dataValues?.value) {
                                paramSetting.setAttribute('data-wa-field-format', dataValues?.format);
                                let videoEl = document.createElement('video');
                                videoEl.controls = true;
                                videoEl.classList.add('vcm-wa-tpl-header-video-det');
                                let sourceEl = document.createElement('source');
                                sourceEl.src = dataValues.value;
                                sourceEl.type = dataValues?.mime;
                                videoEl.append(sourceEl);
                                paramSetting.append(videoEl);
                            } else if (dataValueType === 'tpl_status') {
                                let tplStatusClass = 'warning';
                                if (dataValues.value === 'APPROVED') {
                                    tplStatusClass = 'success';
                                } else if (['REJECTED', 'DISABLED'].indexOf(dataValues.value) != -1) {
                                    tplStatusClass = 'error';
                                }

                                let tplStatusEl = document.createElement('span');
                                tplStatusEl.classList.add('badge', 'badge-' + tplStatusClass);
                                tplStatusEl.textContent = dataValues.value;
                                paramSetting.append(tplStatusEl);
                            } else {
                                paramSetting.textContent = dataValues?.value;
                            }

                            if (dataValues?.sub) {
                                const paramComment = document.createElement('span');
                                paramComment.classList.add('vcm-param-setting-comment');
                                paramComment.textContent = dataValues?.sub;
                                paramSetting.append(paramComment);
                            }

                            paramContainer.append(paramLabel);
                            paramContainer.append(paramSetting);
                            paramsBlock.append(paramContainer);
                        }

                        paramsContainer.append(paramsBlock);
                        contentContainer.append(paramsContainer);

                        // append content
                        (modalBody[0] || modalBody).append(contentContainer);
                    }).catch((error) => {
                        // display error
                        alert(error);
                    }).finally(() => {
                        // stop loading
                        VBOCore.emitEvent('vcm-wa-tpl-details-loading');
                    });
                });
            });
        });
    })(jQuery);
</script>