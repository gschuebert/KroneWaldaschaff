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
 * Chain used to process all the registered steps for the TRIAL activation.
 * 
 * @since 1.0
 */
class ProcessChain implements \IteratorAggregate
{
    /**
     * The chain of steps needed to complete the activation process.
     * 
     * @var ProcessStep[]
     */
    protected $steps = [];

    /**
     * A registry of configuration options.
     * 
     * @var \JRegistry
     */
    protected $options;

    /**
     * Class constructor.
     * 
     * @param  array|object  $options  A configuration array/object.
     */
    public function __construct(array $options = [])
    {
        $this->options = new \JRegistry($options);
    }

    /**
     * Registers a new process step.
     * 
     * @param   ProcessStep  $step
     * 
     * @return  self
     * 
     * @throws  \DomainException  When a step with the same ID has been already registered.
     */
    public function addStep(ProcessStep $step)
    {
        // make sure the same ID is not used yet
        $index = $this->indexOf($step->getID());

        if ($index !== false)
        {
            throw new \DomainException('Cannot register the same step more than once');
        }

        $this->steps[] = $step;

        return $this;
    }

    /**
     * Registers a new process step.
     * 
     * @param   ProcessStep  $step    The step to add.
     * @param   mixed        $needle  The step will be added this value. At the end
     *                                in case the needle does not exist.
     * 
     * @return  self
     */
    public function addStepAfter(ProcessStep $step, $needle)
    {
        // search position of the needle
        $index = $this->indexOf($needle);

        if ($index === false)
        {
            // needle not found, add at the end
            $this->steps[] = $step;
        }
        else
        {
            // add step after the position of the needle
            array_splice($this->steps, $index + 1, 0, [$step]);
        }

        return $this;
    }

    /**
     * Returns the currently active step, which is equals to the very first
     * not completed step encountered.
     * 
     * @return  ProcessStep|null  Null in case all the steps have been completed.
     */
    public function getCurrent()
    {
        // scan all the registered steps
        foreach ($this->steps as $step)
        {
            // make sure the step is not completed
            if (!$step->isCompleted())
            {
                // first incomplete step
                return $step;
            }
        }

        // all the existing steps appear to be complete
        return null;
    }

    /**
     * Returns the step matching the provided ID.
     * An exception will be thrown in case the step does
     * not exist.
     * 
     * @param   string  $step  The step identifier.
     * 
     * @return  ProcessStep
     * 
     * @throws  \DomainException  When there is no step with the given ID.
     */
    public function getStep(string $step)
    {
        // search position of the step
        $index = $this->indexOf($step);

        if ($index === false)
        {
            // step not found...
            throw new \DomainException('Activation step [' . $step . '] not found', 404);
        }

        return $this->steps[$index];
    }

    /**
     * Returns the index of the provided step.
     * 
     * @param   string|ProcessStep  $needle  The step to search.
     * 
     * @return  int|false
     * 
     * @throws  \InvalidArgumentException  When the provided argument is not a valid type.
     */
    protected function indexOf($needle)
    {
        // scan all the steps in search of the one with matching ID
        foreach ($this->steps as $index => $step)
        {
            if (is_string($needle))
            {
                // compare ID
                if ($needle === $step->getID())
                {
                    return $index;
                }
            }
            else if ($needle instanceof ProcessStep)
            {
                // compare object reference
                if ($needle === $step)
                {
                    return $index;
                }
            }
            else
            {
                throw new \InvalidArgumentException('Cannot search for ' . gettype($needle));
            }
        }

        return false;
    }

    /**
     * Checks whether all the registered steps have been completed.
     * 
     * @return  bool  True when all the steps are complete, false otherwise.
     */
    public function isDone()
    {
        // scan all the registered steps
        foreach ($this->steps as $step)
        {
            // make sure the step is complete
            if (!$step->isCompleted())
            {
                // found an incomplete step
                return false;
            }
        }

        // all the steps have been completed
        return true;
    }

    /**
     * Restores the chain up to the provided step.
     * 
     * @param   string  $step  The ID of the step to go back.
     * 
     * @return  self    This object to support chaining.
     * 
     * @throws  \DomainException  When the provided step does not exist.
     */
    public function restore(string $step)
    {
        // search position of the step
        $index = $this->indexOf($step);

        if ($index === false)
        {
            throw new \DomainException('Step [' . $step . '] not found', 404);
        }

        // scan the steps in reverse ordering from the last one to the requested one
        for ($j = count($this->steps) - 1; $j >= $index; $j--)
        {
            // reset step (don't mind whether the step is completed or not)
            $this->steps[$j]->undo();
        }

        return $this;
    }

    /**
     * Renders the process chain.
     * 
     * @return  string
     */
    public function render()
    {
        $html = [];

        $active = true;

        foreach ($this->steps as $step)
        {
            if ($step->isCompleted() || !$active)
            {
                // always render the completed/future step
                $html[$step->getID()] = $step->render();
            }
            else
            {
                // render the prompt to complete the step
                $html[$step->getID()] = $step->prompt();

                // prevent all the next completed steps from displaying the completed layout
                $active = false;

                if ($this->options->get('display_futures', false) == false)
                {
                    // immediately abort in case the system should not display any future steps
                    break;
                }
            }
        }

        // use a layout to render the steps chain
        return \JLayoutHelper::render('steps.chain', [
            'steps' => $html,
        ]);
    }

    /**
     * @inheritDoc
     */
    #[\ReturnTypeWillChange]
    public function getIterator()
    {
        return new \ArrayIterator($this->steps);
    }
}
