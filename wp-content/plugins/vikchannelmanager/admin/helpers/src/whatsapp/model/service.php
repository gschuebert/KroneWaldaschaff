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
 * WhatsApp Model Service implementation.
 * 
 * @since   1.9.19
 */
final class VCMWhatsappModelService
{
    /** @var string */
    private string $wabaId;

    /** @var string */
    private string $phoneId;

    /** @var array */
    private array $allowedMedias = [
        'image' => [
            'jpg',
            'jpeg',
            'png',
            'gif',
        ],
        'video' => [
            'mp4',
            'mov',
            'quicktime',
        ],
        'document' => [
            'pdf',
            'rtf',
            'txt',
            'doc',
            'docx',
            'xls',
            'xlsx',
            'ppt',
            'pptx',
        ],
    ];

    /**
     * Class constructor will bind the messaging account properties.
     * 
     * @param   string  $wabaId     WhatsApp Business Account ID.
     * @param   string  $phoneId    WhatsApp Business Phone ID.
     */
    public function __construct(string $wabaId, string $phoneId)
    {
        $this->wabaId = $wabaId;
        $this->phoneId = $phoneId;
    }

    /**
     * Sends a message template via a WhatsApp Business Account and phone number to a recipient.
     * 
     * @param   string  $recipient  Recipient phone number.
     * @param   object  $account    The messaging account record.
     * @param   int     $configId   The messaging account template configuration index.
     * @param   array   $data       Associative list of data for sending the message.
     * 
     * @return  object
     * 
     * @throws  Exception
     */
    public function sendTemplate(string $recipient, object $account, int $configId, array $data = [])
    {
        // access messaging accounts model
        $maModel = VCMMessagingAccountsModel::getInstance();

        // access requestor
        $requestor = VCMWhatsappRequestor::getInstance(['server' => 'hotels']);

        // template configuration registry
        $configRegistry = VCMWhatsappTemplateParser::getInstance($account->settings['configurations'][$configId], $account, $configId);

        // scan all media file URLs within the message template configuration
        $mediaFileUrls = $configRegistry->getMediaFileURLs($needUpload = true);
        foreach ($mediaFileUrls as $mediaUrl) {
            // upload media file
            $mediaUploadId = $requestor->getFileUploadMedia($account->account_id, $account->phone_id, $mediaUrl);

            // register media upload ID onto current media URL
            $configRegistry->setMediaUploadId($mediaUrl, $mediaUploadId);
        }

        if ($mediaFileUrls) {
            // update template configuration with the new media details for caching purposes
            $account->settings['configurations'][$configId] = $configRegistry->getConfigurationData();
            $maModel->update($account);
        }

        // build message template data
        $msgTplData = $configRegistry->buildMessageTemplateData($data['decorator'] ?? null);

        // send message template
        $result = $requestor->sendMessageTemplate($account->account_id, $account->phone_id, $recipient, $msgTplData);

        if (empty($result->messages[0]->id)) {
            throw new UnexpectedValueException('Unexpected message template sending result.', 400);
        }

        return (object) [
            'id'   => $result->messages[0]->id,
            'text' => $configRegistry->getMessagePreview($data['decorator'] ?? null),
        ];
    }

    /**
     * Sends a free-text message via a WhatsApp Business Account and phone number to a recipient.
     * 
     * @param   string  $recipient  Recipient phone number.
     * @param   string  $message    The text message to send.
     * @param   object  $account    The messaging account record.
     * @param   array   $data       Associative list of data for sending the message.
     * 
     * @return  object
     * 
     * @throws  Exception
     */
    public function sendMessage(string $recipient, string $message, object $account, array $data = [])
    {
        // access requestor
        $requestor = VCMWhatsappRequestor::getInstance(['server' => 'hotels']);

        // send text message
        $result = $requestor->sendTextMessage($account->account_id, $account->phone_id, $recipient, $message);

        if (empty($result->messages[0]->id)) {
            throw new UnexpectedValueException('Unexpected text message sending result.', 400);
        }

        return (object) [
            'id'   => $result->messages[0]->id,
            'text' => $message,
        ];
    }

    /**
     * Sends a media message via a WhatsApp Business Account and phone number to a recipient.
     * 
     * @param   string  $recipient  Recipient phone number.
     * @param   string  $mediaUrl   The media URL.
     * @param   ?string $message    Optional media caption text.
     * @param   object  $account    The messaging account record.
     * @param   array   $data       Associative list of data for sending the message.
     * 
     * @return  object
     * 
     * @throws  Exception
     */
    public function sendMedia(string $recipient, string $mediaUrl, ?string $message, object $account, array $data = [])
    {
        // get media type
        $mediaType = $this->getMediaURLType($mediaUrl);

        if (!$mediaType) {
            throw new Exception('Unsupported media file type.', 400);
        }

        // access requestor
        $requestor = VCMWhatsappRequestor::getInstance(['server' => 'hotels']);

        // upload media file
        $mediaUploadId = $requestor->getFileUploadMedia($account->account_id, $account->phone_id, $mediaUrl);

        // send media message
        $result = $requestor->sendMediaMessage($account->account_id, $account->phone_id, $recipient, [
            'media_id'   => $mediaUploadId,
            'media_type' => $mediaType,
            'media_name' => basename((string) parse_url($mediaUrl, PHP_URL_PATH)),
            'caption'    => $message,
        ]);

        if (empty($result->messages[0]->id)) {
            throw new UnexpectedValueException('Unexpected media message sending result.', 400);
        }

        return (object) [
            'id'   => $result->messages[0]->id,
            'text' => $message ?: $mediaUrl,
        ];
    }

    /**
     * Sends a message reaction via a WhatsApp Business Account and phone number to a recipient.
     * 
     * @param   string  $recipient  Recipient phone number.
     * @param   string  $messageId  The message ID to react to.
     * @param   string  $emoji      The reaction emoji.
     * @param   object  $account    The messaging account record.
     * @param   array   $data       Associative list of data for sending the message.
     * 
     * @return  object
     * 
     * @throws  Exception
     */
    public function sendReaction(string $recipient, string $messageId, string $emoji, object $account, array $data = [])
    {
        // access requestor
        $requestor = VCMWhatsappRequestor::getInstance(['server' => 'hotels']);

        // send message reaction
        $result = $requestor->sendMessageReaction($account->account_id, $account->phone_id, $recipient, [
        	'message_id' => $messageId,
        	'emoji'      => $emoji,
        ]);

        if (empty($result->messages[0]->id)) {
            throw new UnexpectedValueException('Unexpected message reaction sending result.', 400);
        }

        return (object) [
            'id'   => $result->messages[0]->id,
            'text' => $emoji,
        ];
    }

    /**
     * Sends a location message via a WhatsApp Business Account and phone number to a recipient.
     * 
     * @param   string  $recipient  Recipient phone number.
     * @param   object  $account    The messaging account record.
     * @param   array   $data       Associative list of data for sending the message.
     * 
     * @return  object
     * 
     * @throws  Exception
     */
    public function sendLocation(string $recipient, object $account, array $data = [])
    {
        // access requestor
        $requestor = VCMWhatsappRequestor::getInstance(['server' => 'hotels']);

        // send message reaction
        $result = $requestor->sendLocationMessage($account->account_id, $account->phone_id, $recipient, [
            'latitude'  => $data['latitude'] ?? null,
            'longitude' => $data['longitude'] ?? null,
            'name'      => $data['name'] ?? null,
            'address'   => $data['address'] ?? null,
        ]);

        if (empty($result->messages[0]->id)) {
            throw new UnexpectedValueException('Unexpected location message sending result.', 400);
        }

        return (object) [
            'id'   => $result->messages[0]->id,
            'text' => implode("\n", array_filter([
                (!empty($data['name']) ? "*{$data['name']}*" : null),
                $data['address'] ?? null,
                implode(', ', [($data['latitude'] ?? ''), ($data['longitude'] ?? '')]),
            ])),
        ];
    }

    /**
     * Given a media URL, exctracts its extension and determines the media type.
     * 
     * @param   string  $mediaUrl   The media file URL to evaluate.
     * 
     * @return  ?string             Media file type for WhatsApp, or null.
     */
    private function getMediaURLType(string $mediaUrl)
    {
        // get extension from media URL
        $fileExt = strtolower((string) pathinfo((string) parse_url($mediaUrl, PHP_URL_PATH), PATHINFO_EXTENSION));

        foreach ($this->allowedMedias as $mediaType => $mediaExtensions) {
            if (in_array($fileExt, $mediaExtensions)) {
                return $mediaType;
            }
        }

        return null;
    }
}
