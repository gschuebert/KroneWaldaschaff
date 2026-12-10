<?php
/** 
 * @package     E4jConnect Trial - Libraries
 * @subpackage  wordpress
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2023 E4J s.r.l. All Rights Reserved.
 * @license     http://www.gnu.org/licenses/gpl-2.0.html GNU/GPL
 * @link        https://vikwp.com
 */

namespace E4JConnect\Trial\WordPress\Language;

// No direct access
defined('ABSPATH') or die('No script kiddies please!');

\JLoader::import('adapter.language.handler');

/**
 * Switcher class to translate all the known summaries fetched by the backup status.
 *
 * @since 1.0
 */
class BackupStatusHandler implements \JLanguageHandler
{
    /**
     * @inheritDoc
     */
    public function translate($string)
    {   
        $result = null;

        /**
         * Translations go here.
         * @tip Use 'TRANSLATORS:' comment to attach a description of the language.
         */

        switch ($string)
        {
            case 'availability.rates.download':
                $result = __('Configuring your pricing calendars...', 'e4jconnecttrial');
                break;

            case 'availability.restrictions.download':
                $result = __('Configuring your booking restrictions...', 'e4jconnecttrial');
                break;

            case 'backup.compressing':
                $result = __('Compressing your package...', 'e4jconnecttrial');
                break;

            case 'bookingcom.connection.pending':
                $result = __('Your data has been collected successfully. Please wait for a manual approval of the connection. This procedure may take a while to complete (%s approximatively).', 'e4jconnecttrial');

                /**
                 * Estimate the time that our company might take in order to accept the connection request.
                 * 
                 * @since 1.1
                 * @since 1.2  With the release of the connection API, all the pending requests are automatically
                 *             approved at the end of the backup generation. In case the backup failed the activation,
                 *             the connection will be automatically approved during the next cron ping.
                 */
                $estimator = new \E4JConnect\Trial\Helpers\BookingcomManualActivation;
                // $result = sprintf($result, $estimator->toHuman($estimator->estimateTime()));
                $result = sprintf($result, $estimator->toHuman(30));

                break;

            case 'configuration.vikbooking.setup':
                $result = __('Configuring your general settings...', 'e4jconnecttrial');
                break;

            case 'configuration.vikchannelmanager.setup':
                $result = __('Configuring your channel settings...', 'e4jconnecttrial');
                break;

            case 'listings.download':
                $result = __('Downloading your listings...', 'e4jconnecttrial');
                break;

            case 'listings.photos.download':
                $result = __('Downloading the photos of your listings...', 'e4jconnecttrial');
                break;

            case 'orders.conversations.download':
                $result = __('Downloading your guest messages...', 'e4jconnecttrial');
                break;

            case 'orders.reservations.download':
                $result = __('Downloading your reservations and customers...', 'e4jconnecttrial');
                break;

            case 'orders.reviews.download':
                $result = __('Downloading the reviews written by your guests...', 'e4jconnecttrial');
                break;

            case 'prices.ariobp.download':
                $result = __('Downloading your occupancy pricing settings...', 'e4jconnecttrial');
                break;

            case 'prices.fees.download':
                $result = __('Downloading your fee settings...', 'e4jconnecttrial');
                break;

            case 'prices.rates.download':
                $result = __('Downloading your rate plans...', 'e4jconnecttrial');
                break;

            case 'prices.seasons.download':
                $result = __('Downloading your seasonal rate rules...', 'e4jconnecttrial');
                break;

            case 'prices.taxes.download':
                $result = __('Looking for tax information...', 'e4jconnecttrial');
                break;
        }

        return $result;
    }
}
