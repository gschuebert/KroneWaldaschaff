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

/**
 * WhatsApp Messaging admin controller.
 * 
 * @since 1.9.19
 */
class VikChannelManagerControllerWhatsappmessaging extends JControllerAdmin
{
    /**
     * AJAX endpoint to upload a media file and obtain an upload handle ID.
     * 
     * @return  void
     */
    public function uploadMediaHandle()
    {
        $app = JFactory::getApplication();

        if (!JSession::checkToken()) {
            // missing CSRF-proof token
            VCMHttpDocument::getInstance($app)->close(403, JText::_('JINVALID_TOKEN'));
        }

        // access media file
        $media = $app->input->files->get('media', [], 'array');

        // gather request values
        $accountId = $app->input->getString('account_id');

        if (empty($media) || empty($accountId)) {
            VCMHttpDocument::getInstance($app)->close(400, 'Missing mandatory values.');
        }

        // allowed file types (PDF, images or videos)
        $mask = 'pdf,png,jpg,jpeg,mp4,webm,ogg,mov';

        try {
            $folder = VBO_MEDIA_PATH . DIRECTORY_SEPARATOR . 'whatsapp';

            // create destination folder in case it doesn't exist
            if (!JFolder::exists($folder) && !JFolder::create($folder)) {
                throw new RuntimeException('Unable to create WhatsApp media folder.', 403);
            }

            // in case the same file already exists, delete it first
            if (JFile::exists($folder . '/' . $media['name'])) {
                JFile::delete($folder . '/' . $media['name']);
            }

            // try to upload the file
            $result = (array) VikBooking::uploadFileFromRequest($media, $folder, $mask);

            // set needed response property
            $result['url'] = VBO_MEDIA_URI . 'whatsapp/' . $result['filename'];
            unset($result['path']);
        } catch (Exception $e) {
            VCMHttpDocument::getInstance($app)->close($e->getCode() ?: 500, $e->getMessage());
        }

        try {
            // obtain the file upload handle ID and mime type
            $uploadHandle = VCMWhatsappRequestor::getInstance()->getFileUploadHandle($accountId, $result['url']);
            $result['handle']       = $uploadHandle->file_handle;
            $result['mime_type']    = $uploadHandle->file_mime;
            $result['media_format'] = $uploadHandle->file_format;
        } catch (Exception $e) {
            VCMHttpDocument::getInstance($app)->close($e->getCode() ?: 500, $e->getMessage());
        }

        // output result
        VCMHttpDocument::getInstance($app)->json($result);
    }

    /**
     * AJAX endpoint to refresh a media handle for an already uploaded file.
     * 
     * @return  void
     */
    public function refreshMediaHandle()
    {
        $app = JFactory::getApplication();

        try {
            if (!JSession::checkToken()) {
                // missing CSRF-proof token
                throw new RuntimeException(JText::_('JINVALID_TOKEN'), 403);
            }

            // access media file URI
            $mediaUri = $app->input->getString('media');

            // gather request values
            $accountId = $app->input->getString('account_id');

            if (empty($mediaUri) || empty($accountId)) {
                throw new InvalidArgumentException('Missing mandatory values.', 400);
            }

            // obtain the file upload handle ID and mime type
            $uploadHandle = VCMWhatsappRequestor::getInstance()->getFileUploadHandle($accountId, $mediaUri);

            $result = [
                'handle'       => $uploadHandle->file_handle,
                'mime_type'    => $uploadHandle->file_mime,
                'media_format' => $uploadHandle->file_format,
            ];
        } catch (Exception $error) {
            VCMHttpDocument::getInstance($app)->close($error->getCode() ?: 500, $error->getMessage() ?: 'Error');
        }

        // output result
        VCMHttpDocument::getInstance($app)->json($result);
    }

    /**
     * AJAX endpoint to download a media file starting from an handle ID.
     * 
     * @return  void
     */
    public function downloadMediaHandle()
    {
        $app = JFactory::getApplication();

        try {
            if (!JSession::checkToken()) {
                // missing CSRF-proof token
                throw new RuntimeException(JText::_('JINVALID_TOKEN'), 403);
            }

            // fetch the media handle URL
            $mediaHandle = $app->input->getString('media_handle', '');

            if (!preg_match("/^https?:\/\//", $mediaHandle)) {
                throw new InvalidArgumentException('The received media handle is not a valid URL', 400);
            }

            $mediaHandle = new JUri($mediaHandle);

            // extract file name from URL
            $fileName = explode('/', $mediaHandle->getPath());
            $fileName = end($fileName);

            // allowed file types (PDF, images or videos)
            $mask = 'pdf,png,jpg,jpeg,mp4,webm,ogg,mov';

            // validate extension against supported ones
            if (!VikBooking::isFileTypeCompatible($fileName, $mask)) {
                throw new RuntimeException('Unsupported file type: ' . $fileName, 403);
            }

            // download file buffer
            $response = (new JHttp)->get($mediaHandle, [], 60);

            // make sure the response is valid
            if (!in_array($response->code, [200, 201, 202])) {
                throw new RuntimeException("Media download request failed.\n" . $response->body, $response->code);
            }

            // write file locally
            $bytes = JFile::write(VBO_MEDIA_PATH . DIRECTORY_SEPARATOR . $fileName, $response->body);

            if (!$bytes) {
                throw new RuntimeException('Unable to save the file locally.', 403);
            }

            // prepare media response
            $media = new stdClass;
            $media->name = $fileName;
            $media->url = VBO_MEDIA_URI . $fileName;
            $media->mime = mime_content_type(VBO_MEDIA_PATH . DIRECTORY_SEPARATOR . $fileName);

        } catch (Throwable $error) {
            VCMHttpDocument::getInstance($app)->close($error->getCode() ?: 500, $error->getMessage() ?: 'Error');
        }

        // output result
        VCMHttpDocument::getInstance($app)->json($media);
    }

    /**
     * AJAX endpoint to save (or update) and submit a message template for review.
     * 
     * @return  void
     */
    public function saveSubmitMessageTemplate()
    {
        $app = JFactory::getApplication();

        if (!JSession::checkToken()) {
            // missing CSRF-proof token
            VCMHttpDocument::getInstance($app)->close(403, JText::_('JINVALID_TOKEN'));
        }

        // access data
        $data = $app->input->get('data', [], 'array');

        // access previous template and configuration ID, if updating
        $previousTplId = $app->input->getString('tpl_id', '');
        $previousConfigId = $app->input->getUInt('config_id', 0);
        $shouldImport = $app->input->getBool('import', false);

        // access model
        $model = VCMMessagingAccountsModel::getInstance();

        // gather account and phone IDs
        $accountId = $data['account_id'] ?? null;
        $phoneId   = $data['phone_id'] ?? null;

        if (!empty($data['account_phone_id'])) {
            list($accountId, $phoneId) = explode('__', $data['account_phone_id']);
        }

        // account validation
        if (empty($accountId) || empty($phoneId)) {
            VCMHttpDocument::getInstance($app)->close(400, 'Missing account or phone ID.');
        }

        // find account record
        $accountRecord = $model->getItem([
            'idchannel'  => VikChannelManagerConfig::WHATSAPP,
            'account_id' => $accountId,
            'phone_id'   => $phoneId,
        ]);

        if (!$accountRecord) {
            VCMHttpDocument::getInstance($app)->close(404, 'Could not find WhatsApp Business Account data.');
        }

        // update validations
        $configRegistry = null;
        if (!empty($previousTplId) && !$shouldImport) {
            // ensure the update will go through
            if (empty($accountRecord->settings['configurations'][$previousConfigId])) {
                VCMHttpDocument::getInstance($app)->close(404, 'Previous template configuration index not found.');
            }

            // wrap the template message configuration onto a registry
            $copyAccount = clone $accountRecord;
            unset($copyAccount->settings['configurations']);
            $configRegistry = VCMWhatsappTemplateParser::getInstance($accountRecord->settings['configurations'][$previousConfigId], $copyAccount, $previousConfigId);

            // make sure the template ID exists
            if ($previousTplId != $configRegistry->getMetaID()) {
                VCMHttpDocument::getInstance($app)->close(404, 'Previous template identifier not found.');
            }
        }

        // fields validation
        if (empty($data['all_listings']) && empty($data['listing_ids'])) {
            VCMHttpDocument::getInstance($app)->close(400, 'Message template must be assigned to either all or some listings.');
        }

        if (empty($data['lang_code'])) {
            VCMHttpDocument::getInstance($app)->close(400, 'Missing message template language code.');
        }

        if (empty($data['tpl_name'])) {
            VCMHttpDocument::getInstance($app)->close(400, 'Missing message template name.');
        }

        if (empty($data['tpl_body'])) {
            VCMHttpDocument::getInstance($app)->close(400, 'Missing message template content.');
        }

        // sanitize template name
        $data['tpl_name'] = preg_replace('/\s+/', '_', strtolower($data['tpl_name']));

        // extract parameters (special tags) from template body, if any
        $bodyParameters = $model->extractTemplateVariables($data['tpl_body']);

        // prepare template media data
        $media_data = [];

        // build header component
        $headerComponent = [];
        if (($data['tpl_header_type'] ?? '') === 'text' && !empty($data['tpl_header_text'])) {
            // text header component
            $headerComponent = [
                'type'   => 'header',
                'format' => 'text',
                'text'   => $data['tpl_header_text'],
            ];
        } else if (($data['tpl_header_type'] ?? '') === 'media' && !empty($data['tpl_header_media_handle'])) {
            // check if we are updating a template
            if ($configRegistry && $configRegistry->getExampleHandle('header') == $data['tpl_header_media_handle']) {
                /**
                 * In case of update, the previously obtained media upload handle will no longer
                 * be valid, and so a new upload is required to obtain a new media upload handle.
                 */
                try {
                    // obtain the new file upload handle ID
                    $uploadHandle = VCMWhatsappRequestor::getInstance()->getFileUploadHandle($accountId, ($data['tpl_header_media_url'] ?? '') ?: $configRegistry->getHeaderContent());
                    $data['tpl_header_media_handle'] = $uploadHandle->file_handle;
                    $data['tpl_header_media_mime']   = $uploadHandle->file_mime;
                    $data['tpl_header_media_format'] = $uploadHandle->file_format;
                } catch (Exception $e) {
                    VCMHttpDocument::getInstance($app)->close($e->getCode() ?: 500, $e->getMessage());
                }
            }

            // media header component
            $headerComponent = [
                'type'    => 'header',
                'format'  => $data['tpl_header_media_format'] ?? 'image',
                'example' => [
                    'header_handle' => [
                        $data['tpl_header_media_handle'],
                    ],
                ],
            ];

            // push media data
            $media_data[] = [
                'format'     => $data['tpl_header_media_format'] ?? 'image',
                'component'  => 'header',
                'media_url'  => $data['tpl_header_media_url'] ?? '',
                'media_mime' => $data['tpl_header_media_mime'] ?? '',
            ];
        } else if (($data['tpl_header_type'] ?? '') === 'location') {
            // location header component
            $headerComponent = [
                'type'    => 'header',
                'format'  => 'location',
            ];
        }

        // build body component
        $bodyComponent = [
            'type' => 'body',
            'text' => $data['tpl_body'],
        ];
        if ($bodyParameters) {
            // prepare the example named parameters
            $bodyComponent['example'] = [
                'body_text_named_params' => [],
            ];

            // scan all known parameters and related examples
            foreach ($model->matchTemplateVariables($bodyParameters) as $paramVar => $paramExample) {
                $bodyComponent['example']['body_text_named_params'][] = [
                    'param_name' => $paramVar,
                    'example'    => $paramExample,
                ];
            }
        }

        // build footer component
        $footerComponent = [];
        if (!empty($data['tpl_footer'])) {
            // footer text
            $footerComponent = [
                'type' => 'footer',
                'text' => $data['tpl_footer'],
            ];
        }

        $buttonComponents = [];

        $btnUrlTag = null;

        if (!empty($data['tpl_button_url'])) {
            // use pre-built tag
            $urlType = $data['tpl_button_url_type'] ?? '{{booking}}';

            if ($urlType === 'custom') {
                // use custom URL
                $urlType = $data['tpl_button_url_custom'] ?? '#';

                if (!preg_match("/^https?:\/\//", $urlType)) {
                    // prepend base URL in case of relative path
                    $urlType = JUri::root() . ltrim($urlType, '/');
                }
            } else {
                $btnUrlTag = $urlType;
                // append variable at the end of the base URL
                $urlType = rtrim(JUri::root(), '/') . '/{{1}}';
            }

            // add button component of type URL
            $button = [
                'type' => 'url',
                'text' => ($data['tpl_button_url_txt'] ?? '') ?: 'Booking Details',
                'url'  => $urlType,
            ];

            if (($data['tpl_button_url_type'] ?? '') !== 'custom') {
                // build example booking URL
                $exampleBookingUrl = VikBooking::externalroute(
                    'index.php?option=com_vikbooking&view=booking&sid=' . rand() . '&ts=' . time(),
                    false,
                    (VBOPlatformDetection::isJoomla() ? VikBooking::findProperItemIdType(['booking']) : null)
                );

                // provide example only for non custom URLs
                $button['example'] = [
                    'url' => VBOModelShortenurl::getInstance($onlyRouted = true)->getShortUrl($exampleBookingUrl),
                ];
            }

            // register button component
            $buttonComponents[] = $button;
        }

        if (!empty($data['tpl_button_phone'])) {
            // register phone button component
            $buttonComponents[] = [
                'type' => 'phone_number',
                'text' => ($data['tpl_button_phone_txt'] ?? '') ?: 'Call us',
                'phone_number' => preg_replace("/[^0-9\+]+/", '', $data['tpl_button_phone_tel'] ?? ''),
            ];
        }

        if ($buttonComponents) {
            // build button components
            $buttonComponents = [
                'type' => 'buttons',
                'buttons' => $buttonComponents,
            ];
        }

        // create new/edit template configuration
        $tplData = [
            'name'     => $data['tpl_name'],
            'language' => $data['lang_code'],
            'category' => ($data['tpl_category'] ?? '') ?: 'utility',
            'parameter_format' => $bodyParameters ? 'named' : null,
            'components' => array_values(array_filter([
                $headerComponent,
                $bodyComponent,
                $footerComponent,
                $buttonComponents,
            ])),
        ];

        try {
            if ($configRegistry || $shouldImport) {
                // update message template
                $tplResponse = VCMWhatsappRequestor::getInstance(['server' => 'hotels'])->updateMessageTemplate($accountId, $previousTplId, $tplData);
            } else {
                // create the message template
                $tplResponse = VCMWhatsappRequestor::getInstance(['server' => 'hotels'])->createMessageTemplate($accountId, $tplData);
            }
        } catch (Exception $e) {
            VCMHttpDocument::getInstance($app)->close($e->getCode() ?: 500, $e->getMessage());
        }

        // get eligible template message listings
        $eligibleListings = empty($data['all_listings']) ? (array) $data['listing_ids'] : [];
        if ($eligibleListings) {
            // convert any possible category ID into a list of listing IDs
            $eligibleListings = array_keys(VikBooking::getAvailabilityInstance(true)->loadRooms($eligibleListings, 0, true));
        }

        // tell if this is the first template configuration for the current account record
        $firstAccountTpl = empty($accountRecord->settings['configurations']);

        // prepare template configurations list
        $accountRecord->settings = $accountRecord->settings ?: [];
        $accountRecord->settings['configurations'] = $accountRecord->settings['configurations'] ?? [];

        if ($configRegistry) {
            // build updated template configuration values
            $updatedTplConfig = $configRegistry->getConfigurationData();
            $updatedTplConfig['listings'] = $eligibleListings;
            $updatedTplConfig['btn_url_tag'] = $btnUrlTag;
            $updatedTplConfig['media'] = $media_data;
            $updatedTplConfig['data'] = array_merge($updatedTplConfig['data'] ?? [], $tplData);

            try {
                // get updated message template details
                $updatedTplData = VCMWhatsappRequestor::getInstance(['server' => 'hotels'])->getMessageTemplateDetails($accountId, $previousTplId);
                $updatedTplConfig['meta'] = array_merge($updatedTplConfig['meta'] ?? [], [
                    // update only status and category
                    'status'   => $updatedTplData->status,
                    'category' => $updatedTplData->category,
                ]);
            } catch (Exception $e) {
                VCMHttpDocument::getInstance($app)->close($e->getCode() ?: 500, $e->getMessage());
            }

            // update existing template configuration
            $accountRecord->settings['configurations'][$configRegistry->getConfigIndex()] = $updatedTplConfig;
        } else {
            if ($shouldImport) {
                try {
                    // get message template details on import
                    $tplResponse = VCMWhatsappRequestor::getInstance(['server' => 'hotels'])->getMessageTemplateDetails($accountId, $previousTplId);
                } catch (Exception $e) {
                    VCMHttpDocument::getInstance($app)->close($e->getCode() ?: 500, $e->getMessage());
                }
            }

            // push new template configuration
            $accountRecord->settings['configurations'][] = [
                'name' => $data['tpl_name'],
                'listings' => $eligibleListings,
                'btn_url_tag' => $btnUrlTag,
                'main' => (int) $firstAccountTpl,
                'media' => $media_data,
                'data' => $tplData,
                'meta' => $tplResponse,
            ];
        }

        // update account record with new/updated template configuration
        if (!$model->update($accountRecord)) {
            VCMHttpDocument::getInstance($app)->close(400, 'Could not update account record with new template configuration.');
        }

        // output successful response
        VCMHttpDocument::getInstance($app)->json($tplResponse);
    }

    /**
     * AJAX endpoint to sync an existing message template.
     * 
     * @return  void
     */
    public function syncMessageTemplate()
    {
        $app = JFactory::getApplication();

        if (!JSession::checkToken()) {
            // missing CSRF-proof token
            VCMHttpDocument::getInstance($app)->close(403, JText::_('JINVALID_TOKEN'));
        }

        // access model
        $model = VCMMessagingAccountsModel::getInstance();

        // gather request values
        $accountId = $app->input->getString('account_id', '');
        $phoneId   = $app->input->getString('phone_id', '');
        $tplId     = $app->input->getString('template_id', '');
        $configId  = $app->input->getUInt('config_id', 0);

        // account validation
        if (empty($accountId)) {
            VCMHttpDocument::getInstance($app)->close(400, 'Missing account or phone ID.');
        }

        // find account record
        $accountRecord = $model->getItem([
            'idchannel'  => VikChannelManagerConfig::WHATSAPP,
            'account_id' => $accountId,
            'phone_id'   => $phoneId,
        ]);

        if (!$accountRecord) {
            VCMHttpDocument::getInstance($app)->close(404, 'Could not find WhatsApp Business Account data.');
        }

        if (empty($tplId)) {
            VCMHttpDocument::getInstance($app)->close(400, 'Missing template ID.');
        }

        if (empty($accountRecord->settings['configurations'][$configId])) {
            VCMHttpDocument::getInstance($app)->close(404, 'Could not find account configuration data.');
        }

        try {
            // get message template details
            $tplData = VCMWhatsappRequestor::getInstance(['server' => 'hotels'])->getMessageTemplateDetails($accountId, $tplId);
        } catch (Exception $e) {
            VCMHttpDocument::getInstance($app)->close($e->getCode() ?: 500, $e->getMessage());
        }

        // update template meta-data on current configuration index
        $accountRecord->settings['configurations'][$configId]['meta'] = array_merge($accountRecord->settings['configurations'][$configId]['meta'], [
            // update only status and category
            'status'   => $tplData->status,
            'category' => $tplData->category,
        ]);

        // update account record with new details
        if (!$model->update($accountRecord)) {
            VCMHttpDocument::getInstance($app)->close(500, 'Could not update account record with new template details.');
        }

        // output successful response
        VCMHttpDocument::getInstance($app)->json($tplData);
    }

    /**
     * AJAX endpoint to delete an existing message template.
     * 
     * @return  void
     */
    public function deleteMessageTemplate()
    {
        $app = JFactory::getApplication();

        if (!JSession::checkToken()) {
            // missing CSRF-proof token
            VCMHttpDocument::getInstance($app)->close(403, JText::_('JINVALID_TOKEN'));
        }

        // access model
        $model = VCMMessagingAccountsModel::getInstance();

        // gather request values
        $accountId = $app->input->getString('account_id', '');
        $phoneId   = $app->input->getString('phone_id', '');
        $tplId     = $app->input->getString('template_id', '');
        $configId  = $app->input->getUInt('config_id', 0);

        // account validation
        if (empty($accountId)) {
            VCMHttpDocument::getInstance($app)->close(400, 'Missing account or phone ID.');
        }

        // find account record
        $accountRecord = $model->getItem([
            'idchannel'  => VikChannelManagerConfig::WHATSAPP,
            'account_id' => $accountId,
            'phone_id'   => $phoneId,
        ]);

        if (!$accountRecord) {
            VCMHttpDocument::getInstance($app)->close(404, 'Could not find WhatsApp Business Account data.');
        }

        if (empty($tplId)) {
            VCMHttpDocument::getInstance($app)->close(400, 'Missing template ID.');
        }

        if (empty($accountRecord->settings['configurations'][$configId])) {
            VCMHttpDocument::getInstance($app)->close(404, 'Could not find account configuration data.');
        }

        // wrap the template message configuration onto a registry
        $copyAccount = clone $accountRecord;
        unset($copyAccount->settings['configurations']);
        $configRegistry = VCMWhatsappTemplateParser::getInstance($accountRecord->settings['configurations'][$configId], $copyAccount, $configId);

        try {
            // delete message template
            VCMWhatsappRequestor::getInstance(['server' => 'hotels'])->deleteMessageTemplate($accountId, $tplId, $configRegistry->getName());
        } catch (Exception $e) {
            VCMHttpDocument::getInstance($app)->close($e->getCode() ?: 500, $e->getMessage());
        }

        // update messaging account record
        unset($accountRecord->settings['configurations'][$configId]);

        // update account record
        if (!$model->update($accountRecord)) {
            VCMHttpDocument::getInstance($app)->close(400, 'Could not update account record after deleting template.');
        }

        // output successful response
        VCMHttpDocument::getInstance($app)->json(['success' => true]);
    }

    /**
     * AJAX endpoint to remotely load a list of configured message templates.
     * 
     * @return  void
     */
    public function loadRemoteTemplates()
    {
        $app = JFactory::getApplication();

        $templates = [];

        try {
            if (!JSession::checkToken()) {
                // missing CSRF-proof token
                throw new RuntimeException(JText::_('JINVALID_TOKEN'), 403);
            }

            // fetch selected accounts
            $waba = $app->input->getString('waba', []);

            if (empty($waba)) {
                // load all messaging accounts
                $messagingAccounts = VCMMessagingAccountsModel::getInstance()->getItems([
                    'idchannel' => VikChannelManagerConfig::WHATSAPP,
                ]);

                // preserve only the account ID
                $waba = array_map(fn($a) => $a->account_id, $messagingAccounts);
            }

            if (!$waba) {
                throw new RuntimeException('No configured WABA.', 400);
            }

            $knownLanguages = VikBooking::getVboApplication()->getKnownLanguages();

            $requestor = VCMWhatsappRequestor::getInstance(['server' => 'hotels']);

            // iterate all WABA one by one
            foreach (array_unique($waba) as $wabaId) {
                // fetch templates for the current WABA
                $list = $requestor->getMessageTemplates($wabaId);

                foreach ($list as $tmpl) {
                    // inject the current account ID within the template
                    $tmpl->account_id = $wabaId;

                    // get language tag
                    $tmplRegistry = VCMWhatsappTemplateParser::getInstance(['data' => (array) $tmpl]);
                    $tmpl->langtag = $tmplRegistry->getLanguageTag($knownLanguages);

                    // append to the templates list
                    $templates[] = $tmpl;
                }
            }

            // sort templates alphabetically
            usort($templates, fn($a, $b) => strcasecmp($a->name, $b->name));
        } catch (Exception $error) {
            VCMHttpDocument::getInstance($app)->close($error->getCode() ?: 500, $error->getMessage() ?: 'Error');
        }

        // send details for all configured templates
        VCMHttpDocument::getInstance($app)->json(['templates' => $templates]);
    }

    /**
     * AJAX endpoint to remotely load the details of specified message template.
     * 
     * @return  void
     */
    public function loadRemoteTemplate()
    {
        $app = JFactory::getApplication();

        $templates = [];

        try {
            if (!JSession::checkToken()) {
                // missing CSRF-proof token
                throw new RuntimeException(JText::_('JINVALID_TOKEN'), 403);
            }

            // fetch selected account
            $wabaId = $app->input->getString('waba', '');

            if (!$wabaId) {
                throw new InvalidArgumentException('Missing WABA ID.', 400);
            }

            // fetch selected template
            $tmplId = $app->input->getString('tmpl', '');

            if (!$tmplId) {
                throw new InvalidArgumentException('Missing template ID.', 400);
            }

            // fetch template details
            $template = VCMWhatsappRequestor::getInstance(['server' => 'hotels'])->getMessageTemplateDetails($wabaId, $tmplId);
        } catch (Exception $error) {
            VCMHttpDocument::getInstance($app)->close($error->getCode() ?: 500, $error->getMessage() ?: 'Error');
        }

        // send details for all configured templates
        VCMHttpDocument::getInstance($app)->json(['template' => $template]);
    }

    /**
     * AJAX endpoint to load the details for an existing message template.
     * 
     * @return  void
     */
    public function loadMessageTemplate()
    {
        $app = JFactory::getApplication();

        if (!JSession::checkToken()) {
            // missing CSRF-proof token
            VCMHttpDocument::getInstance($app)->close(403, JText::_('JINVALID_TOKEN'));
        }

        // access model
        $model = VCMMessagingAccountsModel::getInstance();

        // gather request values
        $accountId = $app->input->getString('account_id', '');
        $phoneId   = $app->input->getString('phone_id', '');
        $tplId     = $app->input->getString('template_id', '');
        $configId  = $app->input->getUInt('config_id', 0);

        // account validation
        if (empty($accountId)) {
            VCMHttpDocument::getInstance($app)->close(400, 'Missing account or phone ID.');
        }

        // find account record
        $accountRecord = $model->getItem([
            'idchannel'  => VikChannelManagerConfig::WHATSAPP,
            'account_id' => $accountId,
            'phone_id'   => $phoneId,
        ]);

        if (!$accountRecord) {
            VCMHttpDocument::getInstance($app)->close(404, 'Could not find WhatsApp Business Account data.');
        }

        if (empty($tplId)) {
            VCMHttpDocument::getInstance($app)->close(400, 'Missing template ID.');
        }

        if (empty($accountRecord->settings['configurations'][$configId])) {
            VCMHttpDocument::getInstance($app)->close(404, 'Could not find account configuration data.');
        }

        // wrap the template message configuration onto a registry
        $copyAccount = clone $accountRecord;
        unset($copyAccount->settings['configurations']);
        $configRegistry = VCMWhatsappTemplateParser::getInstance($accountRecord->settings['configurations'][$configId], $copyAccount, $configId);

        // output requested message template details
        VCMHttpDocument::getInstance($app)->json([
            'id'            => $configRegistry->getMetaID(),
            'status'        => $configRegistry->getMetaStatus(),
            'editable'      => $configRegistry->isEditable(),
            'account_phone' => sprintf('%s__%s', $configRegistry->getAccountID(), $configRegistry->getPhoneID()),
            'listings'      => $configRegistry->getListings(),
            'lang_code'     => $configRegistry->getLanguageCode(),
            'name'          => $configRegistry->getName(),
            'category'      => $configRegistry->getMetaCategory(),
            'components'    => [
                'header' => [
                    'format'  => $configRegistry->getHeaderFormat(),
                    'content' => $configRegistry->getHeaderContent(),
                    'handle'  => $configRegistry->getExampleHandle('header'),
                    'mime'    => $configRegistry->getHeaderMimeType(),
                ],
                'body' => [
                    'format'  => 'text',
                    'content' => $configRegistry->getBodyText(),
                ],
                'footer' => [
                    'format'  => 'text',
                    'content' => $configRegistry->getFooterText(),
                ],
                'buttons' => [
                    'url' => [
                        'enabled' => $configRegistry->hasButtonURL(),
                        'content' => $configRegistry->getButtonURLText(),
                        'value'   => $configRegistry->getButtonURL(),
                        'type'    => $configRegistry->getButtonURLType(),
                    ],
                    'phone' => [
                        'enabled' => $configRegistry->hasButtonPhone(),
                        'content' => $configRegistry->getButtonPhoneText(),
                        'value'   => $configRegistry->getButtonPhone(),
                    ],
                ],
            ],
            'template' => $configRegistry->getDataValues(),
        ]);
    }

    /**
     * AJAX endpoint to send a message template to a recipient phone number.
     * 
     * @return  void
     */
    public function sendMessageTemplate()
    {
        $app = JFactory::getApplication();

        if (!JSession::checkToken()) {
            // missing CSRF-proof token
            VCMHttpDocument::getInstance($app)->close(403, JText::_('JINVALID_TOKEN'));
        }

        // access model
        $model = VCMMessagingAccountsModel::getInstance();

        // gather request values
        $accountId = $app->input->getString('account_id', '');
        $phoneId   = $app->input->getString('phone_id', '');
        $tplId     = $app->input->getString('template_id', '');
        $configId  = $app->input->getUInt('config_id', 0);
        $phone     = $app->input->getString('phone_number', '');
        $orderId   = $app->input->getUInt('order_id', 0);

        // account validation
        if (empty($accountId)) {
            VCMHttpDocument::getInstance($app)->close(400, 'Missing account or phone ID.');
        }

        // find account record
        $accountRecord = $model->getItem([
            'idchannel'  => VikChannelManagerConfig::WHATSAPP,
            'account_id' => $accountId,
            'phone_id'   => $phoneId,
        ]);

        if (!$accountRecord) {
            VCMHttpDocument::getInstance($app)->close(404, 'Could not find WhatsApp Business Account data.');
        }

        if (empty($tplId)) {
            VCMHttpDocument::getInstance($app)->close(400, 'Missing template ID.');
        }

        if (empty($accountRecord->settings['configurations'][$configId])) {
            VCMHttpDocument::getInstance($app)->close(404, 'Could not find account configuration data.');
        }

        if (empty($phone)) {
            VCMHttpDocument::getInstance($app)->close(400, 'Missing recipient phone number.');
        }

        // optional booking registry
        $bookingRegistry = null;
        if ($orderId) {
            // load and wrap booking details within a registry
            $bookingRegistry = VBOBookingRegistry::getInstance(['id' => $orderId]);
        }

        // send message template
        try {
            $sendResult = (new VCMWhatsappModelService($accountRecord->account_id, $accountRecord->phone_id))
                ->sendTemplate(
                    $phone,
                    $accountRecord,
                    $configId,
                    [
                        'decorator' => new VCMMessagingTemplateDecoratorBooking($bookingRegistry),
                    ]
                );
        } catch (Exception $e) {
            // abort on error
            VCMHttpDocument::getInstance($app)->close($e->getCode() ?: 500, $e->getMessage());
        }

        // output requested message template details
        VCMHttpDocument::getInstance($app)->json($sendResult);
    }

    /**
     * AJAX endpoint to update the supported listings for all the templates with a certain name.
     * 
     * @return  void
     */
    public function updateTemplateListings()
    {
        $app = JFactory::getApplication();

        try {
            if (!JSession::checkToken()) {
                // missing CSRF-proof token
                throw new RuntimeException(JText::_('JINVALID_TOKEN'), 403);
            }

            // gather request values
            $accountId = $app->input->getString('account_id', '');
            $phoneId   = $app->input->getString('phone_id', '');
            $tplName   = $app->input->getString('template', '');
            $listings  = (array) $app->input->getInt('listings', []);

            // account validation
            if (empty($accountId)) {
                throw new RuntimeException('Missing account or phone ID.', 401);
            }

            // access model
            $model = VCMMessagingAccountsModel::getInstance();

            // find account record
            $accountRecord = $model->getItem([
                'idchannel'  => VikChannelManagerConfig::WHATSAPP,
                'account_id' => $accountId,
                'phone_id'   => $phoneId,
            ]);

            if (!$accountRecord) {
                throw new RuntimeException('Could not find WhatsApp Business Account data.', 404);
            }

            if (empty($tplName)) {
                throw new RuntimeException('Missing template ID.', 400);
            }

            if ($listings) {
                // convert any possible category ID into a list of listing IDs
                $listings = VikBooking::getAvailabilityInstance(true)->loadRooms($listings, 0, true);
            }

            // iterate all account configurations in search of a matching template
            foreach ($accountRecord->settings['configurations'] as &$tplConfig) {
                if ($tplConfig['name'] !== $tplName) {
                    continue;
                }

                // template found, update listings
                $tplConfig['listings'] = array_keys($listings);
            }

            // save account record with updated template configuration
            if (!$model->update($accountRecord)) {
                throw new RuntimeException('Could not update account record with new template configuration.', 500);
            }

        } catch (Exception $error) {
            VCMHttpDocument::getInstance($app)->close($error->getCode() ?: 500, $error->getMessage() ?: 'Error');
        }

        // preserve only listing ID and name
        $listings = array_values(array_map(function($l) {
            return [
                'id' => $l['id'],
                'name' => $l['name'],
            ];
        }, $listings));

        // send details for all selected listings
        VCMHttpDocument::getInstance($app)->json(['listings' => $listings]);
    }
}
