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
 * WhatsApp Requestor implementation.
 * 
 * @since   1.9.19
 */
final class VCMWhatsappRequestor
{
    /**
     * @var  array
     */
    private array $options = [];

    /**
     * Proxy to quickly access the object.
     * 
     * @param   array   $options    Options to bind.
     */
    public static function getInstance(array $options = [])
    {
        return new static($options);
    }

    /**
     * Class constructor will bind the options.
     * 
     * @param   array   $options    Options to bind.
     */
    public function __construct(array $options = [])
    {
        $this->setOptions($options);
    }

    /**
     * Performs a POST request towards E4jConnect to obtain
     * a media file upload handle identifier for later use.
     * Mainly needed to go through message template review.
     * 
     * @param   string  $wabaId     The WhatsApp Business Account ID.
     * @param   string  $fileUrl    The file URL to upload.
     * 
     * @return  object              Remote file upload handle ID, mime type and media format.
     * 
     * @throws  Exception
     */
    public function getFileUploadHandle(string $wabaId, string $fileUrl)
    {
        // start transporter on proper endpoint
        $transporter = new E4jConnectRequest($this->getEndpoint('upload/' . $wabaId), true);
        $transporter->setBearerAuth(VikChannelManager::getApiKey(true), 'application/json');
        $transporter->setPostFields([
            'file_url' => $fileUrl,
        ]);

        try {
            // make the request and expect a JSON response (with "file_handle" and "file_mime" properties)
            $result = $transporter->fetch('POST', 'json');

            // normalize file mime type into a supported media format
            $fileFormat = 'document';
            if (preg_match('/^image/i', $result->file_mime)) {
                $fileFormat = 'image';
            } elseif (preg_match('/^video/i', $result->file_mime)) {
                $fileFormat = 'video';
            } elseif (preg_match('/^audio/i', $result->file_mime)) {
                $fileFormat = 'audio';
            }
            $result->file_format = $fileFormat;
        } catch (Exception $e) {
            // propagate the error
            throw new Exception(sprintf('File upload handle - %s', $e->getMessage()), $e->getCode() ?: 500);
        }

        return $result;
    }

    /**
     * Performs a POST request towards E4jConnect to obtain
     * a media identifier by uploading a file to be used for
     * sending messages (free-form or template) with media.
     * 
     * @param   string  $wabaId     The WhatsApp Business Account ID.
     * @param   string  $phoneId    The WhatsApp Business Phone ID.
     * @param   string  $fileUrl    The file URL to upload.
     * 
     * @return  string              Remote file upload media ID.
     * 
     * @throws  Exception
     */
    public function getFileUploadMedia(string $wabaId, string $phoneId, string $fileUrl)
    {
        // start transporter on proper endpoint
        $transporter = new E4jConnectRequest($this->getEndpoint("upload/{$wabaId}/phone/{$phoneId}"), true);
        $transporter->setBearerAuth(VikChannelManager::getApiKey(true), 'application/json');
        $transporter->setPostFields([
            'file_url' => $fileUrl,
        ]);

        try {
            // make the request and expect a JSON response
            return $transporter->fetch('POST', 'json')->id;
        } catch (Exception $e) {
            // propagate the error
            throw new Exception(sprintf('File upload media - %s', $e->getMessage()), $e->getCode() ?: 500);
        }
    }

    /**
     * Performs a POST request towards E4jConnect to send a message template to a recipient.
     * 
     * @param   string  $wabaId         The WhatsApp Business Account ID.
     * @param   string  $phoneId        The WhatsApp Business Phone ID.
     * @param   string  $phoneRecipient The recipient phone number.
     * @param   array   $messTplData    The message template data.
     * 
     * @return  object                  Message template sending result.
     * 
     * @throws  Exception
     */
    public function sendMessageTemplate(string $wabaId, string $phoneId, string $phoneRecipient, array $messTplData)
    {
        // start transporter on proper endpoint
        $transporter = new E4jConnectRequest($this->getEndpoint("accounts/{$wabaId}/messaging/{$phoneId}/template"), true);
        $transporter->setBearerAuth(VikChannelManager::getApiKey(true), 'application/json');
        $transporter->setPostFields([
            'phone_number'     => $phoneRecipient,
            'message_tpl_data' => $messTplData,
        ]);

        try {
            // make the request and expect a JSON response
            return $transporter->fetch('POST', 'json');
        } catch (Exception $e) {
            // propagate the error
            throw new Exception(sprintf('Send message template - %s', $e->getMessage()), $e->getCode() ?: 500);
        }
    }

    /**
     * Performs a POST request towards E4jConnect to send a free-text message to a recipient.
     * 
     * @param   string  $wabaId         The WhatsApp Business Account ID.
     * @param   string  $phoneId        The WhatsApp Business Phone ID.
     * @param   string  $phoneRecipient The recipient phone number.
     * @param   string  $message        The text message to send.
     * 
     * @return  object                  Free-text message sending result.
     * 
     * @throws  Exception
     */
    public function sendTextMessage(string $wabaId, string $phoneId, string $phoneRecipient, string $message)
    {
        // start transporter on proper endpoint
        $transporter = new E4jConnectRequest($this->getEndpoint("accounts/{$wabaId}/messaging/{$phoneId}/free-text"), true);
        $transporter->setBearerAuth(VikChannelManager::getApiKey(true), 'application/json');
        $transporter->setPostFields([
            'phone_number' => $phoneRecipient,
            'message'      => $message,
        ]);

        try {
            // make the request and expect a JSON response
            return $transporter->fetch('POST', 'json');
        } catch (Exception $e) {
            // propagate the error
            throw new Exception(sprintf('Send free-text message - %s', $e->getMessage()), $e->getCode() ?: 500);
        }
    }

    /**
     * Performs a POST request towards E4jConnect to send a media message to a recipient.
     * 
     * @param   string  $wabaId         The WhatsApp Business Account ID.
     * @param   string  $phoneId        The WhatsApp Business Phone ID.
     * @param   string  $phoneRecipient The recipient phone number.
     * @param   array   $mediaData      The media data to send.
     * 
     * @return  object                  Media message sending result.
     * 
     * @throws  Exception
     */
    public function sendMediaMessage(string $wabaId, string $phoneId, string $phoneRecipient, array $mediaData)
    {
        // start transporter on proper endpoint
        $transporter = new E4jConnectRequest($this->getEndpoint("accounts/{$wabaId}/messaging/{$phoneId}/media"), true);
        $transporter->setBearerAuth(VikChannelManager::getApiKey(true), 'application/json');
        $transporter->setPostFields([
            'phone_number' => $phoneRecipient,
            'media_type'   => $mediaData['media_type'] ?? null,
            'media_id'     => $mediaData['media_id'] ?? null,
            'media_name'   => $mediaData['media_name'] ?? null,
            'caption'      => $mediaData['caption'] ?? null,
        ]);

        try {
            // make the request and expect a JSON response
            return $transporter->fetch('POST', 'json');
        } catch (Exception $e) {
            // propagate the error
            throw new Exception(sprintf('Send media message - %s', $e->getMessage()), $e->getCode() ?: 500);
        }
    }

    /**
     * Performs a POST request towards E4jConnect to send a message reaction to a recipient's message.
     * 
     * @param   string  $wabaId         The WhatsApp Business Account ID.
     * @param   string  $phoneId        The WhatsApp Business Phone ID.
     * @param   string  $phoneRecipient The recipient phone number.
     * @param   array   $reactionData   The message reaction data.
     * 
     * @return  object                  Media message sending result.
     * 
     * @throws  Exception
     */
    public function sendMessageReaction(string $wabaId, string $phoneId, string $phoneRecipient, array $reactionData)
    {
        // start transporter on proper endpoint
        $transporter = new E4jConnectRequest($this->getEndpoint("accounts/{$wabaId}/messaging/{$phoneId}/reaction"), true);
        $transporter->setBearerAuth(VikChannelManager::getApiKey(true), 'application/json');
        $transporter->setPostFields([
            'phone_number' => $phoneRecipient,
            'message_id'   => $reactionData['message_id'] ?? null,
            'emoji'        => $reactionData['emoji'] ?? null,
        ]);

        try {
            // make the request and expect a JSON response
            return $transporter->fetch('POST', 'json');
        } catch (Exception $e) {
            // propagate the error
            throw new Exception(sprintf('Send message reaction - %s', $e->getMessage()), $e->getCode() ?: 500);
        }
    }

    /**
     * Performs a POST request towards E4jConnect to send a location message to a recipient.
     * 
     * @param   string  $wabaId         The WhatsApp Business Account ID.
     * @param   string  $phoneId        The WhatsApp Business Phone ID.
     * @param   string  $phoneRecipient The recipient phone number.
     * @param   array   $locationData   The location data to send.
     * 
     * @return  object                  Location message sending result.
     * 
     * @throws  Exception
     */
    public function sendLocationMessage(string $wabaId, string $phoneId, string $phoneRecipient, array $locationData)
    {
        // start transporter on proper endpoint
        $transporter = new E4jConnectRequest($this->getEndpoint("accounts/{$wabaId}/messaging/{$phoneId}/location"), true);
        $transporter->setBearerAuth(VikChannelManager::getApiKey(true), 'application/json');
        $transporter->setPostFields([
            'phone_number' => $phoneRecipient,
            'latitude'     => $locationData['latitude'] ?? null,
            'longitude'    => $locationData['longitude'] ?? null,
            'name'         => $locationData['name'] ?? null,
            'address'      => $locationData['address'] ?? null,
        ]);

        try {
            // make the request and expect a JSON response
            return $transporter->fetch('POST', 'json');
        } catch (Exception $e) {
            // propagate the error
            throw new Exception(sprintf('Send location message - %s', $e->getMessage()), $e->getCode() ?: 500);
        }
    }

    /**
     * Performs a POST request towards E4jConnect to create a message template.
     * 
     * @param   string  $wabaId     The WhatsApp Business Account ID.
     * @param   array   $tplData    The message template data.
     * 
     * @return  string              The created message template ID.
     * 
     * @throws  Exception
     */
    public function createMessageTemplate(string $wabaId, array $tplData)
    {
        // start transporter on proper endpoint
        $transporter = new E4jConnectRequest($this->getEndpoint("accounts/{$wabaId}/templates"), true);
        $transporter->setBearerAuth(VikChannelManager::getApiKey(true), 'application/json');
        $transporter->setPostFields([
            'tpl_data' => $tplData,
        ]);

        try {
            // make the request and expect a JSON response
            return $transporter->fetch('POST', 'json');
        } catch (Exception $e) {
            // propagate the error
            throw new Exception(sprintf('Create message template - %s', $e->getMessage()), $e->getCode() ?: 500);
        }
    }

    /**
     * Performs a PUT request towards E4jConnect to update a message template.
     * 
     * @param   string  $wabaId     The WhatsApp Business Account ID.
     * @param   string  $tplId      The WhatsApp Business Template ID.
     * @param   array   $tplData    The message template data.
     * 
     * @return  string              The updated message template ID.
     * 
     * @throws  Exception
     */
    public function updateMessageTemplate(string $wabaId, string $tplId, array $tplData)
    {
        // start transporter on proper endpoint
        $transporter = new E4jConnectRequest($this->getEndpoint("accounts/{$wabaId}/templates/{$tplId}"), true);
        $transporter->setBearerAuth(VikChannelManager::getApiKey(true), 'application/json');
        $transporter->setPostFields([
            'tpl_data' => $tplData,
        ]);

        try {
            // make the request and expect a JSON response
            return $transporter->fetch('PUT', 'json');
        } catch (Exception $e) {
            // propagate the error
            throw new Exception(sprintf('Update message template - %s', $e->getMessage()), $e->getCode() ?: 500);
        }
    }

    /**
     * Performs a GET request towards E4jConnect to get the list of configured message templates.
     * 
     * @param   string  $wabaId  The WhatsApp Business Account ID.
     * 
     * @return  object[]
     * 
     * @throws  Exception
     */
    public function getMessageTemplates(string $wabaId)
    {
        // start transporter on proper endpoint
        $transporter = new E4jConnectRequest($this->getEndpoint("accounts/{$wabaId}/templates/"), true);
        $transporter->setBearerAuth(VikChannelManager::getApiKey(true), 'application/json');

        try {
            // make the request and expect a JSON response
            return $transporter->fetch('GET', 'json');
        } catch (Exception $e) {
            // propagate the error
            throw new Exception(sprintf('Get message template - %s', $e->getMessage()), $e->getCode() ?: 500);
        }
    }

    /**
     * Performs a GET request towards E4jConnect to get the details of a message template.
     * 
     * @param   string  $wabaId     The WhatsApp Business Account ID.
     * @param   string  $tplId      The WhatsApp Template ID.
     * 
     * @return  object
     * 
     * @throws  Exception
     */
    public function getMessageTemplateDetails(string $wabaId, string $tplId)
    {
        // start transporter on proper endpoint
        $transporter = new E4jConnectRequest($this->getEndpoint("accounts/{$wabaId}/templates/{$tplId}"), true);
        $transporter->setBearerAuth(VikChannelManager::getApiKey(true), 'application/json');

        try {
            // make the request and expect a JSON response
            return $transporter->fetch('GET', 'json');
        } catch (Exception $e) {
            // propagate the error
            throw new Exception(sprintf('Get message template - %s', $e->getMessage()), $e->getCode() ?: 500);
        }
    }

    /**
     * Performs a DELETE request towards E4jConnect to delete a message template.
     * 
     * @param   string  $wabaId     The WhatsApp Business Account ID.
     * @param   string  $tplId      The WhatsApp Template ID.
     * @param   string  $tplName    Template name is needed along with the ID.
     * 
     * @return  true
     * 
     * @throws  Exception
     */
    public function deleteMessageTemplate(string $wabaId, string $tplId, string $tplName)
    {
        // start transporter on proper endpoint
        $transporter = new E4jConnectRequest($this->getEndpoint("accounts/{$wabaId}/templates/{$tplId}"), true);
        $transporter->setBearerAuth(VikChannelManager::getApiKey(true), 'application/json');
        $transporter->setPostFields([
            'tpl_name' => $tplName,
        ]);

        try {
            // make the request
            $transporter->fetch('DELETE', 'json');
        } catch (Exception $e) {
            // propagate the error
            throw new Exception(sprintf('Delete message template - %s', $e->getMessage()), $e->getCode() ?: 500);
        }

        return true;
    }

    /**
     * Binds the requestor options.
     * 
     * @param   array   $options    Options to bind.
     * 
     * @return  static
     */
    public function setOptions(array $options)
    {
        $this->options = $options;

        return $this;
    }

    /**
     * Returns the API endpoint to perform a request towards E4jConnect.
     * 
     * @param   ?string     $urlPath    Optional URL path beyond base URI.
     * 
     * @return  string                  Final or base E4jConnect API endpoint URL.
     */
    private function getEndpoint(?string $urlPath = null)
    {
        if (!empty($this->options['url'])) {
            // use the injected URI
            return $this->options['url'];
        }

        // get base endpoint URI
        switch ($this->options['server'] ?? '') {
            case 'slave':
                $endpoint = 'https://slave.e4jconnect.com/channelmanager/v2/whatsapp/';
                break;
            case 'hotels':
                $endpoint = 'https://hotels.e4jconnect.com/channelmanager/v2/whatsapp/';
                break;
            default:
                $endpoint = 'https://e4jconnect.com/channelmanager/v2/whatsapp/';
                break;
        }

        if ($urlPath) {
            $endpoint .= ltrim($urlPath, '/');
        }

        return $endpoint;
    }
}
