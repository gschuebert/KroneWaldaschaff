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

class E4jConnectTrialViewWelcome extends JView
{
    public function display($tpl = null)
    {
        $this->addToolBar();

        /** @var E4JConnect\Trial\Activation\ProcessChain */
        $this->chain = E4JConnect\Trial\Activation\ProcessFactory::getChain();

        parent::display($tpl);
    }

    /**
     * Setting the toolbar
     */
    protected function addToolBar()
    {
        // Add menu title and some buttons to the page
        JToolBarHelper::title(__('E4jConnect Trial', 'e4jconnecttrial'), 'e4jconnecttrial');
    }
}
