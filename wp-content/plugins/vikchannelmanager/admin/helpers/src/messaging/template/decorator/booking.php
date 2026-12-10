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
 * Messaging template decorator for booking instances.
 * 
 * @since 1.9.19
 */
class VCMMessagingTemplateDecoratorBooking implements VCMMessagingTemplateDecorator
{
    use VCMMessagingTemplateHelper;

    /** @var VBOBookingRegistry|null */
    protected ?VBOBookingRegistry $booking;

    /**
     * Class constructor.
     * 
     * @param  VBOBookingRegistry|null  $booking  Optional booking registry to parse.
     */
    public function __construct(?VBOBookingRegistry $booking = null)
    {
        $this->booking = $booking;
    }

    /**
     * @inheritDoc
     */
    public function getTags()
    {
        // generate default tags
        $params = $this->getDefaultBookingTags();

        // load DAC tags, if any
        $dacTags = VBOFactory::getDoorAccessControl()->getInstalledSpecialTags();
        if ($dacTags) {
            // add a single parameter to identify DAC booking tag to avoid template category rejections
            $params['door_access'] = '1234#';
            if ($this->booking) {
                try {
                    // obtain the passcode details for this booking
                    $passcodeDetails = VBOFactory::getDoorAccessControl()->getBookingDevicePasscodes($this->booking);

                    if (!$passcodeDetails) {
                        // abort
                        throw new Exception('No passcodes available.', 500);
                    }

                    if (count($passcodeDetails) === 1) {
                        // when we have a single passcode, include only the passcode value (ideal situation)
                        $params['door_access'] = $passcodeDetails[0]['passcode'];
                    } else {
                        // in case of multiple passcodes for multiple locks, build the relevant string
                        $params['door_access'] = implode(', ', array_column($passcodeDetails, 'passcode'));
                    }
                } catch (Exception $e) {
                    // use a default string for "not available"
                    $params['door_access'] = 'n/a';
                }
            }
        }

        // build parameters according to current booking information, if any
        if ($this->booking) {
            // guest name
            list($customer_nominative, $booking_avatar_src, $booking_avatar_alt) = $this->booking->getBookingCustomerData();
            $cnominative_parts = explode(' ', (string) $customer_nominative);
            $customer_first_name = $cnominative_parts[0];
            unset($cnominative_parts[0]);
            $customer_last_name = implode(' ', $cnominative_parts);

            // use preferred date format
            $dateFormat = VikChannelManager::getClearDateFormat(true);

            // check-in, check-out and nights of stay
            list($checkin_ts, $checkout_ts) = $this->booking->getStayTimestamps();
            $checkin_dt  = date($dateFormat, $checkin_ts);
            $checkout_dt = date($dateFormat, $checkout_ts);

            // overwrite default parameters
            $params = array_merge($params, [
                // guest parameters
                'guest_first_name' => $customer_first_name,
                'guest_last_name'  => $customer_last_name,
                'guest_full_name'  => $customer_nominative,
                // check-in parameters
                'checkin_date'    => $checkin_dt,
                'checkin_time'    => date('H:i', $checkin_ts),
                'checkin_day'     => date('d', $checkin_ts),
                'checkin_month'   => JHtml::_('date', $checkin_ts, 'M', date_default_timezone_get()),
                'checkin_year'    => date('Y', $checkin_ts),
                'checkin_weekday' => JHtml::_('date', $checkin_ts, 'l', date_default_timezone_get()),
                // check-out parameters
                'checkout_date'    => $checkout_dt,
                'checkout_time'    => date('H:i', $checkout_ts),
                'checkout_day'     => date('d', $checkout_ts),
                'checkout_month'   => JHtml::_('date', $checkout_ts, 'M', date_default_timezone_get()),
                'checkout_year'    => date('Y', $checkout_ts),
                'checkout_weekday' => JHtml::_('date', $checkout_ts, 'l', date_default_timezone_get()),
                // party parameters
                'party_tot_adults'   => $this->booking->countTotalAdults(),
                'party_tot_children' => $this->booking->countTotalChildren(),
                'party_tot_guests'   => $this->booking->countTotalGuests(),
                'party_tot_pets'     => $this->booking->countTotalPets(),
                // listing parameters
                'listing_name'    => implode(', ', $this->booking->getListingNames()),
                'listing_address' => implode(', ', $this->booking->getListingAddresses()),
                // stand-alone parameters
                'tot_nights'   => $this->booking->getTotalNights(),
                'booking_link' => $this->getURL('booking', $relative = false),
            ]);
        }

        // trigger event to allow third-party plugins to register custom template variables
        VCMFactory::getPlatform()->getDispatcher()->trigger('onBuildMessagingTemplateTagsBooking', [&$params, $this->booking]);

        return $params;
    }

    /**
     * @inheritDoc
     */
    public function getLocation()
    {
        if (!$this->booking) {
            return null;
        }

        $listingId = $this->booking->getBookedListingIds()[0];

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
        if (!$this->booking) {
            // prevent fatal errors in case of dummy booking
            return $relative ? '#' : JUri::root();
        }

        if ($cta === 'precheckin') {
            // route pre check-in URL
            $bookingUrl = VikBooking::externalroute(
                'index.php?option=com_vikbooking&view=precheckin&sid=' . ($this->booking->getProperty('sid') ?: $this->booking->getProperty('idorderota')) . '&ts=' . $this->booking->getProperty('ts'),
                false,
                (VBOPlatformDetection::isJoomla() ? VikBooking::findProperItemIdType(['precheckin']) : null)
            );
        } else {
            // route booking URL
            $bookingUrl = VikBooking::externalroute(
                'index.php?option=com_vikbooking&view=booking&sid=' . ($this->booking->getProperty('sid') ?: $this->booking->getProperty('idorderota')) . '&ts=' . $this->booking->getProperty('ts'),
                false,
                (VBOPlatformDetection::isJoomla() ? VikBooking::findProperItemIdType(['booking']) : null)
            );
        }

        // access the model for shortening URLs
        $shortenUrlModel = VBOModelShortenurl::getInstance($onlyRouted = true)->setBooking($this->booking->getData());

        // make the URL tiny (short)
        $bookingUrl = $shortenUrlModel->getShortUrl($bookingUrl);

        if ($relative) {
            // make the URL relative by cutting the leading home page URI value
            $bookingUrl = str_replace(JUri::root(), '', $bookingUrl);
        }

        return $bookingUrl;
    }

    /**
     * @inheritDoc
     */
    public function getPreferredLanguage()
    {
        return $this->booking ? $this->booking->getProperty('lang') : null;
    }
}
