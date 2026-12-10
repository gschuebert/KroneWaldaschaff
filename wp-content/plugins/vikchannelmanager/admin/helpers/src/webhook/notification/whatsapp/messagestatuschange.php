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
 * Webhook notification for messages status change.
 * 
 * @since 1.9.19
 */
class VCMWebhookNotificationWhatsappMessagestatuschange extends VCMWebhookNotificationaware
{
    /**
     * @inheritDoc
     */
    public function process(VCMLogInterface $logger)
    {
        // convert payload data into an array for a better ease of use
        $data = (new JRegistry($this->payload->get('data', [])))->toArray();

        $statuses = $data['statuses'] ?? [];

        if (!$statuses) {
            // abort as we have no statuses to process
            $logger->warning('No statuses to process...');
            return;
        }

        // auto-load chat handler
        require_once VCM_SITE_PATH . DIRECTORY_SEPARATOR . 'helpers' . DIRECTORY_SEPARATOR . 'chat' . DIRECTORY_SEPARATOR . 'handler.php';

        /** @var VBOChatMediator */
        $chat = clone VBOFactory::getChatMediator();

        // authenticate as guest user for an empty session
        $chat->authenticate(new VBOChatUserGuest);

        foreach ($statuses as $status) {
            // obtain message ID
            $waID = $status['id'] ?? null;

            if (!$waID) {
                throw new VCMWebhookExceptionPreventRetry('Missing message ID.', 400);
            }

            /** @var object|null search on VCM chat if a message with OTA message ID equal to WAID exists */
            $message = VCMChatHandler::searchMessage([
                'ota_message_id' => $waID,
            ]);

            if (!$message) {
                /** @var VBOChatMessage[] search on VBO Chat as well */
                $messages = $chat->getMessages(
                    (new VBOChatSearch)->refId($waID)->limit(1)
                );

                // take the first message only, if any
                $message = array_shift($messages);
            }

            if (!$message) {
                // the message does not exist on chat sessions
                $logger->info("Message `{waid}` does not exist.", [
                    'waid' => $waID,
                ]);

                // move to the next notification
                continue;
            }

            if ($status['status'] === 'read') {
                if ($message instanceof VBOChatMessage) {
                    // read the message
                    $chat->readMessage($message);

                    // log the process result
                    $logger->notice("Message **#{id}** (`{waid}`) read successfully on chat sessions.", [
                        'id' => $message->getID(),
                        'waid' => $waID,
                    ]);
                } else {
                    /** @var object|null recover details of the thread this message belongs to */
                    $thread = VCMChatHandler::searchThread($message->idthread);

                    // read the received message
                    VCMChatHandler::getInstance($thread->idorder ?? null, 'whatsapp')
                        ->readMessage($message->id, $status['timestamp'] ?? 'now');

                    // log the process result
                    $logger->notice("Message **#{id}** (`{waid}`) read successfully on chat bookings.", [
                        'id' => $message->id,
                        'waid' => $waID,
                    ]);
                }
            } else if ($status['status'] === 'failed') {
                $cta = [];

                if ($message instanceof VBOChatMessage) {
                    // extract message content
                    $msgStr = $message->getMessage();

                    // remove the failed message
                    $chat->deleteMessage($message);

                    // open inquiries chat on CTA
                    $cta = [
                        'widget' => 'inquiries_chat',
                        'widget_options' => [
                            'context_alias' => $message->getContext()->getAlias(),
                            'context_id' => $message->getContext()->getID(),
                        ],
                    ];
                } else {
                    /** @var object|null recover details of the thread this message belongs to */
                    $thread = VCMChatHandler::searchThread($message->idthread);

                    // remove the failed message
                    VCMChatHandler::getInstance($thread->idorder ?? null, 'whatsapp')
                        ->removeMessage($message->id);

                    // extract message content
                    $msgStr = $message->content;

                    // open guest messages on CTA
                    $cta = [
                        'widget' => 'guest_messages',
                        'widget_options' => [
                            'bid' => $thread->idorder,
                            'thread' => $thread->id ?? null,
                        ],
                    ];
                }

                // extract error details from payload
                $errorStr = rtrim($status['errors'][0]['error_data']['details'] ?? 'Message could not be sent', '.');

                // store notification
                VBOFactory::getNotificationCenter()
                    ->store([
                        array_merge([
                            'sender'  => 'webhook',
                            'type'    => 'whatsapp.msg.delivery.error',
                            'title'   => 'WhatsApp Message Delivery Failure',
                            'summary' => "{$errorStr}.\n\"{$msgStr}\"",
                            'channel' => 'whatsapp',
                        ], $cta),
                    ]);
            }
        }
    }
}
