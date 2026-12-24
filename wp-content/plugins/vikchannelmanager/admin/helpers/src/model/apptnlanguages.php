<?php
/** 
 * @package     VikChannelManager
 * @subpackage  core
 * @author      E4J s.r.l.
 * @copyright   Copyright (C) 2026 E4J s.r.l. All Rights Reserved.
 * @license     http://www.gnu.org/licenses/gpl-2.0.html GNU/GPL
 * @link        https://vikwp.com
 */

// No direct access
defined('ABSPATH') or die('No script kiddies please!');

/**
 * VikChannelManager App Translation Languages model implementation.
 *
 * @since   1.9.35
 */
final class VCMModelApptnlanguages extends VCMMvcModel
{
    /**
     * The database table name.
     * 
     * @var string
     */
    protected $tableName = '#__vikchannelmanager_app_tn_languages';

    /**
     * Returns the list of published language records.
     * 
     * @return  array   List of object records, if any.
     */
    public function getPublished()
    {
        return $this->getItems(['published' => 1], 0, 0, [], ['locale' => 'ASC']);
    }

    /**
     * Validates the given locale string.
     * 
     * @param   string  $locale  The language locale tag to validate.
     * 
     * @return  string|bool      False on error, sanitized string otherwise.
     */
    public function validateLocale(string $locale)
    {
        // language, with an optional region (2 letters or 3 digits)
        if (!preg_match('/^([a-z]{2,3})(?:[-_]([a-z]{2}|\d{3}))?\z/i', trim($locale), $match)) {
            return false;
        }

        $normalized = strtolower($match[1]);

        if (!empty($match[2])) {
            $normalized .= '-' . strtoupper($match[2]);
        }

        // forbid languages that the App already includes
        if (in_array($normalized, ['en', 'it', 'fr', 'es', 'de'], true)) {
            return false;
        }

        return $normalized;
    }

    /**
     * Packs a language with its translation strings by ID.
     * 
     * @param   int     $languageId     The language record ID.
     * @param   array   $activeStrings  Optional App active source strings.
     * 
     * @return  array   Associative list of translations for the given language.
     * 
     * @throws  Exception
     */
    public function buildPack(int $languageId, array $activeStrings = [])
    {
        $languageRecord = $this->getItem($languageId);

        if (!$languageRecord) {
            throw new Exception('Language record not found.', 404);
        }

        // map language translations
        $map = [];
        foreach (VCMMvcModel::getInstance('apptntranslations')->getItems(['language_id' => $languageRecord->id]) as $tnRow) {
            $map[(int) $tnRow->string_id] = $tnRow->translation;
        }

        // make sure we have the active source strings
        $activeStrings = $activeStrings ?: VCMMvcModel::getInstance('apptnstrings')->getActive();

        // build the language translation pack
        $pack = [];
        foreach ($activeStrings as $string) {
            $tnValue = $map[(int) $string->id] ?? '';
            if (trim($tnValue) !== '') {
                $pack[$string->string_key] = $tnValue;
            }
        }

        if (!$pack) {
            throw new Exception('Language record contains no valid translations.', 500);
        }

        return $pack;
    }

    /**
     * Runs before saving the given data.
     * 
     * @param   array    &$data  A reference to the data to save.
     * 
     * @return  bool     True on success, false otherwise.
     */
    protected function preflight(array &$data)
    {
        if (empty($data['id'])) {
            if (empty($data['locale'])) {
                // locale is mandatory for creating a new record
                return false;
            }
            // force creation date
            $data['created_at'] = JFactory::getDate('now', JFactory::getApplication()->get('offset'))->toSql();
        } else {
            // force update date
            $data['updated_at'] = JFactory::getDate('now', JFactory::getApplication()->get('offset'))->toSql();
        }

        if (!empty($data['locale'])) {
            // validate given locale format
            $validLocale = $this->validateLocale((string) $data['locale']);
            if ($validLocale) {
                // update given value
                $data['locale'] = $validLocale;
            } else {
                // abort on validation error
                return false;
            }
        }

        return parent::preflight($data);
    }
}
