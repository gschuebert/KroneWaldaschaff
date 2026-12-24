<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

defined('ABSPATH') or die('No script kiddies please!');

JLoader::import('adapter.mvc.controllers.admin');

/**
 * App Translations back-end controller.
 * 
 * @since   1.9.35
 */
class VikChannelManagerControllerApptranslations extends JControllerAdmin
{
    /**
     * Toggles the status of a translation.
     */
    public function toggleStatus()
    {
        $app = JFactory::getApplication();

        if (!JSession::checkToken() && !JSession::checkToken('get')) {
            VCMHttpDocument::getInstance($app)->close(403, JText::_('JINVALID_TOKEN'));
        }

        if (!JFactory::getUser()->authorise('core.edit', 'com_vikchannelmanager')) {
            VCMHttpDocument::getInstance($app)->close(403, JText::_('JERROR_ALERTNOAUTHOR'));
        }

        $tnId = $app->input->getUInt('tn_id', 0);

        if (!$tnId) {
            VCMHttpDocument::getInstance($app)->close(400, 'Missing translation ID.');
        }

        $model = VCMMvcModel::getInstance('apptnlanguages');

        $record = $model->getItem($tnId);

        if (!$record) {
            VCMHttpDocument::getInstance($app)->close(404, 'App translation record not found.');
        }

        // toggle published status
        $record->published = !boolval($record->published);

        // update record
        $model->save($record);

        $app->enqueueMessage(JText::_('MSG_BASE_SUCCESS'), 'success');
        $app->redirect('index.php?option=com_vikchannelmanager&view=apptranslations');
        $app->close();
    }

    /**
     * Redirects to the View for creating a new App translation.
     */
    public function new()
    {
        $app = JFactory::getApplication();
        $app->redirect('index.php?option=com_vikchannelmanager&view=appmngtranslation');
        $app->close();
    }

    /**
     * Redirects to the View for editing an existing App translation.
     */
    public function edit()
    {
        $app = JFactory::getApplication();
        $tnId = $app->input->getUInt('cid', [])[0] ?? 0;
        $app->redirect('index.php?option=com_vikchannelmanager&view=appmngtranslation&tn_id=' . $tnId);
        $app->close();
    }

    /**
     * Removes one or more App translation records.
     */
    public function remove()
    {
        $app = JFactory::getApplication();

        if (!JSession::checkToken() && !JSession::checkToken('get')) {
            VCMHttpDocument::getInstance($app)->close(403, JText::_('JINVALID_TOKEN'));
        }

        if (!JFactory::getUser()->authorise('core.delete', 'com_vikchannelmanager')) {
            VCMHttpDocument::getInstance($app)->close(403, JText::_('JERROR_ALERTNOAUTHOR'));
        }

        $tnIds = (array) $app->input->getUInt('cid', []);

        $model = VCMMvcModel::getInstance('apptnlanguages');
        $tnModel = VCMMvcModel::getInstance('apptntranslations');

        foreach ($tnIds as $tnId) {
            $languageRecord = $model->getItem((int) $tnId);
            if ($languageRecord) {
                // delete the language record
                $model->delete((int) $languageRecord->id);

                // fetch all translations for the deleted language ID
                $translationIds = array_column($tnModel->getItems(['language_id' => $languageRecord->id]), 'id');
                if ($translationIds) {
                    // delete all translations for the deleted language ID
                    $tnModel->delete($translationIds);
                }
            }
        }

        $app->redirect('index.php?option=com_vikchannelmanager&view=apptranslations');
        $app->close();
    }

    /**
     * AJAX endpoint for saving a translation string for a locale.
     */
    public function saveTranslationString()
    {
        $app = JFactory::getApplication();

        if (!JSession::checkToken() && !JSession::checkToken('get')) {
            VCMHttpDocument::getInstance($app)->close(403, JText::_('JINVALID_TOKEN'));
        }

        if (!JFactory::getUser()->authorise('core.create', 'com_vikchannelmanager')) {
            VCMHttpDocument::getInstance($app)->close(403, JText::_('JERROR_ALERTNOAUTHOR'));
        }

        $tnPayload = $app->input->getString('data', '');
        $tnPayload = $tnPayload ? json_decode((string) $tnPayload, true) : null;

        if (!$tnPayload) {
            VCMHttpDocument::getInstance($app)->close(400, 'Missing translation data.');
        }

        if (!isset($tnPayload['language_id']) || empty($tnPayload['locale'])) {
            VCMHttpDocument::getInstance($app)->close(400, 'Missing language translation details.');
        }

        // access models
        $languagesModel = VCMMvcModel::getInstance('apptnlanguages');
        $stringsModel = VCMMvcModel::getInstance('apptnstrings');
        $translationsModel = VCMMvcModel::getInstance('apptntranslations');

        // get language ID to determine if saving is needed
        $languageId = abs(intval($tnPayload['language_id']));

        // save or update translation language
        if ($languageId) {
            // fetch record
            $languageRecord = $languagesModel->getItem($languageId);
            if (!$languageRecord) {
                VCMHttpDocument::getInstance($app)->close(404, 'Could not find language ID.');
            }
            if (isset($tnPayload['published'])) {
                $languagesModel->save([
                    'id' => $languageRecord->id,
                    'published' => (int) boolval($tnPayload['published'] ?? 0),
                ]);
            }
        } else {
            // create a new language record
            $languageId = $languagesModel->save([
                'locale' => $tnPayload['locale'],
                'published' => (int) boolval($tnPayload['published'] ?? 0),
            ]);
            $languageRecord = $languageId ? $languagesModel->getItem($languageId) : null;
            if (!$languageRecord) {
                VCMHttpDocument::getInstance($app)->close(404, 'Could not create new language record. Make sure the locale tag is a valid language tag string.');
            }
        }

        // save or update language translation strings, if any
        foreach ((array) ($tnPayload['translations'] ?? []) as $stringId => $stringTn) {
            // make sure the original string ID exists
            $stringRecord = $stringsModel->getItem($stringId);
            if (!$stringRecord || !empty($stringRecord->removed_at)) {
                // abort in case of record not found or removed
                VCMHttpDocument::getInstance($app)->close(404, 'Invalid string ID given for the translation.');
            }

            // fetch current translation record (if any)
            $tnRecord = $translationsModel->getItem(['language_id' => (int) $languageId, 'string_id' => (int) $stringId]);

            if (trim($stringTn) === '') {
                if ($tnRecord) {
                    // providing an "empty" translation value for an existing record will actually remove it
                    $translationsModel->delete($tnRecord->id);
                }
                // do not proceed in case of "empty" translation value
                continue;
            }

            // insert or update translation record
            $tnData = [
                'language_id' => $languageId,
                'string_id'   => $stringRecord->id,
                'translation' => trim($stringTn),
                'definition'  => $stringRecord->definition,
            ];

            if ($tnRecord) {
                // update an existing translation record by ID
                $tnData['id'] = (int) $tnRecord->id;
            }

            if (!$translationsModel->save($tnData)) {
                // abort on error
                VCMHttpDocument::getInstance($app)->close(500, 'Could not save translation record.');
            }
        }

        // success
        VCMHttpDocument::getInstance($app)->json([
            'language_id' => (int) $languageId,
        ]);
    }

    /**
     * AJAX endpoint for importing a language translation file.
     */
    public function importLanguage()
    {
        $app = JFactory::getApplication();

        if (!JSession::checkToken() && !JSession::checkToken('get')) {
            VCMHttpDocument::getInstance($app)->close(403, JText::_('JINVALID_TOKEN'));
        }

        if (!JFactory::getUser()->authorise('core.create', 'com_vikchannelmanager')) {
            VCMHttpDocument::getInstance($app)->close(403, JText::_('JERROR_ALERTNOAUTHOR'));
        }

        $fileData = $app->input->files->get('file', [], 'array');
        $overwrite = $app->input->getBool('overwrite', false);

        if (!$fileData) {
            VCMHttpDocument::getInstance($app)->close(400, 'Missing language file data.');
        }

        // access models
        $languagesModel = VCMMvcModel::getInstance('apptnlanguages');
        $stringsModel = VCMMvcModel::getInstance('apptnstrings');
        $translationsModel = VCMMvcModel::getInstance('apptntranslations');

        // get (sanitized) file locale from name
        $fileLocale = $languagesModel->validateLocale((string) basename((string) ($fileData['name'] ?? ''), '.json'));

        if (!$fileLocale) {
            VCMHttpDocument::getInstance($app)->close(400, 'Invalid language file name, should be in the form "pt-BR.json".');
        }

        // check if the locale exists, unless we are overwriting it
        $languageRecord = $languagesModel->getItem(['locale' => $fileLocale]);
        if (!$overwrite && $languageRecord) {
            // importing disallowed due to existing locale
            VCMHttpDocument::getInstance($app)->close(409, 'Language locale exists already.');
        }

        // build temporary file destination path for upload
        $destPath = dirname(__FILE__) . DIRECTORY_SEPARATOR . $fileLocale . '.json';
        if (is_file($destPath)) {
            unlink($destPath);
        }

        try {
            // try to upload the JSON file
            $result = VikBooking::uploadFileFromRequest($fileData, dirname($destPath), 'json');

            // read content from uploaded file
            $fileContent = file_get_contents($destPath);
            if (!$fileContent) {
                throw new Exception('Empty language file content.', 400);
            }

            // always delete uploaded file
            unlink($destPath);

            // decode file content by removing the UTF-8 BOM, if any
            $fileData = json_decode(preg_replace('/^\xEF\xBB\xBF/', '', $fileContent), true);
            if (!is_array($fileData) || !$fileData) {
                throw new Exception('Invalid JSON language file.', 400);
            }

            // flatten translation strings
            $result = $stringsModel->flattenTranslations($fileData);
            if (empty($result['strings'])) {
                throw new Exception('No valid translation strings found.', 400);
            }

            // map existing string records by key
            $existing = [];
            foreach ($stringsModel->getItems(['removed_at' => null]) as $row) {
                $existing[$row->string_key] = $row;
            }

            // insert or update language
            $languageData = [
                'id' => $languageRecord->id ?? null,
                'locale' => $fileLocale,
                'published' => 0,
            ];
            $languageId = $languagesModel->save($languageData);
            if (!$languageId) {
                throw new Exception('Could not save or update language record.', 500);
            }

            // scan the strings to import
            $imported = 0;
            foreach ($result['strings'] as $key => $stringTn) {
                if (!isset($existing[$key])) {
                    // skip unknown translation key
                    continue;
                }

                // fetch current translation record (if any)
                $tnRecord = $translationsModel->getItem(['language_id' => (int) $languageId, 'string_id' => (int) $existing[$key]->id]);

                // insert or update translation record
                $tnData = [
                    'id'          => $tnRecord->id ?? null,
                    'language_id' => $languageId,
                    'string_id'   => $existing[$key]->id,
                    'translation' => trim($stringTn),
                    'definition'  => $existing[$key]->definition,
                ];

                if (!$translationsModel->save($tnData)) {
                    // abort on error
                    throw new Exception('Could not save translation record.', 500);
                }

                // increase counter
                $imported++;
            }

            if (!$imported) {
                // raise an error if no translations were imported
                throw new Exception('No translation strings were imported.', 500);
            }
        } catch (Exception $e) {
            // abort by propagating the error
            VCMHttpDocument::getInstance($app)->close($e->getCode(), $e->getMessage());
        }

        // send response to output
        VCMHttpDocument::getInstance($app)->json([
            'imported' => $imported,
            'url' => VCMFactory::getPlatform()->getUri()->admin('index.php?option=com_vikchannelmanager&view=appmngtranslation&tn_id=' . $languageId, false),
        ]);
    }
}
