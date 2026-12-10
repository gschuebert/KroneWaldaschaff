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

JHtml::_('bootstrap.tooltip', '.hasTooltip');

?>

<form action="index.php?option=com_vikchannelmanager" method="post" name="adminForm" id="adminForm">

    <div class="vcm-admin-container vcm-admin-container-hastables vcm-admin-container-70-30">

        <div class="vcm-config-maintab-left">

            <fieldset class="adminform vcm-listings-listing-wrap vcm-wa-templates-box">
                <div class="vcm-params-wrap with-search">
                    <legend class="adminlegend"><?php VikBookingIcons::e('cogs'); ?> <?php echo JText::_('VCM_CONFIGURATIONS'); ?></legend>
                    <?php echo $this->loadTemplate('templates'); ?>
                </div>
            </fieldset>

            <fieldset class="adminform vcm-listings-listing-wrap vcm-wa-newconfig-box">
                <div class="vcm-params-wrap">
                    <legend class="adminlegend"><?php VikBookingIcons::e('plus-circle'); ?> <?php echo JText::_('VCM_NEW_CONFIGURATION'); ?></legend>
                    <?php echo $this->loadTemplate('manage'); ?>
                </div>
            </fieldset>

        </div>

        <div class="vcm-config-maintab-right">

            <fieldset class="adminform vcm-listings-listing-wrap vcm-wa-accounts-box">

                <div class="vcm-params-wrap">
                    <legend class="adminlegend"><?php VikBookingIcons::e('comments'); ?> <?php echo JText::_('VCMMANAGEACCOUNTS'); ?></legend>
                    <?php echo $this->loadTemplate('accounts'); ?>
                </div>

            </fieldset>

            <fieldset class="adminform vcm-listings-listing-wrap vcm-wa-preview-box" style="display: none;">
                <div class="vcm-params-wrap">
                    <legend class="adminlegend"><?php VikBookingIcons::e('eye'); ?> <?php echo JText::_('VCM_MESSAGE_TEMPLATE'); ?></legend>
                    <?php echo $this->loadTemplate('preview'); ?>
                </div>
            </fieldset>

        </div>

    </div>

    <input type="hidden" name="task" value="" />
    <input type="hidden" name="idchannel" value="<?php echo $this->escape($this->module['uniquekey']); ?>" />
</form>

<?php
echo $this->loadTemplate('sendmodal');
echo $this->loadTemplate('roomsmodal');
