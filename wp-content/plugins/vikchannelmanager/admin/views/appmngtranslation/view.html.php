<?php
/** 
 * @package     VikChannelManager
 * @subpackage  core
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2026 E4J s.r.l. All Rights Reserved.
 * @license     http://www.gnu.org/licenses/gpl-2.0.html GNU/GPL
 * @link        https://vikwp.com
 */

// No direct access
defined('ABSPATH') or die('No script kiddies please!');

// import Joomla view library
jimport('joomla.application.component.view');

class VikChannelManagerViewAppmngtranslation extends JViewUI 
{
    public function display($tpl = null)
    {
        // set the toolbar
        $this->addToolBar();

        VCM::load_css_js();

        $app = JFactory::getApplication();
        $tnId = $app->input->getUInt('tn_id', 0);

        // access translation languages model
        $tnLanguagesModel = VCMMvcModel::getInstance('apptnlanguages');
        $languageRecord = $tnId ? $tnLanguagesModel->getItem($tnId) : null;

        if ($tnId && !$languageRecord) {
            $app->enqueueMessage('App translation record not found.', 'error');
            $app->redirect('index.php?option=com_vikchannelmanager&view=apptranslations');
            $app->close();
        }

        // load default language strings
        $languageStrings = VCMMvcModel::getInstance('apptnstrings')->getItems($clauses = ['removed_at' => null], $start = 0, $lim = 0, $cols = [], $ordering = ['position' => 'ASC']);

        if (!$languageStrings) {
            // unable to continue
            $app->enqueueMessage('Missing default App translation strings.', 'error');
            $app->redirect('index.php?option=com_vikchannelmanager&view=apptranslations');
            $app->close();
        }
        
        // load language translations, if any
        $tnModel = VCMMvcModel::getInstance('apptntranslations');
        $languageTranslations = $languageRecord ? $tnModel->getItems($clauses = ['language_id' => $languageRecord->id], $start = 0, $lim = 0, $cols = [], $ordering = ['id' => 'ASC']) : [];

        $this->languageRecord = $languageRecord;
        $this->languageStrings = $languageStrings;
        $this->languageTranslations = $languageTranslations;
        
        // display the template
        parent::display($tpl);
    }

    protected function addToolBar()
    {
        $app = JFactory::getApplication();
        $tnId = $app->input->getUInt('tn_id', 0);

        // add menu title and toolbar buttons
        JToolBarHelper::title(JText::_('VCM_APPTN_TITLE'), 'vikchannelmanager');
        JToolBarHelper::back(JText::_('BACK'));
    }
}
