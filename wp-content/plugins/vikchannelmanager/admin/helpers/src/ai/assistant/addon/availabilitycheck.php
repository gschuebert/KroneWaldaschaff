<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2024 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

// Restricted access
defined('ABSPATH') or die('No script kiddies please!');

/**
 * AI assistant message check availability add-on.
 * 
 * @since 1.9.19
 */
class VCMAiAssistantAddonAvailabilitycheck implements VCMAiAssistantAddon
{
    /** @var string */
    protected $sessionId;

    /** @var string */
    protected $checkin;

    /** @var string */
    protected $checkout;

    /** @var object[] */
    protected $parties;

    /** @var object[] */
    protected $rooms;

    /**
     * Class constructor.
     * 
     * @param  string    $sessionId  The chat session ID.
     * @param  string    $checkin    The check-in date (Y-m-d).
     * @param  string    $checkout   The check-out date (Y-m-d).
     * @param  object[]  $parties    The guests parties (adults, children and pets).
     * @param  array     $rooms      The preferred room records.
     */
    public function __construct(string $sessionId, string $checkin, string $checkout, array $parties, array $rooms = [])
    {
        $this->sessionId = $sessionId;
        $this->checkin = $checkin;
        $this->checkout = $checkout;
        $this->parties = $parties;
        $this->rooms = array_values(array_map(function($roomData) {
            $roomData = (array) $roomData;
            return (object) [
                'id'   => $roomData['id'],
                'name' => $roomData['name'],
            ];
        }, $rooms));
    }

    /**
     * @inheritDoc
     */
    public function render(VCMAiAssistantRenderer $renderer)
    {
        $sessionModel = new VBOChatSessionModel;

        // recover chat session details
        $session = $sessionModel->getItem([
            'token' => $this->sessionId,
        ]);

        if (!$session) {
            return;
        }

        // inject query details into session metadata
        $session->metadata['query'] = [
            'checkin' => $this->checkin,
            'checkout' => $this->checkout,
            'parties' => $this->parties,
            'rooms' => $this->rooms,
        ];

        // commit changes
        $sessionModel->save([
            'id' => $session->id,
            'metadata' => $session->metadata,
        ]);
    }
}
