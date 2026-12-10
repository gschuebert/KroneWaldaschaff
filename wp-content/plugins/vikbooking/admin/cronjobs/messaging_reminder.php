<?php
/**
 * @package     VikBooking
 * @subpackage  com_vikbooking
 * @author      Alessio Gaggii - E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE
 * @link        https://e4jconnect.com | https://vikwp.com
 */

defined('ABSPATH') or die('No script kiddies please!');

/**
 * Messaging Reminder cron-job implementation.
 * 
 * @since   1.18.8 (J) - 1.8.8 (WP)
 */
class VikBookingCronJobMessagingReminder extends VBOCronJob
{
    // Track the processed elements within an array.
    // Alias the "isTracked" method to allow the reusability of the latter
    // inside the method overloaded by this class.
    use VBOCronTrackerArray { isTracked as traitIsTracked; }
    use VBOCronFixerReminder;

    /**
     * This method should return all the form fields required to collect the information
     * needed for the execution of the cron job.
     * 
     * @return  array  An associative array of form fields.
     */
    public function getForm()
    {
        // load brand icons
        VikBookingIcons::loadRemoteAssets();

        $checktype = [
            'checkin'      => JText::_('VBOCRONSMSREMPARAMCTYPEA'),
            'bookts'       => JText::_('VBPCHOOSEBUSYORDATE'),
            'precheckedin' => JText::_('VBO_PRECHECKIN_COMPLETED'),
            'checkout'     => JText::_('VBOCRONSMSREMPARAMCTYPEC'),
        ];

        /**
         * Load list of configured messaging accounts.
         * 
         * @requires    VCM >= 1.9.19
         * @requires    Active E4jConnect messaging accounts (e.g. "WhatsApp").
         */
        $maTemplates = [];
        $maConfigurations = [];
        if (class_exists('VCMMessagingAccountsModel')) {
            $maConfigurations = VCMMessagingAccountsModel::getInstance()->getConfigurationsData();
        }

        foreach ($maConfigurations as $maConfig) {
            // build messaging account template configuration
            if (!empty($maConfig['channel_logo'])) {
                $messTplName = sprintf('%s (%s)', $maConfig['name'], $maConfig['lang']);
            } else {
                $messTplName = sprintf('%s - %s (%s)', $maConfig['channel_name'], $maConfig['name'], $maConfig['lang']);
            }
            // push messaging account template configuration element
            $maTemplates[] = array_filter([
                'id'      => $maConfig['identifier'],
                'name'    => $messTplName,
                'img_uri' => ($maConfig['channel_logo'] ?? '') ?: null,
            ]);
        }

        // build messaging account configuration param
        $maConfigData = array_filter([
            'type'  => $maTemplates ? 'elements' : 'custom',
            'label' => $maTemplates ? JText::_('VBO_MESSAGE_TEMPLATE') : '',
            'html'  => !$maTemplates ? '<p class="err">No messaging accounts configured through the Channel Manager. Unable to proceed.</p>' : '',
            'asset_options' => [
                'placeholder' => JText::_('VBO_MESSAGE_TEMPLATE'),
                'allowClear'  => false,
            ],
            'inline' => false,
            'wrapdivcls' => 'vbo-singleselect-inline-elems-wrap vbo-singleselect-inline-small-icons',
            'style_selection' => true,
            'elements' => $maTemplates,
        ], function($val) {
            return !empty($val) || $val === false;
        });

        // return the list of parameters
        return [
            'cron_lbl' => [
                'type'  => 'custom',
                'label' => '',
                'html'  => '<h4><i class="' . VikBookingIcons::i('fab fa-whatsapp', 'vbo-enabled-icon') . '"></i> <i class="' . VikBookingIcons::i('paper-plane') . '"></i>&nbsp;' . $this->getTitle() . '</h4>',
            ],
            'checktype' => [
                'type'    => 'select',
                'label'   => JText::_('VBOCRONSMSREMPARAMCTYPE'),
                'options' => $checktype,
            ],
            'remindbefored' => [
                'type'        => 'number',
                'label'       => JText::_('VBOCRONSMSREMPARAMBEFD'),
                'default'     => 1,
                'conditional' => 'checktype:checkin',
            ],
            'remindafterd' => [
                'type'        => 'number',
                'label'       => JText::_('VBO_DAYS_OFFSET'),
                'default'     => 0,
                'conditional' => 'checktype!:checkin',
            ],
            'ota_res' => [
                'type'    => 'select',
                'label'   => JText::_('VBO_CRON_OTA_RES'),
                'help'    => JText::_('VBO_CRON_OTA_RES_HELP'),
                'default' => 1,
                'options' => [
                    1 => JText::_('VBO_INCLUDED'),
                    2 => JText::_('VBO_INCLUDE_ONLY'),
                    0 => JText::_('VBO_EXCLUDED'),
                ],
            ],
            'ma_config' => $maConfigData,
            'listings' => [
                'type'     => 'listings',
                'label'    => JText::_('VBO_LISTINGS'),
                'help'     => sprintf('(%s)', JText::_('VBOFILTEISROPTIONAL')),
                'multiple' => true,
                'asset_options' => [
                    'placeholder' => JText::_('VBO_LISTINGS'),
                    'allowClear'  => true,
                ],
            ],
            'test' => [
                'type' => 'checkbox',
                'label'   => JText::_('VBOCRONSMSREMPARAMTEST'),
                'default' => 0,
            ],
            'help' => [
                'type'  => 'custom',
                'label' => '',
                'html'  => '<p class="vbo-cronparam-suggestion"><i class="vboicn-lifebuoy"></i>' . JText::_('VBOCRONSMSREMHELP') . '</p>',
            ],
        ];
    }

    /**
     * Returns the title of the cron job.
     * 
     * @return  string
     */
    public function getTitle()
    {
        return JText::_('VBO_CRON_MESSAGING_REMINDER_TITLE');
    }
    
    /**
     * Executes the cron job.
     * 
     * @return  boolean  True on success, false otherwise.
     */
    protected function execute()
    {
        $db = JFactory::getDbo();

        // collect execution params
        $checktype = $this->params->get('checktype', 'checkin');
        $remindbefored = (int) $this->params->get('remindbefored');
        $remindafterd = (int) $this->params->get('remindafterd');
        $listings = (array) $this->params->get('listings');
        $maConfigIdentifier = $this->params->get('ma_config');

        if (!$maConfigIdentifier) {
            $this->output('<span>No messaging accounts configured. Unable to proceed.</span>');
            return true;
        }

        // get messaging account data
        list($accountId, $phoneId, $configId) = explode(':', $maConfigIdentifier);

        // access messaging accounts model
        $maModel = VCMMessagingAccountsModel::getInstance();

        // fetch requested messaging account record
        $accountRecord = $maModel->getItem([
            'account_id' => $accountId,
            'phone_id'   => $phoneId,
        ]);

        if (!$accountRecord || empty($accountRecord->settings['configurations'][$configId])) {
            $this->output('<span>Could not find the requested messaging account.</span>');
            return true;
        }

        // load channel details
        $channelDetails = VikChannelManager::getChannel($accountRecord->idchannel);
        if (!$channelDetails) {
            $this->output('<span>Messaging channel not found.</span>');
            return true;
        }

        // wrap the messaging account configuration into a registry
        $configRegistry = null;
        if ($accountRecord->idchannel == VikChannelManagerConfig::WHATSAPP) {
            $configRegistry = VCMWhatsappTemplateParser::getInstance($accountRecord->settings['configurations'][$configId], $accountRecord, $configId);
        }

        // obtain configuration name and language code
        $configName = $configRegistry ? $configRegistry->getName() : null;
        $configLang = $configRegistry ? $configRegistry->getLanguageCode() : null;

        // build date-time intervals
        if ($checktype == 'checkin') {
            $start_ts = mktime( 0,  0,  0, date('n'), ((int) date('j') + $remindbefored), date('Y'));
            $end_ts   = mktime(23, 59, 59, date('n'), ((int) date('j') + $remindbefored), date('Y'));
        } else {
            $start_ts = mktime( 0,  0,  0, date('n'), ((int) date('j') + $remindafterd), date('Y'));
            $end_ts   = mktime(23, 59, 59, date('n'), ((int) date('j') + $remindafterd), date('Y'));
        }

        if ($checktype == 'bookts') {
            if ((int) date('G') === 0) {
                /**
                 * If the cron runs at midnight, no matter what's the scheduled execution interval, the
                 * query may miss bookings made after 23:00, hypothetically after the last cron execution
                 * of the day. For this reason, the start date is anticipated by one hour in order to
                 * get all bookings made after 23:00:00 of the day before. The query may pull bookings
                 * that were already notified, but the tracker will prevent duplicate notifications.
                 * 
                 * @since   1.18.23 (J) - 1.8.23 (WP)
                 */
                $start_ts -= 3600;
            }

            $this->output('<p>Reading bookings with creation datetime between: ' . date('c', $start_ts) . ' - ' . date('c', $end_ts) . '</p>');
        } else {
            $this->output('<p>Reading bookings with ' . ($checktype == 'checkout' ? 'check-out' : 'check-in') . ' datetime between: ' . date('c', $start_ts) . ' - ' . date('c', $end_ts) . '</p>');
        }
    
        if ($this->params->get('ota_res', 1) == 2) {
            $this->output('<p>Including only OTA reservations</p>');
        } elseif ($this->params->get('ota_res', 1) == 0) {
            $this->output('<p>Excluding OTA reservations</p>');
        }

        $query = $db->getQuery(true);

        $query->select('o.*');
        $query->select($db->qn('co.idcustomer'));
        $query->select(sprintf('CONCAT_WS(\' \', %s, %s) AS %s',
            $db->qn('c.first_name'),
            $db->qn('c.last_name'),
            $db->qn('customer_name')
        ));

        $query->from($db->qn('#__vikbooking_orders', 'o'));
        $query->leftJoin($db->qn('#__vikbooking_customers_orders', 'co') . ' ON ' . $db->qn('co.idorder') . ' = ' . $db->qn('o.id'));
        $query->leftJoin($db->qn('#__vikbooking_customers', 'c') . ' ON ' . $db->qn('co.idcustomer') . ' = ' . $db->qn('c.id'));

        if ($checktype == 'bookts') {
            $query->where($db->qn('o.ts') . ' >= ' . (int) $start_ts);
            $query->where($db->qn('o.ts') . ' <= ' . (int) $end_ts);
        } else {
            $query->where($db->qn('o.' . ($checktype == 'checkout' ? 'checkout' : 'checkin')) . ' >= ' . (int) $start_ts);
            $query->where($db->qn('o.' . ($checktype == 'checkout' ? 'checkout' : 'checkin')) . ' <= ' . (int) $end_ts);
        }
        $query->where($db->qn('o.closure') . ' = 0');
        $query->where($db->qn('o.status') . ' = ' . $db->q('confirmed'));
        $query->where($db->qn('o.phone') . ' IS NOT NULL');

        if ($checktype == 'precheckedin') {
            // target only the bookings with pre-checkin information
            $query->select($db->qn('co.pax_data'));
            $query->where([
                $db->qn('co.idcustomer') . ' IS NOT NULL',
                $db->qn('co.pax_data') . ' IS NOT NULL',
            ]);
        }

        if ($listings) {
            // filter bookings by listing IDs
            $listings = array_filter(array_map('intval', $listings));
            if ($listings) {
                $query->leftJoin($db->qn('#__vikbooking_ordersrooms', 'or') . ' ON ' . $db->qn('or.idorder') . ' = ' . $db->qn('o.id'));
                $query->where($db->qn('or.idroom') . ' IN (' . implode(', ', $listings) . ')');
            }
        }

        $db->setQuery($query);
        $bookings = $db->loadAssocList();

        if (!$bookings) {
            $this->output('<span>No bookings to notify through messaging.</span>');
            return true;
        }

        /**
         * Apply filter for OTA bookings.
         */
        if ($this->params->get('ota_res', 1) != 1) {
            foreach ($bookings as $k => $booking) {
                $is_ota_res = (!empty($booking['channel']) && !empty($booking['idorderota']));
                if ($this->params->get('ota_res', 1) == 2 && !$is_ota_res) {
                    // not an OTA reservation, and only OTA reservations should be included
                    unset($bookings[$k]);
                    continue;
                }
                if ($this->params->get('ota_res', 1) == 0 && $is_ota_res) {
                    // it's an OTA reservation, and only website reservations should be included
                    unset($bookings[$k]);
                    continue;
                }
            }
        }

        // check if we still got bookings left
        if (!$bookings) {
            $this->output('<span>No more bookings to notify.</span>');
            return true;
        }

        // log status
        $this->output('<p>Bookings to be notified: ' . count($bookings) . '</p>');

        // determine if we are running in test mode
        $isTestMode = boolval($this->params->get('test', 0));

        // scan all booking records
        foreach ($bookings as $record) {
            if ($this->isTracked($record['id'])) {
                // the element has been already processed, skip it
                $this->output('<span>Booking ID ' . $record['id'] . ' (' . $record['customer_name'] . ') was already notified. Skipped.</span>');
                continue;
            }

            // wrap booking record into a registry
            try {
                $booking = VBOBookingRegistry::getInstance($record);
            } catch (Exception $e) {
                // propagate error
                $this->output('<span>Error with booking ID ' . $record['id'] . ': ' . $e->getMessage() . '</span>');
                continue;
            }

            // get recipient (guest) phone number
            $phoneNumber = $booking->getPhoneNumber();
            if (!$phoneNumber) {
                // unable to proceed without a recipient
                $this->output('<span>Missing phone number for booking ID ' . $booking->getID() . '.</span>');
                continue;
            }

            if ($isTestMode) {
                // do not proceed
                $this->output('<span>Booking ID ' . $booking->getID() . ' would be notified via messaging at ' . $phoneNumber . '. Test mode enabled.</span>');
                continue;
            }

            // get booking language
            $bookingLang = strtolower(substr((string) $booking->getProperty('lang', ''), 0, 2));

            /**
             * Check if the current configuration ID should be switched to the proper language.
             */
            $useConfigId = $configId;
            $useConfigRegistry = $configRegistry ? (clone $configRegistry) : $configRegistry;
            if ($useConfigRegistry && $configName && $configLang && $bookingLang && $configLang != $bookingLang) {
                // the template configuration language does not fit the booking language
                foreach ($accountRecord->settings['configurations'] as $configIndex => $otherConfigData) {
                    if ($configIndex == $configId) {
                        // skip default configuration
                        continue;
                    }
                    $otherConfigRegistry = VCMWhatsappTemplateParser::getInstance($otherConfigData, $accountRecord, $configIndex);
                    if ($otherConfigRegistry->getName() == $configName && $otherConfigRegistry->getLanguageCode() == $bookingLang) {
                        // better fit found for the same template name, switch template configuration to use
                        $useConfigId = $configIndex;
                        $useConfigRegistry = $otherConfigRegistry;
                        // stop searching
                        break;
                    }
                }
            }

            // register booking messaging account provider
            $maModel->setBookingAccountProvider($booking, $accountRecord);

            // access chat handler first
            $chatHandler = VikBooking::getVcmChatInstance($booking->getID(), $channelDetails['name']);

            if (!$chatHandler) {
                $this->output('<span>Could not invoke proper chat handler.</span>');
                continue;
            }

            // build chat message object
            $chatMessage = new VCMChatMessage(
                // no message content
                '',
                // no attachments
                [],
                // data to bind
                [
                    'recipient' => $phoneNumber,
                    'account' => $accountRecord,
                    'message_template' => $useConfigId,
                    'mark_previous_replied' => true,
                ]
            );

            // inject thread ID with recipient phone number
            $chatMessage->set('idthread', $phoneNumber);

            try {
                // send message
                if (!$chatHandler->send($chatMessage)) {
                    throw new Exception($chatHandler->getError() ?: 'Could not send the message template to recipient phone number.', 500);
                }

                // append execution log
                $this->appendLog('Message successfully sent to booking ID ' . $booking->getID() . '.');
            } catch (Exception $e) {
                // output log
                $this->output('<span>Could not send message to booking ID ' . $booking->getID() . ': ' . $e->getMessage() . '</span>');
                // append execution log
                $this->appendLog('Could not send message to booking ID ' . $booking->getID() . ': ' . $e->getMessage());
                // do not proceed
                continue;
            }

            // store the execution flag for this notified booking ID
            $this->track($booking->getID());
        }

        return true;
    }

    /**
     * Checks whether the specified element has been already processed.
     * 
     * @param   mixed    $element  The element to check.
     * 
     * @return  bool     True if already processed, false otherwise.
     */
    protected function isTracked($element)
    {
        // launch backward compatibility process
        $this->normalizeDeprecatedFlag();
        // invoke trait method
        return $this->traitIsTracked($element);
    }
}
