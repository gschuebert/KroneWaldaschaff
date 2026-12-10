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
 * Process chain helper class.
 * 
 * @since 1.0
 */
abstract class ProcessHelper
{
    /**
     * Checks whether the process chain has been completed.
     * In order to save time and resources, only the last step
     * is evaluated.
     * 
     * In case the last step does not match the "ending" ID, 
     * all the steps will be checked instead.
     * 
     * @param   mixed  $chain  The process chain.
     * 
     * @return  bool   True if complete, false otherwise.
     */
    public static function isDone(?ProcessChain $chain = null)
    {
        if (!$chain)
        {
            /** @var E4JConnect\Trial\Activation\ProcessChain */
            $chain = ProcessFactory::getChain();
        }

        try
        {
            // get the final step and check whether it has been completed or not
            return $chain->getStep('ending')->isCompleted();
        }
        catch (\Exception $e)
        {
            // step not found, go ahead
        }

        // check whether all the steps have been completed
        return $chain->isDone();
    }
}
