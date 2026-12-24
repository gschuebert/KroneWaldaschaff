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
 * VikChannelManager App Translation Translations model implementation.
 *
 * @since   1.9.35
 */
final class VCMModelApptntranslations extends VCMMvcModel
{
    /**
     * The database table name.
     * 
     * @var string
     */
    protected $tableName = '#__vikchannelmanager_app_tn_translations';

    /**
     * Checks that a translation value reflects any original placeholder from source,
     * and applies the necessary sanitizing operations.
     * 
     * @param   mixed   $value   The translation value to sanitize (string expected).
     * @param   string  $source  The original translation from source string.
     * 
     * @return  ?string  Null for an invalid translation, sanitized value otherwise.
     */
    public function sanitizeTranslation($value, string $source)
    {
        if (!is_string($value)) {
            return null;
        }

        $value = trim(strip_tags($value));

        $placeholders = function (string $text) {
            preg_match_all('/{{\s*[^{}]+?\s*}}/', $text, $matches);
            $list = preg_replace('/\s/', '', $matches[0]);
            sort($list);
            return $list;
        };

        return $value !== '' && $placeholders($value) === $placeholders($source) ? $value : null;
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
        if (empty($data['id']) && (empty($data['language_id']) || empty($data['string_id']))) {
            // creating a new record requires its unique keys to be set
            return false;
        }

        if (empty($data['id']) && empty($data['origin'])) {
            // force translation origin
            $data['origin'] = 'manual';
        }

        if (!empty($data['origin']) && strlen((string) $data['origin']) > 10) {
            // cut string value
            $data['origin'] = substr($data['origin'], 0, 10);
        }

        if (strlen((string) ($data['definition'] ?? ''))) {
            // this is not a native column, but it will be used for the source hash
            // and for validating the translation, if any
            $data['source_hash'] = md5((string) $data['definition']);

            if (strlen((string) ($data['translation'] ?? ''))) {
                // validate the translation against the given source
                $validatedTn = $this->sanitizeTranslation((string) $data['translation'], (string) $data['definition']);
                if ($validatedTn !== null) {
                    // set sanitized value
                    $data['translation'] = $validatedTn;
                } else {
                    // abort due to translation validation failure
                    return false;
                }
            }

            // safely get rid of the source definition
            unset($data['definition']);
        }

        if (strlen((string) ($data['translation'] ?? ''))) {
            // always sanitize translation value
            $data['translation'] = trim(strip_tags($data['translation']));
            // make sure the source hash is set
            if (empty($data['source_hash'])) {
                // cannot set a translation without the original definition hash
                return false;
            }
        }

        // always force updated at value
        $data['updated_at'] = JFactory::getDate('now', JFactory::getApplication()->get('offset'))->toSql();

        return parent::preflight($data);
    }
}
