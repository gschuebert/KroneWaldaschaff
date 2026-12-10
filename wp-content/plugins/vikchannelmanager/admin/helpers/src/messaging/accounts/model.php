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
 * Messaging accounts model.
 * 
 * @since   1.9.19
 */
final class VCMMessagingAccountsModel
{
    /**
     * Class constructor.
     */
    public function __construct()
    {}

    /**
     * Proxy for immediately accessing the object.
     * 
     * @return  static
     */
    public static function getInstance()
    {
        return new static;
    }

    /**
     * Returns a list of template variables and related values or examples.
     * 
     * @param   VCMMessagingTemplateDecorator|null  $decorator
     * 
     * @return  array
     */
    public function getTemplateVariables(?VCMMessagingTemplateDecorator $decorator = null)
    {
        if (!$decorator) {
            // use an empty booking as placeholder
            $decorator = new VCMMessagingTemplateDecoratorBooking;
        }

        /** @var array */
        $params = $decorator->getTags();

        // return the associative list by wrapping the param keys within curly brackets
        return array_combine(array_map(function($param) {
            return sprintf('{{%s}}', $param);
        }, array_keys($params)), array_values($params));
    }

    /**
     * Extracts a list of template variables (parameters).
     * 
     * @param   string  $tmpl   The template body to parse.
     * 
     * @return  array
     */
    public function extractTemplateVariables(string $tmpl)
    {
        preg_match_all('/\{\{?([a-z0-9_]+)\}\}/U', $tmpl, $matches);

        return (array) ($matches[0] ?? []);
    }

    /**
     * Builds a list of known template variables (parameters) and examples.
     * 
     * @param   array                               $tplVars    The matched parameter (variable) strings list.
     * @param   VCMMessagingTemplateDecorator|null  $decorator  Template tags decorator instance.
     * 
     * @return  array  Associative array of param-value pairs.
     */
    public function matchTemplateVariables(array $tplVars, ?VCMMessagingTemplateDecorator $decorator = null)
    {
        $matchingParams = [];
        $knownParams = $this->getTemplateVariables($decorator);

        foreach ($tplVars as $tplVar) {
            if (isset($knownParams[$tplVar])) {
                $plainParam = str_replace(['{', '}'], '', $tplVar);
                $matchingParams[$plainParam] = $knownParams[$tplVar];
            }
        }

        return $matchingParams;
    }

    /**
     * Item loading implementation.
     *
     * @param   mixed  $pk   An optional primary key value to load the row by,
     *                       or an associative array of fields to match.
     *
     * @return  ?object      The record object on success, null otherwise.
     */
    public function getItem($pk)
    {
        $dbo = JFactory::getDbo();

        $q = $dbo->getQuery(true)
            ->select('*')
            ->from($dbo->qn('#__vikchannelmanager_messaging_accounts'));

        if (is_array($pk)) {
            foreach ($pk as $column => $value) {
                $q->where($dbo->qn($column) . ' = ' . $dbo->q($value));
            }
        } else {
            $q->where($dbo->qn('id') . ' = ' . (int) $pk);
        }

        $dbo->setQuery($q, 0, 1);

        $record = $dbo->loadObject();

        if ($record) {
            $this->normalizeRecord($record);
        }

        return $record;
    }

    /**
     * Items loading implementation.
     *
     * @param   array   $clauses    List of associative columns to fetch
     *                              (column => [operator, value])
     * @param   int     $start      Query limit start.
     * @param   int     $lim        Query limit value.
     *
     * @return  array               List of record objects.
     */
    public function getItems(array $clauses = [], int $start = 0, int $lim = 0)
    {
        $dbo = JFactory::getDbo();

        $q = $dbo->getQuery(true)
            ->select('*')
            ->from($dbo->qn('#__vikchannelmanager_messaging_accounts'));

        foreach ($clauses as $column => $data) {
            if (!is_array($data)) {
                $data = [
                    'value' => $data,
                ];
            }

            if (!isset($data['value'])) {
                continue;
            }

            $q->where($dbo->qn($column) . ' ' . ($data['operator'] ?? '=') . ' ' . $dbo->q($data['value']));
        }

        $q->order($dbo->qn('account_id') . ' ASC');

        $dbo->setQuery($q, $start, $lim);

        $records = $dbo->loadObjectList();

        return array_map([$this, 'normalizeRecord'], $records);
    }

    /**
     * Stores a new messaging account record.
     * 
     * @param   array|object  $record  The record to store.
     * 
     * @return  ?int                   The new record ID or null.
     */
    public function save($record)
    {
        $dbo = JFactory::getDbo();

        $record = (object) $record;

        if (!empty($record->settings) && !is_scalar($record->settings)) {
            $record->settings = json_encode($record->settings);
        }

        $dbo->insertObject('#__vikchannelmanager_messaging_accounts', $record, 'id');

        return $record->id ?? null;
    }

    /**
     * Updates an existing messaging account record.
     * 
     * @param   array|object  $record  The record details to update.
     * 
     * @return  bool
     */
    public function update($record)
    {
        $dbo = JFactory::getDbo();

        $record = (object) $record;

        if (empty($record->id)) {
            return false;
        }

        if (!empty($record->settings) && !is_scalar($record->settings)) {
            $record->settings = json_encode($record->settings);
        }

        return (bool) $dbo->updateObject('#__vikchannelmanager_messaging_accounts', $record, 'id');
    }

    /**
     * Deletes a messaging account record.
     * 
     * @param   array|int   $id     The record(s) to delete.
     * 
     * @return  bool
     */
    public function delete($id)
    {
        $dbo = JFactory::getDbo();

        if (!is_array($id)) {
            $id = (array) $id;
        }

        $id = array_map('intval', $id);

        if (!$id) {
            return false;
        }

        $dbo->setQuery(
            $dbo->getQuery(true)
                ->delete($dbo->qn('#__vikchannelmanager_messaging_accounts'))
                ->where($dbo->qn('id') . ' IN (' . implode(', ', $id) . ')')
        );

        $dbo->execute();

        return (bool) $dbo->getAffectedRows();
    }

    /**
     * Returns a list of messaging account configurations data.
     * Useful to allow the selection of a specific m.a. configuration.
     * 
     * @param   VCMMessagingTemplateDecorator|null  $decorator  Optional template decorator instance.
     * @param   array|null                          $options    Loading options.
     * 
     * @return  array
     */
    public function getConfigurationsData(?VCMMessagingTemplateDecorator $decorator = null, ?array $options = null)
    {
        // build the list
        $configurationsData = [];

        // scan all configured messaging accounts
        foreach ($this->getItems((array) ($options['filter_items'] ?? [])) as $messagingAccount) {
            // get messaging account channel
            $maChannel = VikChannelManager::getChannel($messagingAccount->idchannel);
            if ($maChannel && $messagingAccount->idchannel == VikChannelManagerConfig::WHATSAPP) {
                $maChannel['name'] = 'WhatsApp';
            }
            // scan all template message configurations
            foreach ((array) ($messagingAccount->settings['configurations'] ?? []) as $configIndex => $tplData) {
                // wrap the template message configuration onto a registry
                $copyAccount = clone $messagingAccount;
                unset($copyAccount->settings['configurations']);
                $configRegistry = VCMWhatsappTemplateParser::getInstance($tplData, $copyAccount, $configIndex);

                if (!empty($options['listings']) && $configRegistry->getListings() && !array_intersect($options['listings'], $configRegistry->getListings())) {
                    // uneligible template configuration due to listings filtering
                    continue;
                }

                if (empty($options['any_status']) && !$configRegistry->isApproved()) {
                    // un-approved template
                    continue;
                }

                if (($options['status'] ?? '') && strcasecmp($configRegistry->getMetaStatus(), (string) $options['status'])) {
                    // non-matching status
                    continue;
                }

                if (!empty($options['lang']) && strcasecmp($configRegistry->getLanguageCode(), (string) $options['lang'])) {
                    // non-matching language
                    continue;
                }

                // push messaging account configuration data
                $configurationsData[] = [
                    'identifier'   => sprintf('%s:%s:%s', $configRegistry->getAccountID(), $configRegistry->getPhoneID(), $configRegistry->getConfigIndex()),
                    'channel_id'   => $messagingAccount->idchannel,
                    'channel_name' => ucwords((string) ($maChannel['name'] ?? '')),
                    'channel_logo' => VikChannelManager::getLogosInstance((string) ($maChannel['name'] ?? ''))->getTinyLogoURL() ?: '',
                    'record_id'    => $messagingAccount->id,
                    'account_id'   => $configRegistry->getAccountID(),
                    'phone_id'     => $configRegistry->getPhoneID(),
                    'config_id'    => $configRegistry->getConfigIndex(),
                    'name'         => $configRegistry->getName(),
                    'lang'         => $configRegistry->getLanguageCode(),
                    'body_text'    => $configRegistry->getMessagePreview($decorator),
                    'preview_html' => $configRegistry->getPreviewHTML($decorator),
                ];
            }
        }

        // sort list by template name and language
        usort($configurationsData, function($a, $b) {
            if ($a['name'] == $b['name']) {
                return strcasecmp($a['lang'], $b['lang']);
            }

            return strcasecmp($a['name'], $b['name']);
        });

        // check for best language
        $bestLanguage = $decorator ? $decorator->getPreferredLanguage() : null;
        if ($bestLanguage) {
            // sort list by best-fitting preferred language
            $bestLanguage = substr($bestLanguage, 0, 2);
            usort($configurationsData, function($a, $b) use ($bestLanguage) {
                $aMatch = stripos($a['lang'], $bestLanguage);
                $bMatch = stripos($b['lang'], $bestLanguage);

                if ($aMatch === 0 && $bMatch !== 0) {
                    return -1;
                }

                if ($aMatch !== 0 && $bMatch === 0) {
                    return 1;
                }

                return 0;
            });
        }

        // returns the sorted list
        return $configurationsData;
    }

    /**
     * Sets the messaging account provider information within the given booking.
     * 
     * @param   object              $account    The messaging account record.
     * @param   VBOBookingRegistry  $booking    The booking registry.
     * 
     * @return  void
     */
    public function setBookingAccountProvider(VBOBookingRegistry $booking, object $account)
    {
        // access booking type-data
        $bookingData = $booking->getOTATypeData();

        // check if the current messaging account provider is already set
        $maExists = false;
        foreach ((array) ($bookingData['macc'] ?? []) as &$bookingAccount) {
            if ($account->idchannel == ($bookingAccount['provider'] ?? null)) {
                // turn flag on
                $maExists = true;

                // replace existing messaging account data
                $bookingAccount = array_merge($bookingAccount, [
                    'provider'   => $account->idchannel,
                    'account_id' => $account->account_id,
                    'phone_id'   => $account->phone_id,
                ]);

                // abort
                break;
            }
        }

        // unset last reference
        unset($bookingAccount);

        if (!$maExists) {
            // set messaging account provider data
            $bookingData['macc'] = (array) ($bookingData['macc'] ?? []);
            $bookingData['macc'][] = [
                'provider'   => $account->idchannel,
                'account_id' => $account->account_id,
                'phone_id'   => $account->phone_id,
            ];
        }

        // update booking record with the messaging account information
        VBOModelReservation::getInstance()->updateOTATypeData($bookingData, $booking->getID());
    }

    /**
     * Parses a messaging account record object to normalize its properties.
     * 
     * @param   object  $record    The messaging account record object.
     * 
     * @return  object
     */
    private function normalizeRecord(object $record)
    {
        if (!empty($record->settings) && is_scalar($record->settings)) {
            $record->settings = (array) json_decode($record->settings, true);
        }

        return $record;
    }
}
