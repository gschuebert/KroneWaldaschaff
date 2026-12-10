<?php
/** 
 * @package     E4jConnect Trial - Libraries
 * @subpackage  activation
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2023 E4J s.r.l. All Rights Reserved.
 * @license     http://www.gnu.org/licenses/gpl-2.0.html GNU/GPL
 * @link        https://vikwp.com
 */

namespace E4JConnect\Trial\Activation;

// No direct access
defined('ABSPATH') or die('No script kiddies please!');

/**
 * Interface used to describe a step of the trial activation process.
 * 
 * @since 1.0
 */
interface ProcessDescriptor
{
    /**
     * Returns the step icon (either as image url or font icon).
     * 
     * @return  string
     */
    public function getIcon();

    /**
     * Returns the step name.
     * 
     * @return  string
     */
    public function getName();

    /**
     * Returns the step purpose.
     * 
     * @return  string
     */
    public function getDescription();

    /**
     * Returns an helpful description to be used on the WP screen options.
     * 
     * @return  string
     */
    public function getHelp();

    /**
     * Returns the step summary (eg. to display a sort of status) .
     * 
     * @return  string
     */
    public function getSummary();
}
