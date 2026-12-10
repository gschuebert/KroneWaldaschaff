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

<div class="vcm-rooms-modal-wrapper" style="display: none;">
    <div class="vcm-rooms-modal-helper">
        <div class="vcm-admin-container">
            <div class="vcm-params-container">
                <div class="vcm-params-block">
                    <div class="vcm-param-container">
                        <div class="vcm-param-label">
                            <?php echo JText::_('VCM_AIRBNB_LISTINGS'); ?>
                        </div>
                        <div class="vcm-param-setting">
                            <?php
                            /**
                             * Display listings dropdown.
                             */
                            echo VikBooking::getVboApplication()->renderElementsDropDown([
                                'id'              => 'update-listings-select',
                                'elements'        => 'listings',
                                'load_categories' => 1,
                                'placeholder'     => JText::_('VCM_ALL_LISTINGS'),
                                'width'           => '100%',
                                'attributes'      => [
                                    'multiple' => 'multiple',
                                ],
                                'selected_values' => [],
                            ]);
                            ?>
                            <span class="vcm-param-setting-comment">Leave empty to automatically select all listings.</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>