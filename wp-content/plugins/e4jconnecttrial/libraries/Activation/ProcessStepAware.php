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
 * Implements a common interface for the TRIAL activation steps.
 * 
 * @since 1.0
 */
abstract class ProcessStepAware implements ProcessStep, ProcessDescriptor
{
    /**
     * @inheritDoc
     */
    public function getID()
    {
        // extract ID from class name
        if (!preg_match("/\\\\([a-zA-Z0-9_]+)Step$/", get_class($this), $match))
        {
            throw new \RuntimeException('Unable to fetch the step ID', 500);
        }

        // convert id in lower case
        return strtolower($match[1]);
    }

    /**
     * @inheritDoc
     */
    public function render()
    {
        // render the preview of the steps always in the same way
        return \JLayoutHelper::render('steps.preview', [
            'id'          => $this->getID(),
            'name'        => $this->getName(),
            'icon'        => $this->getIcon(),
            'description' => $this->getDescription(),
            'summary'     => $this->getSummary(),
            'completed'   => $this->isCompleted(),
        ]);
    }

    /**
     * @inheritDoc
     */
    public function prompt()
    {
        // let the specific layout of this step renders the contents for not completed tasks
        $prompt = \JLayoutHelper::render('steps.' . $this->getID() . '.prompt', [
            'step' => $this,
        ]);

        // render the prompt steps always in the same way
        return \JLayoutHelper::render('steps.prompt', [
            'id'          => $this->getID(),
            'name'        => $this->getName(),
            'icon'        => $this->getIcon(),
            'description' => $this->getDescription(),
            'summary'     => $this->getSummary(),
            'prompt'      => $prompt,
        ]);
    }

    /**
     * @inheritDoc
     */
    public function undo()
    {
        // undo not supported by default
    }

    /**
     * @inheritDoc
     */
    public function getDescription()
    {
        return '';
    }

    /**
     * @inheritDoc
     */
    public function getHelp()
    {
        return '';
    }

    /**
     * @inheritDoc
     */
    public function getSummary()
    {
        return '';
    }
}
