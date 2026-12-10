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

<p><?php echo JText::_('VCM_MESSAGING_TMPL_MODELS_DESC'); ?></p>

<div class="vcm-macc-models-grid">

    <?php foreach ($this->getTemplateModels() as $model): ?>

        <div class="vcm-macc-model-block <?php echo $this->escape($model['style']); ?>" data-tmpl="<?php echo $this->escape(json_encode($model['tmpl'])); ?>">
            
            <div class="vcm-macc-model-image">
                <i class="<?php echo $this->escape($model['icon']); ?>"></i>
            </div>

            <div class="vcm-macc-model-name">
                <?php echo $model['name']; ?>
            </div>

        </div>

    <?php endforeach; ?>

</div>

<script>
    (function(w) {
        'use strict';

        const getModelTemplateData = (model) => {
            let tmpl = JSON.parse(model.getAttribute('data-tmpl'));

            // get the first selected account
            const selectedAccount = w.getSelectedMessagingAccounts()[0];

            // get selected languages from filters
            let selectedLanguages = VCMTemplatesFilters.getInstance().get('languages', []);

            if (!selectedLanguages.length) {
                // use the very first available language
                selectedLanguages = [
                    document.getElementById('tplconfig-lang-code-select').options[0].value,
                ];
            }

            // inject default values
            tmpl = Object.assign({
                account_phone: selectedAccount.account + '__' + selectedAccount.phone,
                lang_code: selectedLanguages[0],
            }, tmpl);

            return tmpl;
        }

        VBOCore.DOMLoaded(() => {

            let mouseStatus = null;

            document.querySelectorAll('.vcm-macc-model-block').forEach((model) => {

                /**
                 * Open template management panel when a model is clicked.
                 */
                model.addEventListener('click', (event) => {
                    mouseStatus = 'click';

                    const tmpl = getModelTemplateData(model);

                    // open template management panel
                    w.editMessagingTemplate('', tmpl, 'new');
                });

                /**
                 * Immediately displays a preview of the template while hovering the model.
                 */
                model.addEventListener('mouseenter', (event) => {
                    mouseStatus = 'in';

                    const tmpl = getModelTemplateData(model);

                    // fill template form
                    w.fillMessagingTemplate('', tmpl, 'new');

                    if (tmpl?.name) {
                        // show preview box
                        document.querySelector('.vcm-wa-preview-box').style.display = '';

                        // trigger preview
                        document.dispatchEvent(new Event('vcm-wa-tpl-preview-update'));
                    } else {
                        // hide preview box
                        document.querySelector('.vcm-wa-preview-box').style.display = 'none';
                    }
                });

                /**
                 * Hides the preview of the template when the mouse leaves the model box.
                 */
                model.addEventListener('mouseleave', (event) => {
                    // ignore in case the user selected a model
                    if (mouseStatus === 'click') {
                        return false;
                    }

                    mouseStatus = 'out';

                    // wait a short time and hide the preview box only in case the mouse didn't move to another model
                    setTimeout(() => {
                        if (mouseStatus === 'out') {
                            // hide preview box
                            document.querySelector('.vcm-wa-preview-box').style.display = 'none';
                        }
                    }, 500);
                });
            });

        });
    })(window);
</script>