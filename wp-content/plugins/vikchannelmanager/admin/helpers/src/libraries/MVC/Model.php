<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

namespace E4J\VCM\MVC;

defined('ABSPATH') or die('No script kiddies please!');

/**
 * Basic model interface.
 * 
 * @since 1.9.27
 */
interface Model
{
    /**
     * Basic item loading implementation.
     *
     * @param   mixed  $pk   An optional primary key value to load the row by, or an array of fields to match.
     *                       If not set the instance property value is used.
     *
     * @return  object|null  The record object on success, null otherwise.
     */
    public function getItem($pk);

    /**
     * Basic items loading implementation.
     *
     * @param   array     $clauses   List of associative columns to fetch (column => [operator, value] or column => value).
     * @param   int       $start     The query offset.
     * @param   int|null  $lim       The maximum number of items to fetch (NULL to ignore the limit).
     * @param   array     $ordering  Optional associative list of ordering columns.
     *
     * @return  object[]
     */
    public function getItems(array $clauses = [], int $start = 0, ?int $lim = null, array $ordering = []);

    /**
     * Method to save the form data.
     *
     * @param   array|object  $data  The form data.
     *
     * @return  int|bool  The primary key of the saved item, false otherwise.
     *                    True in case of success and the primary key does not exist.
     */
    public function save($data);

    /**
     * Method to delete one or more records.
     *
     * @param   mixed  $pks  An array of record primary keys.
     *
     * @return  bool   True if successful, false if an error occurs.
     */
    public function delete($pks);

    /**
     * Method to truncate all the existing records.
     *
     * @return  bool  True if successful, false if an error occurs.
     */
    public function truncate();
}
