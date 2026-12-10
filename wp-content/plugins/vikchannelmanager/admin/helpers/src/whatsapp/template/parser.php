<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

// No direct access
defined('ABSPATH') or die('No script kiddies please!');

/**
 * Whatsapp message template parser implementation.
 * 
 * @since   1.9.19
 */
final class VCMWhatsappTemplateParser
{
    /**
     * @var  array
     */
    private array $tplConfig = [];

    /**
     * @var  ?object
     */
    private ?object $account = null;

    /**
     * @var  ?int
     */
    private ?int $configIndex = null;

    /**
     * Class constructor will bind the given properties.
     * 
     * @param   array    $tplConfig    Template configuration data.
     * @param   ?object  $account      Optional messaging account record.
     * @param   ?int     $configIndex  Account configuration index.
     */
    public function __construct(array $tplConfig, ?object $account = null, ?int $configIndex = null)
    {
        $this->tplConfig = $tplConfig;
        $this->account = $account;
        $this->configIndex = $configIndex;
    }

    /**
     * Proxy for immediately accessing the object.
     * 
     * @see  __construct()
     */
    public static function getInstance(array $tplConfig, ?object $account = null, ?int $configIndex = null)
    {
        return new static($tplConfig, $account, $configIndex);
    }

    /**
     * Returns the template configuration data.
     * 
     * @return  array
     */
    public function getConfigurationData()
    {
        return $this->tplConfig;
    }

    /**
     * Returns the account record, if any.
     * 
     * @return  ?object
     */
    public function getAccountRecord()
    {
        return $this->account;
    }

    /**
     * Returns the current configuration index.
     * 
     * @return  ?int
     */
    public function getConfigIndex()
    {
        return $this->configIndex;
    }

    /**
     * Updates the current configuration index.
     * 
     * @param   ?int    $index  Current configuration index.
     * 
     * @return  static
     */
    public function setConfigIndex(?int $index)
    {
        $this->configIndex = $index;

        return $this;
    }

    /**
     * Returns the template name.
     * 
     * @return  string
     */
    public function getName()
    {
        return $this->tplConfig['name'];
    }

    /**
     * Returns the template language code (en).
     * 
     * @return  string
     */
    public function getLanguageCode()
    {
        return $this->tplConfig['data']['language'];
    }

    /**
     * Returns the template system language tag (en-GB).
     * 
     * @return  string|null
     */
    public function getLanguageTag(?array $languages = null)
    {
        if (!$languages) {
            // load system languages
            $languages = VikBooking::getVboApplication()->getKnownLanguages();
        }

        // get WhatsApp language code
        $code = $this->getLanguageCode();

        // iterate system languages in search of a matching one
        foreach ($languages as $lang) {
            // cut the language tag at the same length of the WhatsApp code
            $tag = substr($lang['tag'] ?? '', 0, strlen($code));

            if (!strcasecmp($tag, $code)) {
                // language identified
                return $lang['tag'];
            }
        }

        return null;
    }

    /**
     * Returns the template listing IDs, if any.
     * 
     * @return  array   Empty array for all listings.
     */
    public function getListings()
    {
        return (array) $this->tplConfig['listings'];
    }

    /**
     * Returns the template listing names, if any.
     * 
     * @return  array   Empty array for all listings.
     */
    public function getListingNames()
    {
        $listingIds = $this->getListings();

        if (!$listingIds) {
            return [];
        }

        static $roomNames = null;

        if ($roomNames === null) {
            $roomNames = VikBooking::getAvailabilityInstance(true)->loadRooms();
        }

        return array_map(function($id) use ($roomNames) {
            return $roomNames[$id]['name'] ?? $id;
        }, $listingIds);
    }

    /**
     * Returns the account name, optionally inclusive of phone number.
     * 
     * @param   bool    $wPhone     True to also include the phone number.
     * 
     * @return  string
     */
    public function getAccountName(bool $wPhone = true)
    {
        if (!$this->account) {
            return '';
        }

        if (!$wPhone) {
            return $this->account->account_name ?? '';
        }

        return sprintf('%s (%s)', $this->account->account_name ?? '', $this->account->phone_number ?? '');
    }

    /**
     * Returns the account ID.
     * 
     * @return  string
     */
    public function getAccountID()
    {
        return $this->account->account_id ?? '';
    }

    /**
     * Returns the phone ID.
     * 
     * @return  string
     */
    public function getPhoneID()
    {
        return $this->account->phone_id ?? '';
    }

    /**
     * Returns the meta-data array.
     * 
     * @return  array
     */
    public function getMetaData()
    {
        return (array) $this->tplConfig['meta'] ?? [];
    }

    /**
     * Returns the meta-data ID property.
     * 
     * @return  string
     */
    public function getMetaID()
    {
        return (string) $this->tplConfig['meta']['id'] ?? '';
    }

    /**
     * Returns the meta-data status property.
     * 
     * @return  string
     */
    public function getMetaStatus()
    {
        return (string) $this->tplConfig['meta']['status'] ?? '';
    }

    /**
     * Returns the meta-data category property.
     * 
     * @return  string
     */
    public function getMetaCategory()
    {
        return (string) $this->tplConfig['meta']['category'] ?? '';
    }

    /**
     * Tells if the template has got an APPROVED meta-data status.
     * 
     * @return  bool
     */
    public function isApproved()
    {
        return !strcasecmp($this->getMetaStatus(), 'APPROVED');
    }

    /**
     * Tells if the template has got a REJECTED meta-data status.
     * 
     * @return  bool
     */
    public function isRejected()
    {
        return !strcasecmp($this->getMetaStatus(), 'REJECTED') || !strcasecmp($this->getMetaStatus(), 'DISABLED');
    }

    /**
     * Tells if the template is editable, only certain statuses are.
     * 
     * @return  bool
     */
    public function isEditable()
    {
        // get template status
        $status = $this->getMetaStatus();

        return !strcasecmp($status, 'APPROVED') || !strcasecmp($status, 'REJECTED') || !strcasecmp($status, 'PAUSED');
    }

    /**
     * Attempts to fetch a specific message component type.
     * 
     * @param   string  $type   Component type identifier.
     * 
     * @return  ?array          Component associative data or null.
     */
    public function getComponent(string $type)
    {
        foreach ((array) ($this->tplConfig['data']['components'] ?? []) as $cmp) {
            if (($cmp['type'] ?? '') === $type) {
                // component found
                return $cmp;
            }
        }

        return null;
    }

    /**
     * Tells whether a specific message component type exists.
     * 
     * @param   string  $type   Component type identifier.
     * 
     * @return  bool
     */
    public function hasComponent(string $type)
    {
        // access requested component
        $cmp = $this->getComponent($type);

        return isset($cmp);
    }

    /**
     * Attempts to fetch the text of the message body component.
     * 
     * @return  ?string     Body component text or null.
     */
    public function getBodyText()
    {
        // access body component
        $body = $this->getComponent('body');

        return $body['text'] ?? null;
    }

    /**
     * Attempts to fetch the text of the message footer component.
     * 
     * @return  ?string     Footer component text or null.
     */
    public function getFooterText()
    {
        // access footer component
        $footer = $this->getComponent('footer');

        return $footer['text'] ?? null;
    }

    /**
     * Attempts to fetch the content of the message header component (text or media URL).
     * 
     * @return  ?string     Header component content.
     */
    public function getHeaderContent()
    {
        // access header component
        $header = $this->getComponent('header');

        if (($header['format'] ?? '') === 'text') {
            return $header['text'] ?? null;
        }

        if (($header['format'] ?? '') === 'location') {
            return '📍Location';
        }

        return $this->getComponentMediaURL('header');
    }

    /**
     * Detects the message header component format.
     * 
     * @return  ?string     Header component format.
     */
    public function getHeaderFormat()
    {
        // access header component
        $header = $this->getComponent('header');

        if (($header['format'] ?? '') === 'text') {
            return 'text';
        }

        if (($header['format'] ?? '') === 'image') {
            return 'image';
        }

        return $header['format'] ?? null;
    }

    /**
     * Attempts to fetch the media mime type of the message header component.
     * 
     * @return  ?string     Header component media mime type.
     */
    public function getHeaderMimeType()
    {
        // access header component
        $header = $this->getComponent('header');

        if (($header['format'] ?? 'text') !== 'text') {
            return $this->getComponentMediaMime('header');
        }

        return null;
    }

    /**
     * Attempts to get an example handle from a component.
     * 
     * @param   string  $component  The template component name.
     * 
     * @return  ?string             Example upload handle or null.
     */
    public function getExampleHandle(string $component)
    {
        // access component data
        $data = $this->getComponent($component);

        return $data['example'][$component . '_handle'][0] ?? null;
    }

    /**
     * Returns the first media format for the given component, if any.
     * 
     * @param   string  $component  The template component name.
     * 
     * @return  ?string             First component media format or null.
     */
    public function getComponentMediaFormat(string $component)
    {
        $componentMediaFiles = array_values(array_filter($this->getMediaFiles(), function($mediaFile) use ($component) {
            return ($mediaFile['component'] ?? '') === $component;
        }));

        return $componentMediaFiles[0]['format'] ?? null;
    }

    /**
     * Returns the first media file URL for the given component, if any.
     * 
     * @param   string  $component  The template component name.
     * 
     * @return  ?string             First component media file URL or null.
     */
    public function getComponentMediaURL(string $component)
    {
        $componentMediaFiles = array_values(array_filter($this->getMediaFiles(), function($mediaFile) use ($component) {
            return ($mediaFile['component'] ?? '') === $component;
        }));

        return $componentMediaFiles[0]['media_url'] ?? null;
    }

    /**
     * Returns the first media upload ID for the given component, if any.
     * 
     * @param   string  $component  The template component name.
     * 
     * @return  ?string             First component media upload ID or null.
     */
    public function getComponentMediaID(string $component)
    {
        $componentMediaFiles = array_values(array_filter($this->getMediaFiles(), function($mediaFile) use ($component) {
            return ($mediaFile['component'] ?? '') === $component;
        }));

        return $componentMediaFiles[0]['media_upload_id'] ?? null;
    }

    /**
     * Returns the first media file mime type for the given component, if any.
     * 
     * @param   string  $component  The template component name.
     * 
     * @return  ?string             First component media file mime type or null.
     */
    public function getComponentMediaMime(string $component)
    {
        $componentMediaFiles = array_values(array_filter($this->getMediaFiles(), function($mediaFile) use ($component) {
            return ($mediaFile['component'] ?? '') === $component;
        }));

        return $componentMediaFiles[0]['media_mime'] ?? null;
    }

    /**
     * Returns a list of all template media files and related information.
     * 
     * @return  array   List of template media files data.
     */
    public function getMediaFiles()
    {
        $mediaFiles = [];

        foreach ($this->tplConfig['media'] as $media) {
            if (!empty($media['media_url'])) {
                // push eligible media file
                $mediaFiles[] = $media;
            }
        }

        return $mediaFiles;
    }

    /**
     * Returns a list of all template media files, eventually filtered
     * by those who need to be uploaded or re-uploaded with a media-id.
     * 
     * @param   bool    $needUpload     True to get only those media files that need uploading.
     * 
     * @return  array                   Numeric list of media file URLs, if any.
     */
    public function getMediaFileURLs(bool $needUpload = false)
    {
        $mediaFiles = $this->getMediaFiles();

        if ($needUpload) {
            // filter media files by only including those who need a valid media-upload-id
            $cacheLimit = 60 * 60 * 24 * 2;
            $mediaFiles = array_filter($mediaFiles, function($mediaFile) use ($cacheLimit) {
                return empty($mediaFile['media_upload_id']) || empty($mediaFile['media_upload_ts']) || ($mediaFile['media_upload_ts'] + $cacheLimit) < time();
            });
        }

        // return the list of eligible media URLs, if any
        return array_column($mediaFiles, 'media_url');
    }

    /**
     * Updates the upload ID and timestamp for a media URL.
     * 
     * @param   string  $url       The media file URL.
     * @param   string  $uploadId  The media upload ID.
     * 
     * @return  bool               True if at least one media file was updated.
     */
    public function setMediaUploadId(string $url, string $uploadId)
    {
        // current timestamp
        $nowTs = time();

        // flag for media URL found
        $found = false;

        // scan all media files
        foreach ($this->tplConfig['media'] as &$media) {
            // check if the media URL matches the given URL
            if ($media['media_url'] == $url) {
                // set or overwrite media upload properties
                $media['media_upload_id'] = $uploadId;
                $media['media_upload_ts'] = $nowTs;

                // go ahead with other media files
                $found = true;
                continue;
            }
        }

        // unset last reference
        unset($media);

        // return the operation result
        return $found;
    }

    /**
     * Attempts to fetch the list of body parameter names.
     * 
     * @return  array     List of body parameter names, if any.
     */
    public function getBodyParameters()
    {
        // access body component
        $body = $this->getComponent('body');

        if (!empty($body['example']['body_text_named_params'])) {
            return array_column($body['example']['body_text_named_params'], 'param_name');
        }

        return [];
    }

    /**
     * Tells whether the template has got a button URL defined.
     * 
     * @return  bool
     */
    public function hasButtonURL()
    {
        // access buttons component
        $cmp = $this->getComponent('buttons');

        foreach ((array) ($cmp['buttons'] ?? []) as $btn) {
            if (($btn['type'] ?? '') === 'url' && !empty($btn['url'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Attempts to fetch the HREF (CTA type) of the button URL.
     * 
     * @return  ?string
     */
    public function getButtonURL()
    {
        // access buttons component
        $cmp = $this->getComponent('buttons');

        foreach ((array) ($cmp['buttons'] ?? []) as $btn) {
            if (($btn['type'] ?? '') === 'url' && !empty($btn['url'])) {
                return $btn['url'];
            }
        }

        return null;
    }

    /**
     * Attempts to fetch the real type of the button URL
     * 
     * @return  ?string
     */
    public function getButtonURLType()
    {
        return $this->tplConfig['btn_url_tag'] ?? null;
    }

    /**
     * Attempts to fetch the text of the button URL.
     * 
     * @return  ?string
     */
    public function getButtonURLText()
    {
        // access buttons component
        $cmp = $this->getComponent('buttons');

        foreach ((array) ($cmp['buttons'] ?? []) as $btn) {
            if (($btn['type'] ?? '') === 'url' && !empty($btn['url'])) {
                return $btn['text'] ?? null;
            }
        }

        return null;
    }

    /**
     * Tells whether the template has got a PHONE NUMBER button defined.
     * 
     * @return  bool
     */
    public function hasButtonPhone()
    {
        // access buttons component
        $cmp = $this->getComponent('buttons');

        foreach ((array) ($cmp['buttons'] ?? []) as $btn) {
            if (($btn['type'] ?? '') === 'phone_number' && !empty($btn['phone_number'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Attempts to fetch the tel of the PHONE NUMBER button.
     * 
     * @return  ?string
     */
    public function getButtonPhone()
    {
        // access buttons component
        $cmp = $this->getComponent('buttons');

        foreach ((array) ($cmp['buttons'] ?? []) as $btn) {
            if (($btn['type'] ?? '') === 'phone_number' && !empty($btn['phone_number'])) {
                return $btn['phone_number'];
            }
        }

        return null;
    }

    /**
     * Attempts to fetch the text of the PHONE NUMBER button.
     * 
     * @return  ?string
     */
    public function getButtonPhoneText()
    {
        // access buttons component
        $cmp = $this->getComponent('buttons');

        foreach ((array) ($cmp['buttons'] ?? []) as $btn) {
            if (($btn['type'] ?? '') === 'phone_number' && !empty($btn['phone_number'])) {
                return $btn['text'] ?? null;
            }
        }

        return null;
    }

    /**
     * Returns a list of data values for the current account and template.
     * 
     * @return  array
     */
    public function getDataValues()
    {
        return array_values(array_filter([
            [
                'type'  => 'business',
                'text'  => 'Business',
                'value' => $this->account->business_name ?? '',
                'sub'   => $this->account->business_id ?? '',
            ],
            [
                'type'  => 'account',
                'text'  => 'Account',
                'value' => $this->account->account_name ?? '',
                'sub'   => $this->account->account_id ?? '',
            ],
            [
                'type'  => 'phone',
                'text'  => 'Phone',
                'value' => sprintf('%s (%s)', $this->account->phone_name ?? '', $this->account->phone_number ?? ''),
                'sub'   => $this->account->phone_id ?? '',
            ],
            [
                'type'  => 'tpl_name',
                'text'  => 'Template Name',
                'value' => $this->getName(),
                'sub'   => $this->getMetaID(),
            ],
            [
                'type'  => 'tpl_status',
                'text'  => 'Status',
                'value' => $this->getMetaStatus(),
            ],
            [
                'type'  => 'tpl_category',
                'text'  => 'Category',
                'value' => $this->getMetaCategory(),
            ],
            [
                'type'  => 'lang_code',
                'text'  => 'Language Code',
                'value' => $this->getLanguageCode(),
            ],
            [
                'type'  => 'listings',
                'text'  => 'Listings',
                'value' => implode(', ', $this->getListingNames()) ?: JText::_('VCM_ALL_LISTINGS'),
            ],
            [
                'type'   => 'header',
                'text'   => 'Header',
                'format' => $this->getHeaderFormat(),
                'value'  => $this->getHeaderContent(),
                'mime'   => $this->getHeaderMimeType(),
            ],
            [
                'type'  => 'body',
                'text'  => 'Body',
                'value' => $this->getBodyText(),
            ],
            [
                'type'  => 'footer',
                'text'  => 'Footer',
                'value' => $this->getFooterText(),
            ],
            [
                'type'  => 'btnurl',
                'text'  => 'URL Button',
                'value' => $this->hasButtonURL() ? JText::_('JYES') : JText::_('JNO'),
            ],
            [
                'type'  => 'btnphone',
                'text'  => 'Phone Button',
                'value' => $this->hasButtonPhone() ? JText::_('JYES') : JText::_('JNO'),
            ],
        ], function($dataValue) {
            return !empty($dataValue['value']);
        }));
    }

    /**
     * Builds the preview of the message template.
     * 
     * @param   VCMMessagingTemplateDecorator|null  $decorator  Optional template decorator instance.
     * 
     * @return  string
     */
    public function getMessagePreview(?VCMMessagingTemplateDecorator $decorator = null)
    {
        // access model
        $model = VCMMessagingAccountsModel::getInstance();

        // get body component text
        $bodyText = $this->getBodyText();

        // extract variables from body component
        $bodyParameters = $model->extractTemplateVariables($bodyText);

        foreach ($model->matchTemplateVariables($bodyParameters, $decorator) as $paramVar => $paramValue) {
            $bodyText = str_replace('{{' . $paramVar . '}}', $paramValue, $bodyText);
        }

        return $bodyText;
    }

    /**
     * Builds the HTML preview of the message template.
     * 
     * @param   VCMMessagingTemplateDecorator|null  $decorator  Optional template decorator instance.
     * 
     * @return  string
     */
    public function getPreviewHTML(?VCMMessagingTemplateDecorator $decorator = null)
    {
        // build component values
        $headerContent = $this->getHeaderContent();
        $headerFormat  = $this->getHeaderFormat();
        $headerMime    = $this->getHeaderMimeType();

        if ($headerFormat === 'image') {
            // image header component
            $headerContent = '<img src="' . JHtml::_('esc_attr', $headerContent) . '" />';
        } else if ($headerFormat === 'video') {
            // video header component
            $headerContent = '<video controls><source src="' . JHtml::_('esc_attr', $headerContent) . '" type="' . JHtml::_('esc_attr', $headerMime) . '"></source></video>';
        } else if ($headerFormat === 'location') {
            // location header component
            $headerContent = '<div class="location-preview">'
                . '<img src="' . VCM_ADMIN_URI . 'assets/css/images/map-placeholder.jpg">'
                . '<div class="location-details"><strong>' . VikBooking::getFrontTitle() . '</strong><br><small>Main Street Area 10, City 00001, RM</small></div>'
                . '</div>';
        } else if ($headerFormat && $headerFormat != 'text') {
            // document header component (generic link to file)
            $headerContent = '<div class="vcm-wa-tpl-prevw-header-doc">'
                . '<i class="' . VikBookingIcons::i('file-pdf') . '"></i>'
                . '<strong>' . basename($headerContent) . '</strong>'
                . '<a href="' . JHtml::_('esc_attr', $headerContent) . '" target="_blank"><i class="' . VikBookingIcons::i('arrow-alt-circle-down') . '"></i></a>'
                . '</div>';
        }

        $bodyContent   = VCMWhatsappTemplateRenderer::renderMarkup($this->getMessagePreview($decorator));
        $footerContent = $this->getFooterText();
        $timeContent   = JHtml::_('date', 'now', 'H:i');

        $buttons = '';

        if ($this->hasButtonURL()) {
            $buttons .= '<div class="vcm-wa-tpl-prevw-action cta-url"><a href="javascript:void(0)"><i class="' . VikBookingIcons::i('external-link') . '"></i> <span>' . $this->getButtonURLText() . '</span></a></div>';
        }

        if ($this->hasButtonPhone()) {
            $buttons .= '<div class="vcm-wa-tpl-prevw-action cta-phone"><a href="javascript:void(0)"><i class="' . VikBookingIcons::i('phone') . '"></i> <span>' . $this->getButtonPhoneText() . '</span></a></div>';
        }

        // return the HTML preview string
        return <<<HTML
            <div class="vcm-wa-tpl-prevw-container">
                <div class="vcm-wa-tpl-prevw-container-inner">
                    <div class="vcm-wa-tpl-prevw-content">
                        <div class="vcm-wa-tpl-prevw-content-inner">
                            <div class="vcm-wa-tpl-prevw-content-body">
                                <div class="vcm-wa-tpl-prevw-header">$headerContent</div>
                                <div class="vcm-wa-tpl-prevw-message">$bodyContent</div>
                                <div class="vcm-wa-tpl-prevw-footer">
                                    <span class="vcm-wa-tpl-prevw-footer-lbl">$footerContent</span> <span class="vcm-wa-tpl-prevw-footer-time">$timeContent</span>
                                </div>
                            </div>
                            $buttons
                        </div>
                    </div>
                </div>
            </div>
        HTML;
    }

    /**
     * Builds the message template data for sending a message template.
     * Template components should only be included in case of parameters (variables).
     * 
     * @param   VCMMessagingTemplateDecorator|null  $decorator  Optional template decorator instance.
     * 
     * @return  array
     */
    public function buildMessageTemplateData(?VCMMessagingTemplateDecorator $decorator = null)
    {
        // access model
        $model = VCMMessagingAccountsModel::getInstance();

        // build header component (only in case of variables, hence not when it's text)
        $header = null;
        $headerFormat = $this->getHeaderFormat();

        if ($headerFormat) {
            if ($headerFormat === 'location') {
                // fetch location details
                $location = $decorator ? (array) $decorator->getLocation() : [];

                // prevent errors in case of missing coordinates
                if (empty($location['latitude']) || empty($location['longitude'])) {
                    throw new UnexpectedValueException('Missing mandatory location details.', 400);
                }

                // location header
                $header = [
                    'type' => 'header',
                    'parameters' => [
                        [
                            'type' => 'location',
                            'location' => array_filter($location),
                        ],
                    ],
                ];
            } else if ($headerFormat !== 'text') {
                // media header
                $header = [
                    'type' => 'header',
                    'parameters' => [
                        [
                            'type' => $headerFormat,
                            $headerFormat => [
                                'id' => $this->getComponentMediaID('header'),
                            ],
                        ],
                    ],
                ];

                if ($headerFormat === 'document') {
                    // include document file name
                    $header['parameters'][0]['document']['filename'] = basename((string) $this->getComponentMediaURL('header'));
                }
            }
        }

        // build body component
        $bodyParameters = $model->extractTemplateVariables($this->getBodyText());
        $body = [
            'type' => 'body',
            'parameters' => [],
        ];
        foreach ($model->matchTemplateVariables($bodyParameters, $decorator) as $paramVar => $paramValue) {
            $body['parameters'][] = [
                'type'           => 'text',
                'parameter_name' => $paramVar,
                'text'           => $paramValue,
            ];
        }
        if (!$body['parameters']) {
            // when no variables needed, do not specify the component at all
            $body = null;
        }

        // build footer component (does not support variables at all)
        $footer = null;

        // build buttons component
        $buttons = null;

        $indexButton = 0;

        if (($urlType = $this->getButtonURL()) && preg_match("/}}$/", $urlType)) {
            $buttons = [
                'type'     => 'button',
                'sub_type' => 'url',
                'index'    => $indexButton++,
                'parameters' => [
                    [
                        'type' => 'text',
                        'text' => ($decorator ? $decorator->getURL(
                            preg_replace("/[{}]+/", '', $this->tplConfig['btn_url_tag'] ?? '{{booking}}'),
                            $relative = true
                        ) : 'your-booking-url'),
                    ],
                ],
            ];
        }

        // build message template data
        $data = [
            'name' => $this->getName(),
            'language' => [
                'code' => $this->getLanguageCode(),
            ],
            'components' => array_values(array_filter([
                $header,
                $body,
                $footer,
                $buttons,
            ])),
        ];

        // return message template payload
        return $data;
    }
}
