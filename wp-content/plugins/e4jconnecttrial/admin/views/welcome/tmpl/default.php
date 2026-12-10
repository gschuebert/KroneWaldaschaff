<?php
/** 
 * @package     E4jConnect Trial - admin
 * @subpackage  views
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2023 E4J s.r.l. All Rights Reserved.
 * @license     http://www.gnu.org/licenses/gpl-2.0.html GNU/GPL
 * @link        https://vikwp.com
 */

// No direct access to this file
defined('ABSPATH') or die('No script kiddies please!');

// load processor script
JHtml::_('script', E4JCT_ADMIN_URI . 'assets/js/processor.js', ['version' => E4JCONNECTTRIAL_SOFTWARE_VERSION]);

?>

<script>
    (function($, w) {
        'use strict';

        $(function() {
            // define base url for the activation processor
            w.E4JConnectTrialProcessor.baseUrl = '<?php echo admin_url('admin-ajax.php'); ?>?action=e4jconnecttrial';
            // define the element that wraps the steps chain
            w.E4JConnectTrialProcessor.stepsContainer = $('.e4jct-welcome-board-steps');
        });
    })(jQuery, window);
</script>

<div class="e4jct-welcome-wrapper">

    <div class="e4jct-menu-wrapper">
        <div class="e4jct-menu-inner">
            <div class="e4jct-menu-logo">
                <img src="<?php echo E4JCT_ADMIN_URI . 'assets/images/logo-e4jconnect-vikbooking.jpg'; ?>" alt="E4jConnect Trial" />
            </div>
            <div class="e4jct-menu-title"><?php echo __('Welcome to the E4jConnect Channel Manager Trial activation system', 'e4jconnecttrial'); ?></div>
            <div class="e4jct-menu-subtitle"><?php echo __('The following steps will help you go through the activation process.', 'e4jconnecttrial'); ?></div>
        </div>
    </div>

    <div class="e4jct-welcome-content">

        <div class="e4jct-welcome-board">

            <div class="e4jct-welcome-board-steps">
                <?php echo $this->chain->render(); ?>
            </div>

        </div>

    </div>

</div>