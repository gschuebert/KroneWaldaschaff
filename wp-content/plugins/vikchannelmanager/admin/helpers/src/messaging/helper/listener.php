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
 * Messaging listener helper.
 * 
 * Expected payload:
 * 
 * ```
 * "threadmess": {
 *     "OTA_RES_ID": [
 *         {
 *             "thread": {
 *                 "id": "OTA_THREAD_ID",
 *                 "topic": "Reservation - accepted",
 *                 "type": "Contextual"
 *             },
 *             "messages": [
 *                 {
 *                     "id": "OTA_MESSAGE_ID",
 *                     "created_on": "YYYY-mm-ddTHH:ii:ssZ",
 *                     "text": "string",
 *                     "attachments": [...uri],
 *                     "reaction": {
 *                        "ota_message_id": "OTA_MESSAGE_ID",
 *                        "emoji": "..."
 *                     },
 *                     "sender": {
 *                         "id": "OTA_SENDER_ID",
 *                         "name": "John",
 *                         "type": "guest"
 *                     },
 *                     "recipient": {
 *                         "id": OTA_RECEIVER_ID,
 *                         "name": "Host",
 *                         "type": "host"
 *                     },
 *                     "payload": {...}
 *                 }
 *             ]
 *         }
 *     ]
 * }
 * ```
 * 
 * @since 1.9.19  Refactoring from mr_l task.
 */
final class VCMMessagingHelperListener
{
    /**
     * An associative array holding the channel details.
     * Only the name is required.
     * 
     * @var  array
     */
    protected array $channel;

    /**
     * A list of pre-validated bookings.
     * Each value should contain only the booking ID.
     * 
     * @var int[]
     */
    protected array $bookings = [];

    /**
     * Class constructor.
     * 
     * @param  array  $channel  The channel details.
     */
    public function __construct(array $channel)
    {
        $this->channel = $channel;
    }

    /**
     * Marks the specified booking ID as pre-validated.
     * 
     * @param   int   $bookingId
     * 
     * @return  self
     */
    public function addBooking(int $bookingId)
    {
        $this->bookings[] = $bookingId;

        return $this;
    }

    /**
     * Internally collect thread message(s) according to the specified payload.
     * 
     * @param   object  $req  The payload.
     * 
     * @return  object  The collection result (number of new threads and messages).
     * 
     * @throws  Exception
     */
    public function receive(object $req)
    {
        if (!isset($req->threadmess)) {
            throw new UnexpectedValueException('e4j.error.InvalidRequest', 400);
        }

        $db = JFactory::getDbo();

        // require VCMChatHandler class file
        require_once VCM_SITE_PATH . DIRECTORY_SEPARATOR . 'helpers' . DIRECTORY_SEPARATOR . 'chat' . DIRECTORY_SEPARATOR . 'handler.php';

        $response = new stdClass;
        $response->newThreads  = 0;
        $response->newMessages = 0;

        /**
         * In order to comply with some OTAs that support Messaging APIs,
         * we need to return the list of reservation IDs involved in VBO.
         * This is because the PND needs the reservation ID of VBO, and
         * with some channels, this endpoint is called for storing messages
         * of just one thread and reservation ID.
         */
        $response->vbo_res_ids = [];

        // loop through reservations threads messages pool
        foreach ($req->threadmess as $otaresid => $threadsmessages) {
            if (in_array($otaresid, $this->bookings)) {
                // use cached value
                $orderId = $otaresid;
                $idOrderOTA = null;
            } else {
                /**
                 * Find the PMS reservation ID from the given OTA (or PMS) reservation ID.
                 * Certain channels may not support external IDs and may return the PMS ID.
                 * 
                 * @since 1.9.35 added support for PMS reservation ID.
                 */
                $query = $db->getQuery(true)
                    ->select([
                        $db->qn('id'),
                        $db->qn('idorderota')
                    ])
                    ->from($db->qn('#__vikbooking_orders'))
                    ->where($db->qn('channel') . ' LIKE ' . $db->q("%{$this->channel['name']}%"));
                if (is_numeric($otaresid)) {
                    // match both OTA and PMS reservation IDs
                    $query->andWhere([
                        $db->qn('idorderota') . ' = ' . $db->q($otaresid),
                        '(' . $db->qn('id') . ' = ' . intval($otaresid) . ' AND ' . $db->qn('idorderota') . ' IS NOT NULL)',
                    ], 'OR');
                } else {
                    // match only OTA reservation ID
                    $query->where($db->qn('idorderota') . ' = ' . $db->q($otaresid));
                }

                $db->setQuery($query, 0, 1);
                $reservationRecord = $db->loadObject();

                $orderId = (int) ($reservationRecord->id ?? 0);
                $idOrderOTA = ($reservationRecord->idorderota ?? '') ?: $otaresid;
            }

            if (!$orderId) {
                // order not found, move on
                continue;
            }

            // initialize chat handler for this reservation ID
            $chat = VCMChatHandler::getInstance($orderId, $this->channel['name']);
            
            if (!$chat) {
                throw new DomainException('e4j.error.InvalidChatHandler: ' . $orderId . ' - ' . $this->channel['name'], 404);
            }

            // push VBO reservation ID
            if (!in_array($orderId, $response->vbo_res_ids)) {
                $response->vbo_res_ids[] = $orderId;
            }

            foreach ($threadsmessages as $threadmess) {
                // compose thread object with the information to find it
                $check_thread = new stdClass;
                $check_thread->idorder = $orderId;
                $check_thread->idorderota = $idOrderOTA;
                $check_thread->channel = $this->channel['name'];
                $check_thread->ota_thread_id = $threadmess->thread->id;
                
                // find thread last_updated date from messages
                $most_recent_ts = 0;
                $most_recent_dt = '';
                foreach ($threadmess->messages as $message) {
                    // update most recent date for the thread `last_updated`
                    $mess_ts = strtotime($message->created_on);
                    if ($most_recent_ts < $mess_ts) {
                        $most_recent_ts = $mess_ts;
                        $most_recent_dt = $message->created_on;
                    }
                }
                
                // check whether this thread exists
                $cur_thread_id = $chat->threadExists($check_thread);
                if ($cur_thread_id !== false) {
                    // set the ID property to later update the thread found
                    $check_thread->id = $cur_thread_id;
                }

                // set last_updated value for thread and other properties returned
                $check_thread->subject = ucwords($threadmess->thread->topic);
                $check_thread->type = $threadmess->thread->type;
                $check_thread->last_updated = $most_recent_dt;

                // always attempt to create/update thread
                $vcm_thread_id = $chat->saveThread($check_thread);
                
                if ($vcm_thread_id === false) {
                    // go to next thread
                    $chat->setError('Could not store thread.');
                    continue;
                }

                if ($cur_thread_id === false) {
                    // a new thread was stored, increase counter
                    $response->newThreads++;

                    /**
                     * Whenever a new thread is created, in order to later reduce the timing to download the new
                     * messages from a thread, we ensure the reservation record contains the OTA thread ID.
                     * 
                     * @since 1.8.27
                     */
                    VCMChatMessaging::getInstance($check_thread)->storeBookingThread();
                }

                // parse all new messages from this thread
                foreach ($threadmess->messages as $message) {
                    // compose message object to find it or save it
                    $check_message = new stdClass;
                    $check_message->idthread = $vcm_thread_id;
                    $check_message->ota_message_id = $message->id;

                    /**
                     * always save or update the message because when sending
                     * a new message or a reply to the guest, we may be missing
                     * information about the sender/recipient ID/type/name or payload.
                     */
                    $cur_mess_id = $chat->messageExists($check_message);
                    if ($cur_mess_id !== false) {
                        // set the ID property for later updating the message
                        $check_message->id = $cur_mess_id;
                    }

                    /**
                     * When it's a new message, make sure the sender details are set.
                     * 
                     * @since 1.9.18
                     */
                    if (!$cur_mess_id && empty($message->sender->type)) {
                        // do not proceed or the message will be saved without a sender
                        continue;
                    }

                    /**
                     * Strip HTML tags from messages to prevent XSS attacks.
                     * 
                     * @since 1.9.19
                     */
                    if (!empty($message->text)) {
                        $message->text = strip_tags($message->text);
                    }

                    // set the rest of the properties to this message
                    $check_message->in_reply_to = !empty($message->payload->in_reply_to) ? $message->payload->in_reply_to : null;
                    $check_message->sender_id   = !empty($message->sender->id) ? $message->sender->id : null;
                    $check_message->sender_name = !empty($message->sender->name) ? $message->sender->name : null;
                    $check_message->sender_type = !empty($message->sender->type) ? $message->sender->type : null;
                    $check_message->recip_id    = !empty($message->recipient->id) ? $message->recipient->id : null;
                    $check_message->recip_name  = !empty($message->recipient->name) ? $message->recipient->name : null;
                    $check_message->recip_type  = !empty($message->recipient->type) ? $message->recipient->type : null;
                    $check_message->dt          = JFactory::getDate($message->created_on)->toSql();
                    $check_message->content     = $message->text ?? null;
                    if (!$cur_mess_id || !empty($message->attachments)) {
                        // set attachments only in case of a new message, or if not empty
                        $check_message->attachments = json_encode($message->attachments ?? []);
                    }
                    $check_message->payload = isset($message->payload) ? json_encode($message->payload) : null;

                    /**
                     * Check if the OTA included the translated content for the message.
                     * 
                     * @since 1.9.18
                     */
                    if (!empty($message->translation)) {
                        $check_message->translation = $message->translation;
                    }

                    /**
                     * In case the message comes from a co-host, we ensure to store the
                     * co-host details and to get the ID to be assigned to the message.
                     * We do the same if the message comes from another chat user, like
                     * from a co-traveler or if it's an OTA system message.
                     * 
                     * @since 1.8.22 added co-host support.
                     * @since 1.9.18 added "other chat user" support and message avatar.
                     */
                    $message_avatar = null;
                    if (!empty($message->cohost)) {
                        // store the co-host details (if new) and get the ID
                        $cohost_id = $chat->parseCohostDetails($message->cohost);
                        if ($cohost_id) {
                            // assign the message to a co-host ID only if available, to prevent possible SQL errors
                            $check_message->cohost_id = $cohost_id;
                        }
                    } elseif (!empty($message->other_chat_user)) {
                        // store the chat user details (if new) and get the ID
                        $chat_user_id = $chat->parseOtherChatUserDetails((object) $message->other_chat_user, (string) $threadmess->thread->id);
                        if ($chat_user_id) {
                            // assign the message to a chat-user ID only if available
                            $check_message->user_id = $chat_user_id;
                            if (!empty($message->other_chat_user->pic)) {
                                // set the message "avatar" value for the notifications center
                                $message_avatar = (string) $message->other_chat_user->pic;
                            }
                        }
                    }

                    /**
                     * Added support for message language (2-char lang code).
                     * 
                     * @since   1.8.27
                     */
                    if (!empty($message->lang)) {
                        $check_message->lang = substr((string) $message->lang, 0, 2);
                    }

                    /**
                     * Detect if the guest message is actually a reaction.
                     * 
                     * @since   1.9.0
                     * @since   1.9.10 added support to new reaction structure.
                     */
                    $is_reaction = null;
                    if (($message->reaction ?? null)) {
                        // find the quoted message with the reaction
                        $seek_quoted = [
                            'idthread' => $check_message->idthread,
                        ];
                        if ($message->reaction->ota_message_id ?? null) {
                            // we've got the quoted ota message ID
                            $seek_quoted['ota_message_id'] = (string) $message->reaction->ota_message_id;
                        } else {
                            // fallback onto the quoted message content
                            $seek_quoted['content'] = (string) $message->reaction->quoted;
                        }
                        $quoted_message = $chat->messageExists($seek_quoted);

                        if ($quoted_message) {
                            // this will be saved as a message reaction rather than as a guest message
                            $is_reaction = $chat->saveReaction([
                                'idthread'       => $check_message->idthread,
                                'idmessage'      => $quoted_message,
                                'ota_message_id' => $check_message->ota_message_id,
                                'emoji'          => $message->reaction->emoji,
                                'user'           => $check_message->sender_name,
                                'iduser'         => $check_message->sender_id,
                                'dt'             => $check_message->dt,
                            ]);
                        }
                    }

                    if ($is_reaction) {
                        // do not proceed with saving the guest message record when we got a reaction
                        $response->newMessages++;

                        /**
                         * Let VikBooking add an entry to the notifications center, if supported,
                         * and if the new message received was sent by the guest to the host/hotel.
                         */
                        if (empty($check_message->cohost_id) && !strcasecmp($check_message->sender_type, 'guest') && method_exists('VBOFactory', 'getNotificationCenter')) {
                            try {
                                // clone message object
                                $guest_message = clone $check_message;
                                if ($message_avatar) {
                                    // set avatar property to message
                                    $guest_message->avatar = $message_avatar;
                                }

                                // parse the new guest message received
                                VBOFactory::getNotificationCenter()
                                        ->parseNewGuestMessage($check_thread, $guest_message);
                            } catch (Throwable $e) {
                                // silently catch the error and do nothing
                            }
                        }

                        // do NOT proceed
                        continue;
                    }

                    // store or update the message
                    if ($chat->saveMessage($check_message) && $cur_mess_id === false) {
                        // increase new messages counter
                        $response->newMessages++;

                        /**
                         * Schedule an auto-response in case of a new guest message in a conversation.
                         * There's no need to check whether the thread existed because the cron will
                         * ensure the thread has got no replies from the host.
                         * 
                         * @since   1.8.21
                         */
                        VCMChatAutoresponder::getInstance()->scheduleResponse($check_message->idthread, $message->created_on);

                        /**
                         * Let VikBooking add an entry to the notifications center, if supported,
                         * and if the new message received was sent by the guest to the host/hotel.
                         * 
                         * @since   1.8.24
                         */
                        if (empty($check_message->cohost_id) && !strcasecmp($check_message->sender_type, 'guest') && method_exists('VBOFactory', 'getNotificationCenter')) {
                            try {
                                // clone message object
                                $guest_message = clone $check_message;
                                if ($message_avatar) {
                                    // set avatar property to message
                                    $guest_message->avatar = $message_avatar;
                                }

                                // parse the new guest message received
                                VBOFactory::getNotificationCenter()
                                        ->parseNewGuestMessage($check_thread, $guest_message);
                            } catch (Throwable $e) {
                                // silently catch the error and do nothing
                            }
                        }
                    }
                }
            }
        }

        return $response;
    }
}
