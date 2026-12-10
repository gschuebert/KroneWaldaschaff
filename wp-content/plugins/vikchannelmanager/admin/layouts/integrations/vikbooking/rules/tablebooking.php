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
 * @var  object[]  $rooms  A list of rooms.
 */
extract($displayData);

?>

<div class="vbo-param-container">

    <div class="vbo-param-label"><?php echo JText::_('VCM_VBO_CONDRULE_TABLE_BOOKING_ROOM_FIELD_LABEL'); ?></div>

    <div class="vbo-param-setting">

        <select name="<?php echo $rule->inputName('id_room'); ?>" id="<?php echo $rule->inputID('id_room'); ?>">
            <?php
            $options = array_merge(
                [JHtml::_('select.option', '', JText::_('VCM_VBO_CONDRULE_TABLE_BOOKING_ALL'))],
                $rooms,
            );

            echo JHtml::_('select.options', $options, 'value', 'text', $rule->getParam('id_room'));
            ?>
        </select>

        <div class="vbo-param-setting-comment">
            <?php echo JText::_('VCM_VBO_CONDRULE_TABLE_BOOKING_ROOM_FIELD_DESC'); ?>
        </div>

    </div>

</div>

<div class="vbo-param-container">

    <div class="vbo-param-label"></div>

    <div class="vbo-param-setting">

        <button type="button" class="btn vbo-config-btn" onclick="Joomla.editors.instances.msg.replaceSelection('{table_booking}');">
            <?php echo JText::_('VCM_VBO_CONDRULE_TABLE_BOOKING_ADDLINK_BTN'); ?>
        </button>

        <div class="vbo-param-setting-comment">
            <?php echo JText::_('VCM_VBO_CONDRULE_TABLE_BOOKING_ADDLINK_DESC'); ?>
        </div>

    </div>

</div>