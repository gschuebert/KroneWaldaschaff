<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\MVC\Models;

defined('ABSPATH') or die('No script kiddies please!');

use E4J\VCM\MVC\Model;

/**
 * Basic database model interface.
 * 
 * @since 1.9.27
 */
abstract class DatabaseModel implements Model
{
    /**
     * Cache used to store the supported columns of the database table.
     * 
     * @param array|null
     */
    protected ?array $fields = null;

    /**
     * The database table name.
     * 
     * @var string
     */
    protected string $tableName;

    /**
     * The database table primary key name.
     * 
     * @var string|null
     */
    protected ?string $tableKeyName;

    /**
     * The database instance.
     * 
     * @var \JDatabaseDriver
     */
    protected $db;

    /**
     * Class constructor.
     * 
     * @param  array  $options  A configuration array.
     */
    public function __construct(array $options)
    {
        if (empty($options['table'])) {
            throw new \RuntimeException('Missing required [table] attribute.', 400);
        }

        // set up database table name
        $this->tableName = $options['table'];

        // set up database table primary key column name, if any
        $this->tableKeyName = $options['key'] ?? null;

        // set up database driver instance, or use default one
        $this->db = $options['db'] ?? \JFactory::getDbo();
    }

    /**
     * @inheritDoc
     */
    public function getItem($pk)
    {
        $query = $this->db->getQuery(true)
            ->select('*')
            ->from($this->db->qn($this->tableName));

        if (is_array($pk)) {
            // all the specified columns must match
            foreach ($pk as $column => $value) {
                $query->where($this->db->qn($column) . ' = ' . $this->db->q($value));
            }
        } else {
            if (!$this->tableKeyName) {
                throw new \RuntimeException('Missing table primary key.', 400);
            }

            // search by primary key
            $query->where($this->db->qn($this->tableKeyName) . ' = ' . $this->db->q($pk));
        }

        $this->db->setQuery($query, 0, 1);
        return $this->db->loadObject();
    }

    /**
     * @inheritDoc
     */
    public function getItems(array $clauses = [], int $start = 0, ?int $lim = null, array $ordering = [])
    {
        $query = $this->db->getQuery(true)
            ->select('*')
            ->from($this->db->qn($this->tableName));

        // iterate all the specified conditions
        foreach ($clauses as $column => $data) {
            if (!is_array($data)) {
                // convert structure
                $data = ['value' => $data];
            }

            $data = (array) $data;

            if (is_null($data['value'])) {
                $query->where($this->db->qn($column) . ' IS NULL');
            }
            else if (is_array($data['value'])) {
                $query->where($this->db->qn($column) . ' IN (' . implode(',', array_map([$this->db, 'q'], $data['value'])) . ')');
            } else {
                $query->where($this->db->qn($column) . ' ' . ($data['operator'] ?? '=') . ' ' . $this->db->q($data['value']));
            }
        }

        if ($ordering) {
            // sort by given columns
            foreach ($ordering as $column => $direction) {
                // set ordering column
                $query->order($this->db->qn($column) . ' ' . (!strcasecmp((string) $direction, 'DESC') ? 'DESC' : 'ASC'));
            }
        } else if ($this->tableKeyName) {
            // default ordering column
            $query->order($this->db->qn($this->tableKeyName) . ' ASC');
        }

        $this->db->setQuery($query, $start, $lim);
        return $this->db->loadObjectList();
    }

    /**
     * @inheritDoc
     */
    public function save($data)
    {
        if ($data instanceof \JsonSerializable) {
            $data = $data->jsonSerialize();
        }

        $data = (array) $data;

        // let the children bind the data array before save
        if (!$this->savePreflight($data)) {
            return false;
        }

        // check if we have an empty record
        $isNew = $this->tableKeyName ? empty($data[$this->tableKeyName]) : true;

        // store the object within the database
        $pk = $this->store((array) $data);

        if (!$pk) {
            return false;
        }

        // let the children perform extra actions after saving
        $this->savePostflight((array) $data, $isNew);

        return $pk;
    }

    /**
     * Runs before saving the given data.
     * It is possible to inject here additional properties to save.
     * 
     * @param   array  &$data  A reference to the data to save.
     * 
     * @return  bool   True on success, false otherwise.
     */
    protected function savePreflight(array &$data)
    {
        // children can override this method to perform extra checks
        return true;
    }

    /**
     * Saves the specified data into the database.
     * 
     * @param   array  $data  The requested data.
     * 
     * @return  mixed  The primary key value of the saved record (true if missing).
     *                 Returns false in case of failure. 
     */
    final protected function store(array $data)
    {
        // construct the object that will be saved
        $table = $this->prepareSaveData($data);

        if (!is_object($table) || !get_object_vars($table)) {
            // nothing to save here
            return false;
        }

        if ($this->tableKeyName && !empty($table->{$this->tableKeyName})) {
            // update needed
            $res = $this->db->updateObject($this->tableName, $table, $this->tableKeyName);
        } else {
            // insert needed
            $res = $this->db->insertObject($this->tableName, $table, $this->tableKeyName);
        }

        if (!$res) {
            // something went wrong while saving the record
            return false;
        }

        // check again whether the PK has been filled in
        if ($this->tableKeyName && empty($table->{$this->tableKeyName})) {
            // no PK, just return true
            return true;
        }

        return $table->{$this->tableKeyName};
    }

    /**
     * Converts the array data into an object compatible with the database
     * structure of the specified table.
     * 
     * @param   array   $data  The requested data.
     * 
     * @return  object  The object ready to be saved.
     */
    protected function prepareSaveData(array $data)
    {
        $table = new \stdClass;

        // bind only the columns supported by the database table
        foreach ($this->getTableColumns() as $field => $type) {
            if (isset($data[$field])) {
                // always encode in JSON format non-scalar values
                if (!is_scalar($data[$field])) {
                    $data[$field] = json_encode($data[$field]);
                }

                $table->{$field} = $data[$field];
            }
        }

        return $table;
    }

    /**
     * Runs after saving the given data.
     * It is possible to perform here some extra actions.
     * 
     * @param   array  $data   The saved data.
     * @param   bool   $isNew  True in case of insert, false in case of update.
     * 
     * @return  void
     */
    protected function savePostflight(array $data, bool $isNew)
    {
        // children can override this method to perform extra actions
    }

    /**
     * @inheritDoc
     */
    public function delete($pks)
    {
        if (!$pks) {
            // nothing to delete
            return false;
        }

        if (!is_array($pks)) {
            // wrap in an array
            $pks = [$pks];
        }

        // check if we have an associative array
        if (array_keys($pks) !== range(0, count($pks) - 1)) {
            // wrap in an array
            $pks = [$pks];
        }

        $affected = true;

        foreach ($pks as $pk) {
            // fetch item details
            $item = $this->getItem($pk);

            if (!$item) {
                continue;
            }

            // let the children perform extra checks before delete
            if (!$this->deletePreflight($item)) {
                return false;
            }

            // remove item
            $result = $this->remove($item, $pk);

             // let the children perform extra actions after deleting
            $this->deletePostflight($item, $result);

            // track whether somethings has been deleted
            $affected = $affected || $result;
        }

        return $affected;
    }

    /**
     * Runs before deleting the given data.
     * It is possible to perform additional checks here.
     * 
     * @param   object  $item  The item to delete.
     * 
     * @return  bool    True on success, false otherwise.
     */
    protected function deletePreflight(object $item)
    {
        // children can override this method to perform extra checks
        return true;
    }

    /**
     * Removes the specified item from the database.
     * 
     * @param   object   $item  The record to delete.
     * @param   mixed    $pk    An optional primary key value to load the row by, or an array of fields to match.
     * 
     * @return  bool     True if deleted, false otherwise.
     */
    protected function remove($item, $pk)
    {
        $query = $this->db->getQuery(true)
            ->delete($this->db->qn($this->tableName));

        if (is_array($pk)) {
            // all the specified columns must match
            foreach ($pk as $column => $value) {
                $query->where($this->db->qn($column) . ' = ' . $this->db->q($value));
            }
        } else {
            if (!$this->tableKeyName) {
                throw new \RuntimeException('Missing table primary key.', 400);
            }

            // search by primary key
            $query->where($this->db->qn($this->tableKeyName) . ' = ' . $this->db->q($item->{$this->tableKeyName}));
        }

        $this->db->setQuery($query);
        $this->db->execute();

        return (bool) $this->db->getAffectedRows();
    }

    /**
     * Runs after deleting the given data.
     * It is possible to perform some extra actions here.
     * 
     * @param   object  $item    The deleted record.
     * @param   bool    $result  The deletion status.
     * 
     * @return  void
     */
    protected function deletePostflight(object $item, bool $result)
    {
        // children can override this method to perform extra actions
    }

    /**
     * @inheritDoc
     */
    public function truncate()
    {
        $this->db->setQuery('TRUNCATE TABLE ' . $this->db->qn($this->tableName));
        return $this->db->execute();
    }

    /**
     * Returns all the columns supported by the database table of this model.
     * 
     * @return  array
     */
    public function getTableColumns()
    {
        if ($this->fields === null) {
            try {
                $this->fields = \JFactory::getDbo()->getTableColumns($this->tableName);
            } catch (\Exception $e) {
                $this->fields = [];
            }
        }
        
        return $this->fields;
    }
}
