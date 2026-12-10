<?php
/** 
 * @package     VikChannelManager
 * @subpackage  core
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2023 E4J s.r.l. All Rights Reserved.
 * @license     http://www.gnu.org/licenses/gpl-2.0.html GNU/GPL
 * @link        https://vikwp.com
 */

// No direct access
defined('ABSPATH') or die('No script kiddies please!');

/**
 * Detects the platform on which the system is running.
 *
 * @since 1.8.16
 * @deprecated 1.9.27  Use E4J\VCM\Platform\Detector instead.
 */
class_alias('E4J\\VCM\\Platform\\Detector', 'VCMPlatformDetection');
