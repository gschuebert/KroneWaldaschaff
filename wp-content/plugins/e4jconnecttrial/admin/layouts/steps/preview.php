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
 * @var  bool    $completed   True if completed, false otherwise.
 */
extract($displayData);

?>

<div class="e4jct-process-chain-step <?php echo $completed ? 'completed' : 'future'; ?>">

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

            <?php if ($summary && $completed): ?>
                <div class="step-grid-summary">
                    <?php echo $summary; ?>
                </div>
            <?php endif; ?>

        </div>

    </div>

</div>
