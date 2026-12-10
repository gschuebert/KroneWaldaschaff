<?php
/** 
 * @package     E4jConnect Trial - admin
 * @subpackage  helpers
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2023 E4J s.r.l. All Rights Reserved.
 * @license     http://www.gnu.org/licenses/gpl-2.0.html GNU/GPL
 * @link        https://vikwp.com
 */

// No direct access to this file
defined('ABSPATH') or die('No script kiddies please!');

/**
 * Plugin admin helper.
 * 
 * @since 1.0
 */
abstract class E4JCT
{
    /**
     * Prints the footer.
     * 
     * @return  void
     */
    public static function printFooter()
    {
        // make URL translatable
        $href = __('https://e4jconnect.com', 'e4jconnecttrial');

        echo '<br clear="all" />'
            . '<div id="e4jct-footer">'
                . __('E4jConnect Trial', 'e4jconnecttrial') . ' ' . E4JCONNECTTRIAL_SOFTWARE_VERSION . ' - '
                . '<a href="' . $href . '" target="_blank">https://e4jconnect.com</a>'
            . '</div>';
    }
}
