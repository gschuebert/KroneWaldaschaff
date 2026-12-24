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
 * VikChannelManager App Translation Strings model implementation.
 *
 * @since   1.9.35
 */
final class VCMModelApptnstrings extends VCMMvcModel
{
    /**
     * The database table name.
     * 
     * @var string
     */
    protected $tableName = '#__vikchannelmanager_app_tn_strings';

    /**
     * Runs before saving the given data.
     * 
     * @param   array    &$data  A reference to the data to save.
     * 
     * @return  bool     True on success, false otherwise.
     */
    protected function preflight(array &$data)
    {
        // always force updated at value
        $data['updated_at'] = JFactory::getDate('now', JFactory::getApplication()->get('offset'))->toSql();

        return parent::preflight($data);
    }

    /**
     * Updates an existing record's properties with NULL values.
     * 
     * @param   mixed   $data   Either an array or an object representing the record.
     * 
     * @return  mixed   False in case of errors, record's primary key otherwise.
     */
    public function updateWithNulls($data)
    {
        $data = (array) $data;

        if (empty($data[$this->tableKeyName])) {
            // primary key must be set for updating the record
            return false;
        }

        if (!$this->preflight($data)) {
            return false;
        }

        // construct the object that will be saved
        $table = $this->prepareSaveData($data);

        if (!$table) {
            return false;
        }

        $db = JFactory::getDbo();

        // update record with null values
        $res = $db->updateObject($this->tableName, $table, $this->tableKeyName, $nulls = true);

        if (!$res) {
            // something went wrong while saving the record
            return false;
        }

        if (empty($table->{$this->tableKeyName})) {
            // no PK is an unexpected behaviour
            return false;
        }

        // run postflight
        $this->postflight((array) $data, false);

        // return the record's primary key
        return $table->{$this->tableKeyName};
    }

    /**
     * Returns the list of active string records sorted by position ascending.
     * 
     * @return  array   List of object records, if any.
     */
    public function getActive()
    {
        return $this->getItems(['removed_at' => null], 0, 0, [], ['position' => 'ASC']);
    }

    /**
     * Recursively scans the JSON-decoded content of an App translation file and flattens it.
     * 
     * @param   array   $node      The current associative array translation node.
     * @param   string  $prefix    String identifying the previous flattened path.
     * @param   array   &$flat     Pool of currently flattened string keys and definitions.
     * @param   array   &$skipped  List of invalid string keys.
     * 
     * @return  array   Associative list of flattened language definitions and invalid string keys.
     */
    public function flattenTranslations(array $node, string $prefix = '', array &$flat = [], array &$skipped = [])
    {
        foreach ($node as $key => $value) {
            // check if we have a nested translation key
            $path = $prefix === '' ? (string) $key : $prefix . '.' . $key;

            if (is_array($value)) {
                $this->flattenTranslations($value, $path, $flat, $skipped);
            } elseif (!is_string($value) || mb_strlen($path) > 256 || array_key_exists($path, $flat)) {
                // not a string, key too long, or "a.b" defined both literally and nested
                $skipped[] = $path;
            } else {
                $flat[$path] = $value;
            }
        }

        return [
            'strings' => $flat,
            'skipped' => $skipped,
        ];
    }

    /**
     * Synchronizes the default language definition values.
     * 
     * @param   string  $json   Raw (JSON-encoded) content of the default translation file (en.json).
     * 
     * @return  array   Associative list of operations performed.
     * 
     * @throws  RuntimeException
     */
    public function syncDefaultLanguageValues(string $json)
    {
        // remove the UTF-8 BOM, if any
        $data = json_decode(preg_replace('/^\xEF\xBB\xBF/', '', $json), true);

        if (!is_array($data) || !$data) {
            throw new RuntimeException('Invalid en.json: ' . json_last_error_msg());
        }

        $result  = $this->flattenTranslations($data);
        $strings = $result['strings'];

        // map the existing records by key
        $existing = [];
        $active = 0;
        foreach ($this->getItems() as $row) {
            $existing[$row->string_key] = $row;
            $active += $row->removed_at === null ? 1 : 0;
        }

        // safety net against truncated or wrong files
        if (!$strings || count($strings) < $active / 2) {
            throw new RuntimeException('en.json looks incomplete, import aborted.');
        }

        $stats = [
            'added'    => 0,
            'changed'  => 0,
            'restored' => 0,
            'removed'  => 0,
            'skipped'  => $result['skipped'],
        ];
        $now = JFactory::getDate('now', JFactory::getApplication()->get('offset'))->toSql();
        $position = 0;

        foreach ($strings as $key => $definition) {
            $position++;
            $row = $existing[$key] ?? null;

            if ($row === null) {
                // store a new record
                $this->save([
                    'string_key' => (string) $key,
                    'definition' => $definition,
                    'position'   => $position,
                    'updated_at' => $now,
                ]);
                $stats['added']++;
                continue;
            }

            unset($existing[$key]);

            $changes = [];
            if ($row->definition !== $definition) {
                $changes['definition'] = $definition;
                $changes['updated_at'] = $now;
                $stats['changed']++;
            }
            if ($row->removed_at !== null) {
                $changes['removed_at'] = null;
                $stats['restored']++;
            }
            if ((int) $row->position !== $position) {
                $changes['position'] = $position;
            }
            if ($changes) {
                // update record by ID, by updating NULL values
                $changes['id'] = (int) $row->id;
                $this->updateWithNulls($changes);
            }
        }

        // whatever is left no longer exists in en.json
        foreach ($existing as $row) {
            if ($row->removed_at === null) {
                // update record by setting the removal date
                $this->save([
                    'id' => (int) $row->id,
                    'removed_at' => $now,
                ]);
                $stats['removed']++;
            }
        }

        return $stats;
    }
}
