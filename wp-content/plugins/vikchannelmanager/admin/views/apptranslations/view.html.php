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

class VikChannelManagerViewApptranslations extends JViewUI 
{
    public function display($tpl = null)
    {
        // set the toolbar
        $this->addToolBar();

        VCM::load_css_js();

        $app = JFactory::getApplication();

        // access configuration factory
        $config = VCMFactory::getConfig();

        // access the App Translation Strings model
        $tnStringsModel = VCMMvcModel::getInstance('apptnstrings');

        // check the last fetch date-time for the native/default App translation
        $lastTnSync = $config->getString('app_tn_last_fetch_dt', '');
        if (!$lastTnSync || (time() - strtotime($lastTnSync)) > 86400) {
            // official translation needs re-sync
            $transporter = new E4jConnectRequest('https://e4jconnect.com/channelmanager/v2/mobile-app/i18n/en', true);
            $transporter->setBearerAuth(VikChannelManager::getApiKey(true), 'application/json');

            try {
                // fetch latest translation raw content
                $tnContent = $transporter->fetch('GET');

                // sync default translation strings
                $syncResult = $tnStringsModel->syncDefaultLanguageValues((string) $tnContent);

                // update last fetch date-time
                $config->set('app_tn_last_fetch_dt', date('Y-m-d H:i:s'));

                if (!empty($syncResult['added']) || !empty($syncResult['changed'])) {
                    // add operation result message
                    $app->enqueueMessage(sprintf('New App Translations: %d, Modified: %d', intval($syncResult['added'] ?? 0), intval($syncResult['changed'] ?? 0)), 'info');
                }
            } catch (Exception $e) {
                // display error
                $app->enqueueMessage(sprintf('Error fetching language definitions (%d): %s', $e->getCode(), $e->getMessage()), 'error');
            }
        }

        // load custom app locales
        $tnLanguagesModel = VCMMvcModel::getInstance('apptnlanguages');
        $customLocales = $tnLanguagesModel->getItems($clauses = [], $start = 0, $lim = 0, $cols = [], $ordering = ['published' => 'ASC', 'locale' => 'ASC']);

        // count total strings from source
        $totalStringsSource = count($tnStringsModel->getItems(['removed_at' => null]));

        // map each record with the amount of translated strings
        $translationsModel = VCMMvcModel::getInstance('apptntranslations');
        $customLocales = array_map(function($customLocale) use ($translationsModel, $totalStringsSource) {
            $customLocale->_translatedStrings = count($translationsModel->getItems(['language_id' => $customLocale->id]));
            $customLocale->_totalStringsSource = $totalStringsSource;
            $customLocale->_completion = floor($customLocale->_translatedStrings * 100 / $totalStringsSource);
            return $customLocale;
        }, $customLocales);

        $this->customLocales = $customLocales;
        
        // display the template
        parent::display($tpl);
    }

    protected function addToolBar()
    {
        // add menu title and toolbar buttons
        JToolBarHelper::title(JText::_('VCM_APPTN_TITLE'), 'vikchannelmanager');
        if (JFactory::getUser()->authorise('core.create', 'com_vikchannelmanager')) {
            JToolBarHelper::apply('apptranslations.new', JText::_('NEW'));
        }
        if (JFactory::getUser()->authorise('core.edit', 'com_vikchannelmanager')) {
            JToolBarHelper::editList('apptranslations.edit', JText::_('EDIT'));
        }
        if (JFactory::getUser()->authorise('core.delete', 'com_vikchannelmanager')) {
            JToolBarHelper::deleteList(JText::_('VCMREMOVECONFIRM'), 'apptranslations.remove', JText::_('REMOVE'));
        }
        JToolBarHelper::cancel('cancel', JText::_('BACK'));
    }
}
