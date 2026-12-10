<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

defined('ABSPATH') or die('No script kiddies please!');

/**
 * Layout variables
 * -----------------
 * @var  mixed     $rule   The conditional rule instance.
 * @var  object[]  $menus  A list of menus.
 */
extract($displayData);

?>

<div class="vbo-param-container">

    <div class="vbo-param-label"><?php echo JText::_('VCM_VBO_CONDRULE_FOOD_ORDERING_MENU_FIELD_LABEL'); ?></div>

    <div class="vbo-param-setting">

        <select name="<?php echo $rule->inputName('id_menu'); ?>" id="<?php echo $rule->inputID('id_menu'); ?>">
            <?php
            $options = array_merge(
                [JHtml::_('select.option', '', JText::_('VCM_VBO_CONDRULE_FOOD_ORDERING_ALL'))],
                $menus,
            );

            echo JHtml::_('select.options', $options, 'value', 'text', $rule->getParam('id_menu'));
            ?>
        </select>

        <div class="vbo-param-setting-comment">
            <?php echo JText::_('VCM_VBO_CONDRULE_FOOD_ORDERING_MENU_FIELD_DESC'); ?>
        </div>

    </div>

</div>

<div class="vbo-param-container">

    <div class="vbo-param-label"></div>

    <div class="vbo-param-setting">

        <button type="button" class="btn vbo-config-btn" onclick="Joomla.editors.instances.msg.replaceSelection('{food_ordering}');">
            <?php echo JText::_('VCM_VBO_CONDRULE_FOOD_ORDERING_ADDLINK_BTN'); ?>
        </button>

        <div class="vbo-param-setting-comment">
            <?php echo JText::_('VCM_VBO_CONDRULE_FOOD_ORDERING_ADDLINK_DESC'); ?>
        </div>

    </div>

</div>