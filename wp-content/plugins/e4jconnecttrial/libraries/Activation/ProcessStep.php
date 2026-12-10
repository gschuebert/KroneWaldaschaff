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
 * Step inteface to be used for the TRIAL activation process chain.
 * 
 * @since 1.0
 */
interface ProcessStep
{
    /**
     * Returns a unique identifier for the step.
     * 
     * @return  string  The step ID.
     */
    public function getID();

    /**
     * Checks whether the current step has been completed.
     * 
     * @return  bool  True if completed, otherwise false.
     */
    public function isCompleted();

    /**
     * Renders the step as completed.
     * 
     * @return  string  The completed HTML layout.
     */
    public function render();

    /**
     * Renders the step as not completed.
     * 
     * @return  string  The prompt HTML layout.
     */
    public function prompt();

    /**
     * Processes the step to complete it and move to the next one.
     * 
     * @param   array   $args  An array of arguments.
     * 
     * @return  mixed   Return false to prevent the system from refreshing the chain or an
     *                  array/object to send a different response.
     * 
     * @throws  Exception  In case the process failed.
     */
    public function process(array $args = []);

    /**
     * Restores the step at its initial state (before completion).
     * 
     * @return  void
     */
    public function undo();
}
