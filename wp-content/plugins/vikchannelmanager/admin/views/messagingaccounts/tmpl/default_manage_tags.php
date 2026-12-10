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

<style>
    .tooltip { z-index: 9999999999 !important; }
</style>

<div class="vcm-textarea-btns">

    <?php foreach ($this->tagButtons as $ns => $tags): ?>

        <?php if (count($tags) === 1): ?>
            <button
                type="button"
                class="btn btn-small vcm-textarea-btn hasTooltip"
                title="e.g. <?php echo $this->escape(reset($tags)); ?>"
                data-tpl-var="{{<?php echo $this->escape(key($tags)); ?>}}"
            >{{<?php echo key($tags); ?>}}</button>
        <?php else: ?>
            <button
                type="button"
                class="btn btn-small vcm-textarea-btn multi-tag"
                data-tpl-namespace="<?php echo $this->escape($ns); ?>"
                data-tpl-tags="<?php echo $this->escape(json_encode($tags)); ?>"
            ><?php echo $ns; ?>&nbsp;<?php VikBookingIcons::e('caret-down'); ?></button>
        <?php endif; ?>
    
    <?php endforeach; ?>

</div>

<script>
    (function($, w) {
        'use strict';

        /**
         * Injects the specified tag within the editor.
         */
        const injectTag = (tag) => {
            // run with a short delay to properly support textarea focus tag click
            setTimeout(() => {
                let caret = w.waEditor.getCaret();
                w.waEditor.replaceSelectedText(tag);
                w.waEditor.setCaret(caret + tag.length);
            }, 32);
        }

        VBOCore.DOMLoaded(() => {

            const textAreaEl = document.querySelector('textarea.vcm-message-tpl-cont');

            // observe any changes applied to the template content
            document.addEventListener('vcm-wa-tpl-editor-update', (event) => {
                let currentText = event.detail.text;

                // iterate all tag buttons
                document.querySelectorAll('.vcm-textarea-btn[data-tpl-var]').forEach((btn) => {
                    const tplVar = btn.getAttribute('data-tpl-var');
                    if (currentText.includes(tplVar)) {
                        btn.classList.add('being-used');
                    } else {
                        btn.classList.remove('being-used');
                    }
                });

                // iterate all namespace buttons
                document.querySelectorAll('.vcm-textarea-btn[data-tpl-namespace]').forEach((btn) => {
                    const tplNs = btn.getAttribute('data-tpl-namespace');
                    if (currentText.includes(`{{${tplNs}_`)) {
                        btn.classList.add('being-used');
                    } else {
                        btn.classList.remove('being-used');
                    }
                });
            });

            /**
             * Textarea single tag buttons.
             */
            document.querySelectorAll('.vcm-textarea-btn[data-tpl-var]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    const tplVar = btn.getAttribute('data-tpl-var');
                    injectTag(tplVar);
                });
            });

            /**
             * Textarea multi-tag buttons.
             */
            document.querySelectorAll('.vcm-textarea-btn[data-tpl-tags]').forEach((btn) => {
                let buttons = [];

                // decode supported tags
                const tags = JSON.parse(btn.getAttribute('data-tpl-tags'));

                for (const [tag, eg] of Object.entries(tags)) {
                    const tagText = $('<span class="tag-eg-title"></span>').css('display', 'flex').attr('title', eg).text(tag)

                    buttons.push({
                        text: tagText,
                        icon: () => {
                            return w.waEditor.getValue().includes(tag) ? 'fas fa-check' : '';
                        },
                        action: (root, event) => {
                            injectTag('{{' + tag + '}}');
                        },
                    });
                }

                $(btn).vboContextMenu({
                    class: 'vcm-dropdown-cxmenu',
                    placement: 'bottom-left',
                    buttons: buttons,
                    onShow: (root, popup, event) => {
                        $(popup).find('.tag-eg-title').tooltip({
                            container: 'body',
                            placement: 'right',
                        });
                    },
                    onHide: () => {
                        // manually remove hung tooltips after closing the context menu
                        $('body > .tooltip').remove();
                    },
                });
            });

        });
    })(jQuery, window);
</script>