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
 * @var  array  $steps  An array containing the HTML to display for each step.
 */
extract($displayData);

?>

<div class="e4jct-process-chain">

    <?php foreach ($steps as $id => $step): ?>
        
        <div class="e4jct-process-chain-step-wrapper" id="activation-step-<?php echo $this->escape($id); ?>" data-id="<?php echo $this->escape($id); ?>">
            <?php echo $step; ?>
        </div>

    <?php endforeach; ?>

</div>
