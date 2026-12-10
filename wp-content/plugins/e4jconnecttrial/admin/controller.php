<?php
/** 
 * @package     E4jConnect Trial - admin
 * @subpackage  core
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2023 E4J s.r.l. All Rights Reserved.
 * @license     http://www.gnu.org/licenses/gpl-2.0.html GNU/GPL
 * @link        https://vikwp.com
 */

// No direct access
defined('ABSPATH') or die('No script kiddies please!');

/**
 * Default plugin controller.
 * 
 * @since 1.0
 */
class E4jConnectTrialController extends JController
{
    /**
     * Display view.
     *
     * @return void
     */
    public function display($cachable = false, $urlparams = false)
    {
        $app = JFactory::getApplication();

        // set default view if not set
        $app->input->set('view', $app->input->get('view', 'welcome'));

        // call parent behavior
        parent::display();

        E4JCT::printFooter();
    }
}
