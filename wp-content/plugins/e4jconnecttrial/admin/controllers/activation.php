<?php
/** 
 * @package     E4jConnect Trial - admin
 * @subpackage  controllers
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2023 E4J s.r.l. All Rights Reserved.
 * @license     http://www.gnu.org/licenses/gpl-2.0.html GNU/GPL
 * @link        https://vikwp.com
 */

// No direct access
defined('ABSPATH') or die('No script kiddies please!');

/**
 * TRIAL activation controller.
 * 
 * @since 1.0
 */
class E4jConnectTrialControllerActivation extends JControllerAdmin
{
    /**
     * Processes the current step.
     * 
     * @return  void
     */
    public function process()
    {
        $app = JFactory::getApplication();

        if (!JSession::checkToken())
        {
            // back to main list, missing CSRF-proof token
            VBOHttpDocument::getInstance($app)->close(403, __('The most recent request was denied because it had an invalid security token. Please refresh the page and try again.', 'e4jconnecttrial'));
        }

        $step = $app->input->get('step', '');
        $args = $app->input->get('args', [], 'array');

        /** @var E4JConnect\Trial\Activation\ProcessChain */
        $chain = E4JConnect\Trial\Activation\ProcessFactory::getChain();

        try
        {
            /** @var E4JConnect\Trial\Activation\ProcessStep */
            $step = $chain->getStep($step);

            /** @var bool */
            $return = $step->process($args);
        }
        catch (Throwable $error)
        {
            // an error as occurred, propagate it safely to the caller
            VBOHttpDocument::getInstance($app)->close($error->getCode() ?: 500, $error->getMessage());
        }

        if ($return !== false)
        {
            if (is_array($return) || is_object($return))
            {
                // send to the caller the array/object returned by the step
                $json = $return;
            }
            else
            {
                // render the whole chain and safely output it when the step returned true or null
                $json = json_encode($chain->render());
            }
            
            VBOHttpDocument::getInstance($app)->json($json);
        }

        // close without output
        $app->close();
    }

    /**
     * Restores the activation process to the given step.
     * 
     * @return  void
     */
    public function restore()
    {
        $app = JFactory::getApplication();

        if (!JSession::checkToken())
        {
            // back to main list, missing CSRF-proof token
            VBOHttpDocument::getInstance($app)->close(403, __('The most recent request was denied because it had an invalid security token. Please refresh the page and try again.', 'e4jconnecttrial'));
        }

        $step = $app->input->get('step', '');

        /** @var E4JConnect\Trial\Activation\ProcessChain */
        $chain = E4JConnect\Trial\Activation\ProcessFactory::getChain();

        try
        {
            // try to restore the process
            $chain->restore($step);
        }
        catch (Exception $e)
        {
            // an error as occurred, propagate it safely to the caller
            VBOHttpDocument::getInstance($app)->close($e->getCode() ?: 500, $e->getMessage());
        }

        // render the whole chain and safely output it
        VBOHttpDocument::getInstance($app)->json(json_encode($chain->render()));
    }
}
