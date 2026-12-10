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
 * Messaging template decorator for chat session instances.
 * 
 * @since 1.9.19
 */
class VCMMessagingTemplateDecoratorChat implements VCMMessagingTemplateDecorator
{
    use VCMMessagingTemplateHelper;

    /** @var object */
    protected object $session;

    /**
     * Class constructor.
     * 
     * @param  object  $session  The chat session.
     */
    public function __construct(object $session)
    {
        $this->session = $session;
    }

    /**
     * @inheritDoc
     */
    public function getTags()
    {
        // generate default tags
        $params = $this->getDefaultBookingTags();

        // fetch guest name
        $nameChunks = explode(' ', $this->session->name);
        $firstName = array_shift($nameChunks);
        $lastName = implode(' ', $nameChunks);

        // guest parameters
        $params['guest_first_name'] = $firstName;
        $params['guest_last_name']  = $lastName;
        $params['guest_full_name']  = $this->session->name;

        // use preferred date format
        $dateFormat = VikChannelManager::getClearDateFormat(true);

        if (!empty($this->session->metadata['query']['checkin'])) {
            $checkinDate = JFactory::getDate($this->session->metadata['query']['checkin']);

            // check-in parameters
            $params['checkin_date']    = $checkinDate->format($dateFormat);
            $params['checkin_day']     = $checkinDate->format('d');
            $params['checkin_month']   = $checkinDate->format('M');
            $params['checkin_year']    = $checkinDate->format('Y');
            $params['checkin_weekday'] = $checkinDate->format('l');
        }

        if (!empty($this->session->metadata['query']['checkout'])) {
            $checkoutDate = JFactory::getDate($this->session->metadata['query']['checkout']);

            // check-out parameters
            $params['checkout_date']    = $checkoutDate->format($dateFormat);
            $params['checkout_day']     = $checkoutDate->format('d');
            $params['checkout_month']   = $checkoutDate->format('M');
            $params['checkout_year']    = $checkoutDate->format('Y');
            $params['checkout_weekday'] = $checkoutDate->format('l');
        }

        $totAdults = $totChildren = $totPets = 0;

        // iterate all registered parties
        foreach ($this->session->metadata['query']['parties'] ?? [] as $party) {
            $totAdults += $party['adults'] ?? 1;
            $totChildren += $party['children'] ?? 0;
            $totPets += $party['pets'] ?? 0;
        }

        // party parameters
        $params['party_tot_adults']   = $totAdults;
        $params['party_tot_children'] = $totChildren;
        $params['party_tot_guests']   = $totAdults + $totChildren;
        $params['party_tot_pets']     = $totPets;

        // listing parameters
        $params['listing_name'] = 'N/A';
        $params['listing_address'] = 'N/A';

        if (!empty($this->session->metadata['query']['rooms'])) {
            $params['listing_name'] = implode(', ', array_column($this->session->metadata['query']['rooms'], 'name'));
        }

        // calculate tot nights
        if (!empty($checkinDate) && !empty($checkoutDate)) {
            $checkinDate->modify('00:00:00');
            $checkoutDate->modify('00:00:00');
            $totNights = $checkoutDate->diff($checkinDate)->days;
        }

        // stand-alone parameters
        $params['tot_nights'] = $totNights ?? 1;
        $params['booking_link'] = $this->getURL('booking', $relative = false);

        // trigger event to allow third-party plugins to register custom template variables
        VCMFactory::getPlatform()->getDispatcher()->trigger('onBuildMessagingTemplateTagsChat', [&$params, $this->session]);

        return $params;
    }

    /**
     * @inheritDoc
     */
    public function getLocation()
    {
        if (empty($this->session->metadata['query']['rooms'])) {
            return null;
        }

        $listingId = $this->session->metadata['query']['rooms'][0]['id'];

        // fetch location details
        $location = VCMOtaListing::getInstance()->getLocation($listingId);

        return (object) [
            'name' => $location['name'] ?? null,
            'address' => $location['address'] ?? null,
            'latitude' => $location['latitude'] ?? null,
            'longitude' => $location['longitude'] ?? null,
        ];
    }

    /**
     * @inheritDoc
     */
    public function getURL(string $cta, bool $relative = false)
    {
        // URL not supported here
        return $relative ? '#' : JUri::root();
    }

    /**
     * @inheritDoc
     */
    public function getPreferredLanguage()
    {
        // language not supported here
        return null;
    }
}
