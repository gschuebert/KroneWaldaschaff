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

$hasMultiAccounts = count($this->messagingAccounts) > 1;

?>

<div class="vcm-params-container">

    <?php foreach ($this->messagingAccounts as $messagingAccount): ?>

        <div
            class="vcm-params-block account-details<?php echo $hasMultiAccounts ? ' can-toggle' : ''; ?>"
            data-business-id="<?php echo $this->escape((string) $messagingAccount->business_id); ?>"
            data-account-id="<?php echo $this->escape((string) $messagingAccount->account_id); ?>"
            data-phone-id="<?php echo $this->escape((string) $messagingAccount->phone_id); ?>"
            data-checked="1"
        >

            <div class="vcm-param-container business-id">
                <div class="vcm-param-label">Business Account</div>
                <div class="vcm-param-setting">
                    <?php
                    // business info chunks
                    $chunks = [
                        $messagingAccount->business_name,
                        $messagingAccount->account_name,
                    ];

                    // get rid of duplicates (case insensitive)
                    $unique = array_unique(array_map('strtolower', $chunks));
                    // join unique values together
                    echo implode(' - ', array_intersect_key($chunks, $unique));
                    ?>
                </div>
            </div>

            <div class="vcm-param-container phone-id">
                <div class="vcm-param-label">Phone</div>
                <div class="vcm-param-setting"><?php echo sprintf('%s (%s)', (string) $messagingAccount->phone_name, (string) $messagingAccount->phone_number); ?></div>
            </div>

            <div class="vcm-param-container">
                <div class="vcm-param-label"><?php echo JText::_('VCM_CONFIGURATIONS'); ?></div>
                <div class="vcm-param-setting">
                    <?php $emptyAccountConfig = empty($messagingAccount->settings); ?>
                    <span class="badge badge-<?php echo $emptyAccountConfig ? 'warning' : 'success'; ?>"><?php echo $messagingAccount->templatesCount; ?></span>
                </div>
            </div>

            <?php if ($hasMultiAccounts): ?>
                <span class="is-account-checked">
                    <?php VikBookingIcons::e('check-circle', 'far'); ?>
                </span>
            <?php endif; ?>

        </div>

    <?php endforeach; ?>

</div>

<script>
    (function(w) {
        'use strict';

        /**
         * Returns a list of selected messaging accounts.
         * 
         * @return  object[]
         */
        w.getSelectedMessagingAccounts = () => {
            let accounts = [];

            document.querySelectorAll('.vcm-params-block.account-details[data-checked="1"]').forEach((accountBox) => {
                accounts.push({
                    business: accountBox.getAttribute('data-business-id'),
                    account: accountBox.getAttribute('data-account-id'),
                    phone: accountBox.getAttribute('data-phone-id'),
                });
            });

            return accounts;
        }

        /**
         * Configures the selected messaging accounts.
         * 
         * @param   object[]
         * 
         * @return  void
         */
        w.setSelectedMessagingAccounts = (accounts) => {
            document.querySelectorAll('.vcm-params-block.account-details.can-toggle').forEach((accountBox) => {
                let accountId = accountBox.getAttribute('data-account-id');

                if (accounts.length && !accounts.some(a => a.account == accountId)) {
                    toggleAccountStatus(accountBox, false);
                } else {
                    toggleAccountStatus(accountBox, true);
                }
            });
        }

        /**
         * Toggles the status of the specified account element.
         * 
         * @param   mixed  accountBox  The DOM element.
         * @param   bool   checked     If specified, the checked status to force.
         * 
         * @return  void
         */
        const toggleAccountStatus = (accountBox, checked) => {
            if (typeof checked === 'undefined') {
                // invert current status
                checked = (parseInt(accountBox.getAttribute('data-checked')) + 1) % 2;
            }

            // update internal status
            accountBox.setAttribute('data-checked', checked ? 1 : 0);

            const statusIcon = accountBox.querySelector('.is-account-checked i');
            statusIcon.className = checked ? '<?php echo VikBookingIcons::i('check-circle', '', 'far'); ?>' : '<?php echo VikBookingIcons::i('circle', '', 'far'); ?>';
        }

        VBOCore.DOMLoaded(() => {
            /**
             * Observe the click event for the account boxes.
             * 
             * Toggles the current status of the clicked element (active/inactive).
             * Automatically fires a template search event.
             */
            document.querySelectorAll('.vcm-params-block.account-details.can-toggle').forEach((accountBox) => {
                accountBox.addEventListener('click', (event) => {
                    toggleAccountStatus(accountBox);

                    if (getSelectedMessagingAccounts().length == 0) {
                        // re-select the account to avoid having no accounts selected
                        toggleAccountStatus(accountBox);
                        return false;
                    }

                    let accounts = getSelectedMessagingAccounts();

                    // in case all the accounts are currently selected, prefer an empty array to avoid having an active filter set
                    if (accounts.length === document.querySelectorAll('.vcm-params-block.account-details').length) {
                        accounts = [];
                    }

                    VBOCore.emitEvent('templates.search', {
                        accounts: accounts,
                    });
                });
            });
        });
    })(window);
</script>