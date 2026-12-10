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
 * Webhook notification for new messages.
 * 
 * @since 1.9.19
 */
class VCMWebhookNotificationWhatsappNewmessagereceived extends VCMWebhookNotificationaware
{
    /**
     * @inheritDoc
     */
    public function process(VCMLogInterface $logger)
    {
        // convert payload data into an array for a better ease of use
        $data = (new JRegistry($this->payload->get('data', [])))->toArray();

        // make sure the WABA ID exists
        if (empty($data['waba_id'])) {
            throw new VCMWebhookExceptionPreventRetry('Missing WABA ID.', 400);
        }

        // make sure the phone ID exists
        if (empty($data['phone_id'])) {
            throw new VCMWebhookExceptionPreventRetry('Missing phone ID.', 400);
        }

        $messages = $data['messages'] ?? [];

        if (!$messages) {
            // abort as we have no messages to process
            $logger->warning('No messages to process...');
            return;
        }

        // fetch WABA record for given ID and phone
        $account = VCMMessagingAccountsModel::getInstance()->getItem([
            'account_id' => $data['waba_id'],
            'phone_id' => $data['phone_id'],
        ]);

        if (!$account) {
            // WABA not yet configured... Throw an exception to retry later
            throw new DomainException('Missing WABA configuration.', 404);
        }

        foreach ($messages as $message) {
            // obtain sender phone number (or BSUID)
            $from = $message['from'] ?? ($message['from_user_id'] ?? null);

            if (!$from) {
                throw new VCMWebhookExceptionPreventRetry('Missing phone sender.', 400);
            }

            /** @var object */
            $resource = $this->identifyChatResource($from);

            if ($resource->type === 'booking') {
                $logger->info('Booking #{id} ({status}) detected for this conversation.', [
                    'id' => $resource->booking->id,
                    'status' => $resource->booking->status,
                ]);

                // send message through the booking WhatsApp thread
                $result = $this->saveThreadMessage($resource->booking->id, $message, $logger);
            } else {
                $logger->info('No booking detected for this conversation.');

                // send message through chat session
                $result = $this->saveChatSession($data, $message, $resource->session, $logger);
            }

            // log the process result
            $logger->notice("Message collection completed.\n\n```\n{result}\n```", [
                'result' => json_encode($result, JSON_PRETTY_PRINT),
            ]);
        }
    }

    /**
     * According to the message sender, evaluates the proper messaging channel among
     * booking threads and chat sessions.
     * 
     * @param   string  $from  Either a phone number or a BSUID.
     * 
     * @return  object  The channel details object.
     */
    protected function identifyChatResource(string $from)
    {
        // search eligible booking by phone
        $booking = $this->searchBooking($from);

        // 1. Prefer a non-pending booking
        if ($booking && $booking->status !== 'standby') {
            // booking found with status different than stand-by
            return (object) [
                'booking' => $booking,
                'type' => 'booking',
            ];
        }

        // normalize phone number (accept letters and dots to support WhatsApp BSUID as well)
        $senderPhone = preg_replace("/[^0-9A-Z.]+/", '', $from);

        if (!$senderPhone) {
            throw new UnexpectedValueException('Missing sender phone.', 400);
        }

        // check if we have an existing session for this user
        $session = (new VBOChatSessionModel)->getItem([
            'phone' => $senderPhone,
        ]);

        // 2. Prefer an already started session
        if ($session) {
            return (object) [
                'session' => $session,
                'type' => 'session',
            ];
        }

        // 3. Prefer a pending booking
        if ($booking->id ?? null) {
            return (object) [
                'booking' => $booking,
                'type' => 'booking',
            ];
        }

        // 4. Start a new session
        return (object) [
            'session' => null,
            'type' => 'session',
        ];
    }

    /**
     * Searches an eligible booking by phone number.
     * 
     * @param   string  $phone  The WhatsApp phone sender.
     * 
     * @return  object|null     The eligible booking, if any.
     */
    protected function searchBooking($phone)
    {
        $db = JFactory::getDbo();

        // Check if we received a BSUID instead of a phone number.
        // If this is the case, don't even attempt a search on bookings.
        if (preg_match("/[A-Z]{2,2}\.[A-Z0-9]{1,128}/", $phone)) {
            return null;
        }

        // phone number given, preserve only the digits
        $phone = preg_replace("/[^0-9]+/", '', $phone);

        $query = $db->getQuery(true)
            ->select($db->qn('id'))
            ->select($db->qn('status'))
            ->from($db->qn('#__vikbooking_orders'));

        // keep orders eligible for 7 extra days after the check-out
        $query->where($db->qn('checkout') . ' > ' . strtotime('-7 days'));

        // normalize phone search
        $query->where(sprintf(
            'REPLACE(%s, \' \', \'\') LIKE %s',
            $db->qn('phone'),
            $db->q('%' . $phone)
        ));

        // prioritize confirmed bookings
        $query->order(sprintf(
            'IF(%s = %s, 1, 0) DESC',
            $db->qn('status'),
            $db->q('confirmed')
        ));

        // prefer reservations with the further checkout
        $query->order($db->qn('checkout') . ' DESC');

        $db->setQuery($query, 0, 1);
        return $db->loadObject();
    }

    /**
     * Registers the provided message under the booking WhatsApp thread.
     * 
     * @param   int              $bookingId  The eligible booking ID.
     * @param   array            $waMessage  An associative array holding the WhatsApp message details.
     * @param   VCMLogInterface  $logger     The logger instance.
     * 
     * @return  mixed  The process result.
     */
    protected function saveThreadMessage(int $bookingId, array $waMessage, VCMLogInterface $logger)
    {
        // prepare message data
        $msg = new stdClass;
        $msg->id = $waMessage['id'];
        $msg->created_on = JFactory::getDate($waMessage['timestamp'])->format('Y-m-d\TH:i:s\Z');

        $msg->sender = new stdClass;
        $msg->sender->id = $waMessage['from'];
        $msg->sender->name = $waMessage['sender']['name'] ?? 'Guest';
        $msg->sender->type = 'guest';

        $msg->recipient = new stdClass;
        $msg->recipient->id = null;
        $msg->recipient->name = null;
        $msg->recipient->type = 'host';

        if (!empty($waMessage['text'])) {
            // message sent
            $msg->text = $waMessage['text']['body'];
        } else if (!empty($waMessage['reaction'])) {
            // posted reaction
            $msg->reaction = new stdClass;
            $msg->reaction->ota_message_id = $waMessage['reaction']['message_id'];
            $msg->reaction->emoji = $waMessage['reaction']['emoji'] ?? null;

            if (!$msg->reaction->emoji) {
                // manually abort
                return [
                    'status' => false,
                    'reason' => 'Reaction detach is not supported',
                ];
            }
        } else if (($waMessage['type'] ?? null) === 'location') {
            // build message with location details
            $msg->text = $this->buildLocationMessage($waMessage['location'] ?? []);
        } else {
            $mediaType = $waMessage['type'] ?? null;

            // make sure we have a valid attachment type
            if (!in_array($mediaType, ['image', 'video', 'audio', 'document'])) {
                throw new DomainException('Unsupported [' . $mediaType . '] media type for the provided attachment.', 415);
            }

            // use the URL provided by e4jConnect
            $msg->attachments = [$waMessage[$mediaType]['url']];

            // use provided caption as text, if any
            $msg->text = $waMessage[$mediaType]['caption'] ?? '';
        }

        $data = new stdClass;
        // prepare thread data
        $data->thread = new stdClass;
        // use the sender phone as OTA thread ID (keep only digits)
        $data->thread->id = preg_replace("/[^0-9]+/", '', $waMessage['from']);
        $data->thread->topic = 'WhatsApp';
        $data->thread->type = 'Contextual';

        $data->messages = [$msg];

        // prepare payload
        $payload = new stdClass;
        $payload->threadmess = new stdClass;
        $payload->threadmess->{$bookingId} = [$data];

        // log thread-message payload for VCM chat handler
        $logger->debug("Payload for messaging listener.\n\n```\n{json}\n```", [
            'json' => json_encode($payload, JSON_PRETTY_PRINT),
        ]);

        // statically prepare required channel data
        $channel = [
            'uniquekey' => VikChannelManagerConfig::WHATSAPP,
            'name' => 'whatsapp',
        ];

        $listener = new VCMMessagingHelperListener($channel);

        // pre-validate booking ID
        $listener->addBooking($bookingId);

        /**
         * Let the listener helper handle the message(s) collection process.
         * 
         * @since 1.9.19
         */
        $response = $listener->receive($payload);

        // check if we have imported at least a message and the message text is not empty
        if (!empty($msg->text) && !empty($response->newMessages)) {
            // prepare push notification details
            $pushNotification = [
                'type' => 'Chat',
                'id' => $bookingId,
                'from' => 'guest',
                'guestname' => $msg->sender->name,
                'preview' => $msg->text,
            ];

            // log push notification payload for PND end-point
            $logger->debug("Payload for push notification.\n\n```\n{json}\n```", [
                'json' => json_encode($pushNotification, JSON_PRETTY_PRINT),
            ]);

            try {
                // start transporter on PND end-point
                $transporter = new E4jConnectRequest('https://hotels.e4jconnect.com/channelmanager/v2/pnd', true);
                $transporter->setBearerAuth(VikChannelManager::getApiKey(true), 'application/json');
                $transporter->setPostFields([
                    'data' => [$pushNotification],
                ]);

                // make request to dispatch push notifications
                $transporter->fetch('POST', 'json');
            } catch (Exception $error) {
                // catch error silently and go ahead
                $logger->warning("Push notification failed.\n> {error}", [
                    'error' => $error->getMessage(),
                ]);
            }
        }

        return $response;
    }

    /**
     * Registers the provided message under the VBO chat session.
     * 
     * @param   array            $account    An associative array holding the WhatsApp account details.
     * @param   array            $waMessage  An associative array holding the WhatsApp message details.
     * @param   object|null      $session    The current chat session, if any.
     * @param   VCMLogInterface  $logger     The logger instance.
     * 
     * @return  mixed  The process result.
     */
    protected function saveChatSession(array $account, array $waMessage, ?object $session, VCMLogInterface $logger)
    {
        $sessionModel = new VBOChatSessionModel;

        // get sender phone number or BSUID
        $from = $waMessage['from'] ?? ($waMessage['from_user_id'] ?? null);

        // normalize phone number (accept letters and dots to support WhatsApp BSUID as well)
        $senderPhone = preg_replace("/[^0-9A-Z.]+/", '', $from);

        if ($session) {
            // a session for this phone number already exists
            $logger->info('Resumed session **#{session}** for **{phone}** phone number.', [
                'session' => $session->id,
                'phone' => $senderPhone,
            ]);
        } else {
            // start a new session right now
            $sessionId = $sessionModel->save([
                'name' => $waMessage['sender']['name'] ?? null,
                'phone' => $senderPhone,
                'metadata' => [
                    'waba_id' => $account['waba_id'],
                    'phone_id' => $account['phone_id'],
                ],
            ]);

            if (!$sessionId) {
                throw new RuntimeException('Unable to start a new chat session', 403);
            }

            $logger->info('New session started for **{phone}** phone number.', [
                'phone' => $senderPhone,
            ]);

            // re-load session details
            $session = $sessionModel->getItem($sessionId);
        }

        /** @var VBOChatMediator */
        $chat = clone VBOFactory::getChatMediator();

        // authenticate as guest user for the current session
        $chat->authenticate(new VBOChatUserGuest($session));

        /** @var VBOChatContext */
        $context = $chat->createContext('session', $session->id);

        // read all unread messages to get rid of ghost records, occurred in case the user that
        // received the message has the "read" notifications disabled 
        $chat->readMessages($context, $waMessage['timestamp'] ?? null);

        if (!empty($waMessage['id'])) {
            /** @var VBOChatMessage[] */
            $messages = $chat->getMessages(
                (new VBOChatSearch)->withContext($context)->refId($waMessage['id'])->limit(1)
            );

            if ($messages) {
                // skip notification, as the message has been already downloaded
                return [
                    'status' => true,
                    'reason' => 'Message already downloaded by the system.',
                ];
            }
        }

        if (!empty($waMessage['reaction'])) {
            // manually abort
            return [
                'status' => false,
                'reason' => 'Reactions are not supported for chat session',
            ];
        }

        if (!empty($waMessage['text'])) {
            // message sent
            $message = $waMessage['text']['body'];
        } else if (($waMessage['type'] ?? null) === 'location') {
            // build message with location details
            $message = $this->buildLocationMessage($waMessage['location'] ?? []);
        } else {
            $mediaType = $waMessage['type'] ?? null;

            // make sure we have a valid attachment type
            if (!in_array($mediaType, ['image', 'video', 'audio', 'document'])) {
                throw new DomainException('Unsupported [' . $mediaType . '] media type for the provided attachment.', 415);
            }

            $headers = [];

            if (preg_match("/e4jconnect\.com/", $waMessage[$mediaType]['url'])) {
                // set authentication header to connect to E4jConnect
                $headers['Authorization'] = 'Bearer ' . base64_encode(VikChannelManager::getApiKey(true));
            }

            // download remote attachment from the URL provided by e4jConnect
            $attachments = [
                new VBOChatAttachmentRemote(
                    $waMessage[$mediaType]['url'],
                    $chat->attachmentsPath,
                    $headers
                ),
            ];

            // use provided caption as text, if any
            $message = $waMessage[$mediaType]['caption'] ?? '';
        }

        if (!empty($message)) {
            // convert WhatsApp markup into standard HTML
            $message = VCMWhatsappTemplateRenderer::renderMarkup($message);
        }

        /** @var VBOChatMessage */
        $message = $chat->createMessage([
            'context' => $context->getAlias(),
            'id_context' => $context->getID(),
            'message' => $message ?? '',
            'attachments' => $attachments ?? [],
            'ref_id' => $waMessage['id'] ?? null,
            'createdon' => $waMessage['timestamp'] ?? null,
        ]);

        // log message payload for VBO chat mediator
        $logger->debug("Payload for chat mediator.\n\n```\n{json}\n```", [
            'json' => json_encode($message, JSON_PRETTY_PRINT),
        ]);

        // deliver the message
        $chat->send($message);

        return [
            'success' => true,
        ];
    }

    /**
     * Builds a message for the specified location media type.
     * 
     * @param   array   $location  An associative array with the location details.
     *                             Expected attributes: "address", "latitude", "longitude",
     *                             "name" and "url".
     * 
     * @return  string  A readable message.
     */
    protected function buildLocationMessage(array $location)
    {
        // fetch location components
        $components = [
            !empty($location['name']) ? "📍 *{$location['name']}*" : null,
            $location['address'] ?? null,
            $location['url'] ?? null,
            'https://www.google.com/maps?q=' . sprintf('%s,%s', $location['latitude'] ?? 0, $location['longitude'] ?? 0),
        ];

        // get rid of empty component
        $components = array_filter($components);

        // separate components with new lines
        return implode("\n", $components);
    }
}
