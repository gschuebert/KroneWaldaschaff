<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2025 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

// No direct access
defined('ABSPATH') or die('No script kiddies please!');

/**
 * Processes the messages in search of phone numbers that should be automatically
 * assigned to the involved booking. Useful in case the OTAs provide us with alias
 * phone numbers and the administrator asks the customers to provide the real one.
 * 
 * @since 1.9.30
 */
final class VCMChatAsyncProcessorPhonedetection implements VCMChatAsyncProcessor, VCMLogAwareInterface
{
    use VCMLogAwareTrait;

    /**
     * @inheritDoc
     */
    public function process(VCMChatHandler $chat, VCMChatAsyncJob $job)
    {
        // make sure the AI channel is supported
        if (!VikChannelManager::getChannel(VikChannelManagerConfig::AI)) {
            // prevent a useless call to e4jconnect
            $this->logger->warning('AI channel not supported... Skipping the phone detection job.');
            return;
        }

        /** @var array (associative) */
        $booking = $chat->getBooking();

        // make sure the booking doesn't own yet a phone number
        if (!empty($booking['phone'])) {
            // immediately abort as we already have a phone number for this booking
            $this->logger->info('The booking already owns a valid phone number.');
            return;
        }

        // provide service only for OTA bookings
        if (empty($booking['idorderota'])) {
            // ignore direct reservations (probably created via back-end)
            $this->logger->info('Skipping booking because it was not transmitted by an OTA.');
            return;
        }

        /** @var object[] */
        $messages = $this->getThreadMessages($chat, $job);

        if (!$messages) {
            // nothing to process here...
            $this->logger->info('No eligible messages under the specified thread.');
            return;
        }

        // extract phone numbers from the messages
        $phoneNumber = (new VCMAiModelService)->extractPhoneNumber($messages);

        if (!$phoneNumber) {
            // no phone number detected
            $this->logger->info('There are no phone numbers in the conversation.');
            return;
        }

        // prepend the country dial code if missing
        $phoneNumber = $this->normalizePhone($phoneNumber, (string) $booking['country']);

        // make sure the detected phone number is different than the current phone alias
        if ($this->arePhonesEqual($phoneNumber, (string) $booking['phone_alias'])) {
            // the phone number provided by the guest has been probably redacted by the OTA and
            // reverted to the original temporary phone number
            $this->logger->warning('The extracted phone number has been probably redacted by the OTA and matches the current alias.');
            return;
        }

        // prepare reservation model
        $resModel = VBOModelReservation::getInstance([], true)->setBooking($booking);

        // make sure we are running a compatible VBO version
        if (!method_exists($resModel, 'updatePhoneNumber')) {
            // outdated VBO version installed
            $this->logger->warning('An outdated version of VikBooking is installed. Missing `VBOModelReservation::updatePhoneNumber()` method.');
            return;
        }

        // save phone number through the model
        $saved = $resModel->updatePhoneNumber($phoneNumber);

        if ($saved) {
            $this->logger->debug("Phone number **{phone}** assigned successfully to booking **#{booking}**.", [
                'phone' => $phoneNumber,
                'booking' => $booking['id'],
            ]);

            // register phone number update in booking history
            VikBooking::getBookingHistoryInstance($booking['id'])
                ->setBookingData($booking)
                ->setExtraData([
                    'type'  => 'phonedetection',
                    'phone' => $phoneNumber,
                ])
                ->store('AI');
        } else {
            $this->logger->error("Failed to assign **{phone}** phone number to booking **#{booking}**.", [
                'phone' => $phoneNumber,
                'booking' => $booking['id'],
            ]);
        }
    }

    /**
     * Returns the messages eligible for the job requirements.
     * 
     * NOTE: Since the AI needs to understand the context of the messages, we should feed
     * it with the whole conversation to avoid erroneously interpretating contiguous digits
     * as phone numbers.
     * 
     * @param   VCMChatHandler   $chat
     * @param   VCMChatAsyncJob  $job
     * 
     * @return  string[]  The messages list.
     */
    protected function getThreadMessages(VCMChatHandler $chat, VCMChatAsyncJob $job)
    {
        // prepare finder conditions
        $finder = (new VCMChatFinder($chat))
            ->forThread($job->getThreadID())
            ->withContent();

        // make sure we have at least a question from the guest, in order to avoid
        // analyzing host messages sent by cron jobs
        $hasGuestMessages = (clone $finder)->fromGuest()->some();

        if (!$hasGuestMessages) {
            // no guest messages, ignore the answers provided by the host
            return [];
        }

        // slice thread list to preserve only the latest 10 messages
        $messages = array_slice($finder->list(), 0, 10);

        // reverse the messages to display the oldest one first
        $messages = array_reverse($messages);

        // map the messages into a form readable by the AI
        return array_map(fn($msg) => [
            'role' => strcasecmp($msg->sender_type, 'guest') ? 'assistant' : 'user',
            'content' => $msg->content,
        ], $messages);
    }

    /**
     * Normalize the phone number by prepending the correct dial code, if missing.
     * 
     * @param   string  $phone    The phone number to normalize.
     * @param   string  $country  The country of the phone number.
     * 
     * @return  string  The normalized phone number.
     */
    protected function normalizePhone(string $phone, string $country)
    {
        // make sure the phone number starts with a dial code (+ or 00)
        if ($country && !preg_match("/^(\+|00)[1-9]/", $phone)) {
            $db = JFactory::getDbo();

            $db->setQuery(
                $db->getQuery(true)
                    ->select($db->qn('phone_prefix'))
                    ->from($db->qn('#__vikbooking_countries'))
                    ->where($db->qn('country_3_code') . ' = ' . $db->q($country))
            );

            if ($dialCode = $db->loadResult()) {
                $phone = $dialCode . $phone;
            }
        }

        // make sure the phone number contains only numbers and the plus sign
        return preg_replace("/[^0-9\+]+/", '', (string) $phone);
    }

    /**
     * Checks whether the provided phone numbers result to be the same.
     * 
     * @param   string  $phone  The detected phone number.
     * @param   string  $alias  The current temporary phone.
     * 
     * @return  bool    True if equal, false otherwise.
     */
    protected function arePhonesEqual(string $phone, string $alias)
    {
        // normalize phone numbers by preserving only the digits
        $phone = preg_replace("/[^0-9]+/", '', $phone);
        $alias = preg_replace("/[^0-9]+/", '', $alias);

        return $phone == $alias;
    }
}
