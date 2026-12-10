<?php
/** 
 * @package     E4jConnect Trial - admin
 * @subpackage  layouts
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2023 E4J s.r.l. All Rights Reserved.
 * @license     http://www.gnu.org/licenses/gpl-2.0.html GNU/GPL
 * @link        https://vikwp.com
 */

// No direct access to this file
defined('ABSPATH') or die('No script kiddies please!');

/**
 * Obtain vars from arguments received in the layout file.
 * 
 * @var  string  id           The ID of the step.
 * @var  string  name         The title of the step.
 * @var  string  icon         The icon/image of the step.
 * @var  string  description  The purpose of the step.
 * @var  string  summary      An optional status descriptor.
 * @var  string  $prompt      The step prompt to display in the apposite area.
 */
extract($displayData);

?>

<div class="e4jct-process-chain-step active">

    <div class="step-grid-bar">

        <?php if ($icon): ?>
            <div class="step-grid-icon">
                <?php echo $icon; ?>
            </div>
        <?php endif; ?>

        <div class="step-grid-main">

            <div class="step-grid-name">
                <?php echo $name; ?>
            </div>

        </div>

        <div class="step-grid-loading" style="display: none;">
            <i class="fas fa-spinner fa-2x fa-spin"></i>
        </div>

    </div>

    <?php if ($prompt): ?>
        <div class="step-grid-prompt">
            <?php echo $prompt; ?>
        </div>
    <?php endif; ?>

</div>
