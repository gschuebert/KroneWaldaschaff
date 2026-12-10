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
 * @var  mixed     $rule    The conditional rule instance.
 * @var  object[]  $groups  A list of service groups.
 */
extract($displayData);

?>

<div class="vbo-param-container">

    <div class="vbo-param-label"><?php echo JText::_('VCM_VBO_CONDRULE_SERVICE_CALENDAR_GROUP_FIELD_LABEL'); ?></div>

    <div class="vbo-param-setting">

        <select name="<?php echo $rule->inputName('id_service'); ?>" id="<?php echo $rule->inputID('id_service'); ?>">

            <option value="" <?php echo $rule->getParam('id_service', '') == '' ? 'selected' : ''; ?>>
                <?php echo JText::_('VCM_VBO_CONDRULE_SERVICE_CALENDAR_ALL'); ?>
            </option>

            <?php foreach ($groups as $group): ?>

                <optgroup label="<?php echo htmlspecialchars($group->name); ?>">

                    <option value="group:<?php echo (int) $group->id; ?>" <?php echo $rule->getParam('id_service') == ('group:' . $group->id) ? 'selected' : ''; ?>>
                        <?php echo JText::sprintf('VCM_VBO_CONDRULE_SERVICE_CALENDAR_ALLGROUP', trim($group->name, '- ')); ?>
                    </option>

                    <?php foreach ($group->services as $service): ?>

                        <option value="service:<?php echo (int) $service->id; ?>" <?php echo $rule->getParam('id_service') == ('service:' . $service->id) ? 'selected' : ''; ?>>
                            <?php echo $service->name; ?>
                        </option>

                    <?php endforeach; ?>

                </optgroup>

            <?php endforeach; ?>

        </select>

        <div class="vbo-param-setting-comment">
            <?php echo JText::_('VCM_VBO_CONDRULE_SERVICE_CALENDAR_GROUP_FIELD_DESC'); ?>
        </div>

    </div>

</div>

<div class="vbo-param-container">

    <div class="vbo-param-label"></div>

    <div class="vbo-param-setting">

        <button type="button" class="btn vbo-config-btn" onclick="Joomla.editors.instances.msg.replaceSelection('{service_calendar}');">
            <?php echo JText::_('VCM_VBO_CONDRULE_SERVICE_CALENDAR_ADDLINK_BTN'); ?>
        </button>

        <div class="vbo-param-setting-comment">
            <?php echo JText::_('VCM_VBO_CONDRULE_SERVICE_CALENDAR_ADDLINK_DESC'); ?>
        </div>

    </div>

</div>