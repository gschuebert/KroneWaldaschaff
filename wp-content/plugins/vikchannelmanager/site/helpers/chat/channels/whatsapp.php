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
 * WhatsApp Business class handler for the guest messages.
 * 
 * @since   1.9.19
 */
class VCMChatChannelWhatsapp extends VCMChatHandler
{
    /**
     * The channel name.
     *
     * @var string
     */
    protected $channelName = 'whatsapp';

    /**
     * Finds the WahtsApp messaging account data for the current booking.
     * 
     * @return  array
     */
    protected function getAccountData()
    {
        $dbo = JFactory::getDbo();

        $q = $dbo->getQuery(true)
            ->select('*')
            ->from($dbo->qn('#__vikbooking_orders', 'o'))
            ->where($dbo->qn('o.id') . ' = ' . (int) $this->id_order);

        $dbo->setQuery($q);
        $booking = $dbo->loadAssoc();

        if (!$booking) {
            // do not proceed when the booking is not found
            return [];
        }

        // access booking-messaging data
        $ota_type_data = !empty($booking['ota_type_data']) ? (array) json_decode($booking['ota_type_data'], true) : [];

        foreach ((array) ($ota_type_data['macc'] ?? []) as $data) {
            if (VikChannelManagerConfig::WHATSAPP == ($data['provider'] ?? null)) {
                // exact messaging account found
                return $data;
            }
        }

        // when no accounts are attached to the reservation, rely on the
        // configured messaging accounts to find the first eligible one

        // build booking registry
        $registry = VBOBookingRegistry::getInstance($booking);

        // access the messaging accounts model
        $model = VCMMessagingAccountsModel::getInstance();

        // get all eligible messaging accounts, if any
        $configurations = $model->getConfigurationsData(
            new VCMMessagingTemplateDecoratorBooking($registry),
            [
                'listings' => $registry->getBookedListingIds(),
            ]
        );

        if ($configurations) {
            // apply the first eligible messaging account configuration
            $accountData = (object) [
                'idchannel'  => VikChannelManagerConfig::WHATSAPP,
                'account_id' => $configurations[0]['account_id'],
                'phone_id'   => $configurations[0]['phone_id'],
            ];

            $model->setBookingAccountProvider($registry, $accountData);

            // return the first eligible messaging account configuration
            return $configurations[0];
        }

        // nothing found
        return [];
    }

    /**
     * Finds the last message in a thread sent by the guest/host.
     * Used to reply to a guest message by the host.
     * 
     * @param   int     $idthread   the VCM thread ID.
     * @param   string  $reciptype  the recipient type, defaults to host.
     * 
     * @return  mixed   false on failure, message object record otherwise.
     */
    protected function getLastThreadMessage($idthread, $reciptype = 'host')
    {
        // adjust recipient type to 'host' if 'hotel' given
        $reciptype = strtolower($reciptype) == 'hotel' ? 'host' : $reciptype;

        $dbo = JFactory::getDbo();

        $q = $dbo->getQuery(true)
            ->select($dbo->qn('m') . '.*')
            ->select($dbo->qn('t.ota_thread_id'))
            ->from($dbo->qn('#__vikchannelmanager_threads_messages', 'm'))
            ->leftJoin($dbo->qn('#__vikchannelmanager_threads', 't') . ' ON ' . $dbo->qn('m.idthread') . ' = ' . $dbo->qn('t.id'))
            ->where($dbo->qn('m.idthread') . ' = ' . (int) $idthread)
            ->where($dbo->qn('m.recip_type') . ' = ' . $dbo->q($reciptype))
            ->order($dbo->qn('m.dt') . ' DESC');

        $dbo->setQuery($q, 0, 1);
        $message = $dbo->loadObject();

        if (!$message) {
            // unset the where clause and look just for any message on this thread
            $q->clear('where')->where($dbo->qn('m.idthread') . ' = ' . (int)$idthread);

            $dbo->setQuery($q, 0, 1);
            $message = $dbo->loadObject();
        }

        if (!$message) {
            $this->setError('No guest messages found in this thread.');
            return false;
        }

        return $message;
    }

    /**
     * @override
     * 
     * We set a higher syncTime for the threads messages.
     * 
     * @return  void
     */
    protected function prepareOptions()
    {
        $this->set('syncTime', 10);

        return;
    }

    /**
     * @inheritDoc
     */
    public function shouldDownloadNew($interval = 30)
    {
        // never download new messages
        return false;
    }

    /**
     * @inheritDoc
     */
    public function supportsReactions()
    {
        return true;
    }

    /**
     * @override
     * 
     * Check here if we are uploading a supported attachment.
     *
     * @param   array    $file  The details of the uploaded file.
     *
     * @return  bool  True if supported, false otherwise.
     */
    public function checkAttachment(array $file)
    {
        // make sure we have a MIME type
        if (empty($file['type'])) {
            return false;
        }

        // additional allowed document mime types
        $docMimeTypes = [
            'text/plain',
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.ms-excel',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/vnd.ms-powerpoint',
            'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'application/x-iwork-pages-sffpages',
            'application/vnd.apple.pages',
            'application/x-iwork-numbers-sffnumbers',
            'application/vnd.apple.numbers',
            'audio/ogg; codecs=opus',
        ];

        if (in_array($file['type'], $docMimeTypes)) {
            return true;
        }

        /**
         * Accept images (png, gif, jpg), videos (mp4, quicktime) and documents.
         */
        return preg_match("/^image\/(png|jpe?g|gif)|video\/(mp4|quicktime|mov)|audio\/ogg|application\/(pdf|ms-excel|rtf)$/", $file['type']);
    }

    /**
     * Returns the supported file extension from the given mime type.
     * 
     * @param   string  $mimeType   The file mime type.
     * 
     * @return  string  The supported file extension.
     */
    protected function getFileExtension(string $mimeType)
    {
        // special mime types
        $specialMimeTypes = [
            'text/plain' => 'txt',
            'application/msword' => 'doc',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
            'application/vnd.ms-excel' => 'xls',
            'application/ms-excel' => 'xls',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
            'application/vnd.ms-powerpoint' => 'ppt',
            'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
            'video/quicktime' => 'mov',
            'application/x-iwork-pages-sffpages' => 'pages',
            'application/vnd.apple.pages' => 'pages',
            'application/x-iwork-numbers-sffnumbers' => 'numbers',
            'application/vnd.apple.numbers' => 'numbers',
        ];

        if (isset($specialMimeTypes[$mimeType])) {
            // supported special extension
            return $specialMimeTypes[$mimeType];
        }

        // default to second mime type chunk
        $ext = explode('/', $mimeType)[1];
        // get rid of secondary header information (e.g. audio/ogg; codecs=opus)
        $ext = explode(';', $ext)[0];

        return trim($ext);
    }

    /**
     * @override
     * 
     * No threads to ever download for the current reservation.
     * 
     * @return  object   Always an empty object.
     */
    protected function downloadThreads()
    {
        // default empty data information
        $stored = new stdClass;
        $stored->newThreads  = 0;
        $stored->newMessages = 0;

        return $stored;
    }

    /**
     * @override
     * 
     * Sends a new message to the guest by making the request to e4jConnect.
     * The new thread and message is immediately stored onto the db and returned.
     * 
     * @param   VCMChatMessage  $message    The message object to send.
     * 
     * @return  mixed           stdClass object on success, false otherwise.
     */
    public function send(VCMChatMessage $message)
    {
        // get messaging account data
        $accountData = $message->get('account') ?: $this->getAccountData();
        if (!$accountData) {
            $this->setError('Empty messaging account data');
            return false;
        }

        // cast messaging account to object
        $accountData = (object) $accountData;

        // collect OTA thread ID (phone recipient) when sending a message template
        $ota_thread_id = preg_replace('/[^0-9]+/', '', (string) $message->get('idthread') ?: $message->get('recipient'));

        try {
            if ($location = $message->get('location')) {
                // send location message
                $sendResult = (new VCMWhatsappModelService($accountData->account_id, $accountData->phone_id))
                    ->sendLocation(
                        $message->get('recipient', ''),
                        $accountData,
                        (array) $location
                    );
            } else {
                // send message template
                if ($quoteId = $message->get('quote_id')) {
                    // use the quote decorator by injecting the given quote record ID
                    $templateDecorator = new VCMMessagingTemplateDecoratorQuote((int) $quoteId);
                } elseif ($quoteData = $message->get('quote_data')) {
                    // use the quote decorator by injecting the given quote record data with booking records
                    $templateDecorator = new VCMMessagingTemplateDecoratorQuote($quoteData);
                } else {
                    // default to booking decorator
                    $templateDecorator = new VCMMessagingTemplateDecoratorBooking(VBOBookingRegistry::getInstance($this->booking));
                }

                // perform the sending operation for the message template with the proper decorator
                $sendResult = (new VCMWhatsappModelService($accountData->account_id, $accountData->phone_id))
                    ->sendTemplate(
                        $message->get('recipient', ''),
                        $accountData,
                        (int) $message->get('message_template'),
                        [
                            'decorator' => $templateDecorator,
                        ]
                    );
            }
        } catch (Exception $e) {
            // abort on error
            $this->setError($e->getMessage());
            return false;
        }

        // prepare new thread object to be saved
        $newthread = [
            'idorder'       => $this->booking['id'],
            'channel'       => $this->channelName,
            'ota_thread_id' => $ota_thread_id,
        ];

        // check if the thread exists at this point
        $prev_thread_id = $this->threadExists($newthread);
        if ($prev_thread_id) {
            // set the ID property for an update of the current thread
            $newthread['id'] = $prev_thread_id;
        }

        // subject and type are usually set to these values at the first message
        $newthread['subject'] = $message->get('subject', 'WhatsApp');
        $newthread['type']    = 'Contextual';
        // set last updated to current date time
        $newthread['last_updated'] = JFactory::getDate()->toSql();

        // save new thread or update the existing record
        $vcm_thread_id = $this->saveThread($newthread);
        if ($vcm_thread_id === false) {
            $this->setError('Could not store thread.');
            return false;
        }
        // set the new ID property for the response object
        $newthread['id'] = $vcm_thread_id;

        // prepare new message object
        $newmessage = [
            'idthread'       => $vcm_thread_id,
            'ota_message_id' => $sendResult->id ?? null,
            'sender_id'      => null,
            'sender_name'    => $message->get('sender_name', null),
            'sender_type'    => 'Hotel',
            'recip_type'     => 'Guest',
            'dt'             => JFactory::getDate()->toSql(),
            'content'        => $message->getContent() ?: $sendResult->text ?? null,
            'attachments'    => json_encode($message->getAttachments()),
        ];

        // save new message
        $vcm_mess_id = $this->saveMessage($newmessage, (bool) $message->markPreviousReplied());
        if ($vcm_mess_id === false) {
            $this->setError('Could not store message.');
            return false;
        }
        // set the new ID property for the response object
        $newmessage['id'] = $vcm_mess_id;

        // return the result object
        return (object) [
            'thread'  => (object) $newthread,
            'message' => (object) $newmessage,
        ];
    }

    /**
     * @override
     * 
     * Sends a reply to the guest by making the request to e4jConnect.
     * The new message is immediately stored onto the db and returned.
     * 
     * @param   VCMChatMessage  $message    the message object to be sent.
     * 
     * @return  mixed           stdClass object on success, false otherwise.
     */
    public function reply(VCMChatMessage $message)
    {
        // collect current thread ID
        $thread_id = preg_replace('/[^0-9]+/', '', (string) ($message->get('idthread') ?: $message->get('recipient')));

        // make sure we are posting a message to an existing thread
        $lastmessage = $this->getLastThreadMessage($thread_id);
        if (!$lastmessage) {
            return false;
        }

        // when replying without a message template, check the "24-hour CSW"
        if (!strcasecmp((string) $lastmessage->recip_type, 'Hotel')) {
            // ensure the 24-hour customer service window is open
            if (JFactory::getDate($lastmessage->dt)->modify('+24 hours') < JFactory::getDate('now')) {
                $this->setError('Cannot send text messages outside the 24-hour customer service window. Send a message template instead.');
                return false;
            }
        }

        // get OTA thread ID to obtain the phone recipient
        $phoneRecipient = $this->normalizePhoneRecipient((string) ($this->getThread($thread_id)->ota_thread_id ?? ''));

        // get messaging account data
        $accountData = $message->get('account') ?: $this->getAccountData();
        if (!$accountData) {
            $this->setError('Empty messaging account data.');
            return false;
        }

        // cast messaging account to object
        $accountData = (object) $accountData;

        if (!$message->getContent() && !$message->getAttachments()) {
            $this->setError('No message content or attachments to send.');
            return false;
        }

        // process message
        $sendResult = null;

        // determine the type of message(s) to send
        if (!$message->getAttachments()) {
            try {
                // send free-text message
                $sendResult = (new VCMWhatsappModelService($accountData->account_id, $accountData->phone_id))
                    ->sendMessage(
                        $phoneRecipient,
                        $message->getContent(),
                        $accountData,
                        [
                            'booking' => VBOBookingRegistry::getInstance($this->booking),
                        ]
                    );
            } catch (Exception $e) {
                // abort on error
                $this->setError($e->getMessage());
                return false;
            }
        } else {
            // send one media message per attachment
            foreach ($message->getAttachments() as $attachmentUrl) {
                try {
                    // send media message
                    $mediaResult = (new VCMWhatsappModelService($accountData->account_id, $accountData->phone_id))
                        ->sendMedia(
                            $phoneRecipient,
                            $attachmentUrl,
                            $message->getContent(),
                            $accountData,
                            [
                                'booking' => VBOBookingRegistry::getInstance($this->booking),
                            ]
                        );

                    // ovewrite global sending result only if not set
                    if (!$sendResult) {
                        $sendResult = $mediaResult;
                    }
                } catch (Exception $e) {
                    // abort on error
                    $this->setError($e->getMessage());
                    return false;
                }
            }
        }

        // prepare new message object for saving
        $newmessage = [
            'idthread'       => $lastmessage->idthread,
            'ota_message_id' => $sendResult->id ?? null,
            'in_reply_to'    => $lastmessage->ota_message_id,
            'sender_name'    => $message->get('sender_name', null),
            'sender_type'    => 'Hotel',
            'recip_type'     => 'Guest',
            'dt'             => $message->get('dt', JFactory::getDate()->toSql()),
            'content'        => $message->getContent(),
            'attachments'    => json_encode($message->getAttachments()),
        ];

        // save new message
        $vcm_mess_id = $this->saveMessage($newmessage, (bool) $message->markPreviousReplied());
        if ($vcm_mess_id === false) {
            $this->setError('Could not store reply message.');
            return false;
        }
        // set the new ID property for the response object
        $newmessage['id'] = $vcm_mess_id;

        // update thread last_updated
        $thread = [
            'id'            => $lastmessage->idthread,
            'last_updated'  => $newmessage['dt'],
        ];
        $this->saveThread($thread);

        // return the result object
        return (object) [
            'thread'  => (object) $thread,
            'message' => (object) $newmessage,
        ];
    }

    /**
     * @inheritDoc
     */
    public function sendReaction($data)
    {
        $data = (object) $data;

        if (empty($data->idthread) || empty($data->idmessage)) {
            throw new InvalidArgumentException('Missing required data.', 400);
        }

        // get all chat threads
        $threads = array_filter($this->getThreads(), function($thread) use ($data) {
            return $thread->id == $data->idthread;
        });

        // get the desired thread
        $thread = array_shift($threads);

        if (empty($thread->ota_thread_id)) {
            throw new Exception('Could not find the OTA thread record.', 404);
        }

        // get OTA thread ID to obtain the phone recipient
        $phoneRecipient = $this->normalizePhoneRecipient((string) ($thread->ota_thread_id ?? ''));

        // get messaging account data
        $accountData = $this->getAccountData();
        if (!$accountData) {
            throw new Exception('Empty messaging account data.', 404);
        }

        // cast messaging account to object
        $accountData = (object) $accountData;

        try {
            // send message reaction
            $sendResult = (new VCMWhatsappModelService($accountData->account_id, $accountData->phone_id))
                ->sendReaction(
                    $phoneRecipient,
                    $data->ota_message_id,
                    $data->emoji,
                    $accountData,
                    [
                        'booking' => VBOBookingRegistry::getInstance($this->booking),
                    ]
                );

            // save the message reaction
            return $this->saveReaction($data);
        } catch (Exception $e) {
            // propagate the error
            throw new Exception(sprintf('Could not send or save message reaction: %s', $e->getMessage()), $e->getCode() ?: 500);
        }
    }

    /**
     * @inheritDoc
     * 
     * We need to locally download the attachments as the server where they are hosted
     * seems to remove them after their expiration (3600 seconds, 1 hour).
     */
    public function saveMessage($data, $prev_replied = true)
    {
        // always cast to object
        $data = (object) $data;

        if (!empty($data->content)) {
            // convert WhatsApp markup into standard HTML
            $data->content = VCMWhatsappTemplateRenderer::renderMarkup($data->content);
        }

        $destinationPath = VBO_CUSTOMERS_PATH . '/messaging';
        $destinationUri = VBO_CUSTOMERS_URI . 'messaging/';

        if (!empty($data->attachments)) {
            // decode from JSON if we have a string
            if (is_string($data->attachments)) {
                $data->attachments = (array) json_decode($data->attachments, true);
            }

            $attachments = [];

            foreach ($data->attachments as $url) {
                try {
                    // check whether the URL has been already saved locally
                    if (strpos($url, JUri::root()) === 0) {
                        // the URL contains the current host, go ahead
                        throw new Exception;
                    }

                    // start HTTP transporter
                    $transporter = new E4jConnectRequest($url, true);

                    // default to same file name used by the channel with no query arguments
                    $filename = explode('?', basename($url))[0];

                    if (preg_match('/e4jconnect\.com/', $url)) {
                        // set authentication header to connect to E4jConnect
                        $transporter->setBearerAuth(VikChannelManager::getApiKey(true));
                    }

                    // download remote file content from URL
                    $rawResponse = $transporter->fetch('GET');

                    // make sure the file name has got a file extension
                    if (!preg_match('/\.[a-z0-9]{3,}$/i', $filename)) {
                        // check if the file extension is available in the response headers
                        $fileMimeType = (string) $transporter->getResponseContentType();

                        if (!$this->checkAttachment(['type' => $fileMimeType])) {
                            // do not register this unsupported file type
                            continue;
                        }

                        // append file extension to file name from detected mime-type
                        $filename .= '.' . $this->getFileExtension($fileMimeType);
                    } elseif (preg_match('/\.(php|html)$/i', $filename)) {
                        // do not register this kind of files
                        continue;
                    }

                    // if provided, prepend the thread ID
                    if (!empty($data->idthread)) {
                        $filename = $data->idthread . '-' . $filename;
                    }

                    // save file locally
                    if (!JFile::write($destinationPath . '/' . $filename, $rawResponse)) {
                        // unable to write the file
                        throw new Exception;
                    }

                    // overwrite the default file URL with the local one
                    $url = $destinationUri . $filename;
                } catch (Exception $error) {
                    // unable to download the file, keep using the original URL
                }

                // register the new URL within the array
                $attachments[] = $url;
            }

            // stringify the attachments array again before the saving process
            $data->attachments = json_encode($attachments);
        }

        // invoke parent to save the message
        return parent::saveMessage($data, $prev_replied);
    }

    /**
     * @override
     * 
     * Abstract method used to inform e4jConnect that the last-read point has changed.
     * For WhatsApp there is no need to mark messages as read.
     *
     * @param   object   $message   The message object. Thread details
     *                              can be accessed through the "thread" property.
     * 
     * @return  bool     True on success, false otherwise.
     */
    protected function notifyReadingPoint($message)
    {
        return true;
    }

    /**
     * Normalizes a phone number string by making sure it start with a plus
     * character. WhatsApp OTA thread IDs always contain only numbers, but
     * recipient phone numbers should use the prefix for better accuracy.
     * 
     * @param   string  $phone  The raw phone recipient number.
     * 
     * @return  string          Normalized phone recipient number.
     */
    public function normalizePhoneRecipient(string $phone)
    {
        if (!$phone) {
            // do not proceed
            return $phone;
        }

        // keep only numbers
        $phone = preg_replace('/[^0-9]+/', '', $phone);

        if (substr($phone, 0, 2) === '00') {
            // get rid of leading 00
            $phone = substr($phone, 2);
        }

        // prepend plus sign
        return '+' . $phone;
    }
}
