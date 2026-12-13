<?php

if (PHP_SAPI !== 'cli' || !defined('ABSPATH')) {
    exit(1);
}

// Model WordPress and SQL reads without opening a database connection.
define('DISABLE_WP_CRON', true);
function current_user_can($permission) { return $permission === 'manage_options'; }
function wp_get_environment_type() { return $GLOBALS['prototype_environment']; }
function wp_timezone() { return new DateTimeZone('Europe/Berlin'); }
function get_option($key, $default = false) { return $GLOBALS['prototype_options'][$key] ?? $default; }
function add_filter($hook, $callback) { $GLOBALS['prototype_filters'][$hook] = $callback; }
function add_action($hook, $callback) {}

class JObject { public function __construct($data) {} }
class JText
{
    public static function _($name) { return self::translate($name); }
    public static function translate($name) { return $name === 'VBO_MEAL_BREAKFAST' ? 'Breakfast' : $name; }
}
class VikBookingTranslator { public function translateContents(&$rows, ...$args) {} }
class TACVBO {}
class VikApplication {}

final class JFactory
{
    private $query = '';
    public static function getDbo() { return new self(); }
    public static function getSession() { return new self(); }
    public static function getApplication() { return new self(); }
    public function isClient($name) { return false; }
    public function get($key, $default = null) { return $default; }
    public function set($key, $value) {}
    public function getQuery($new) { return $this; }
    public function qn($value, $alias = null) { return is_array($value) ? $value : $value . ($alias ? " $alias" : ''); }
    public function q($value) { return "'$value'"; }
    public function select($value) { return $this; }
    public function from($value) { $this->query .= ' ' . $value; return $this; }
    public function leftJoin($value) { return $this; }
    public function where($value) { $this->query .= ' ' . $value; return $this; }
    public function setQuery($value, ...$args) { $this->query = $value instanceof self ? $value->query : $value; }
    public function execute() { return true; }
    public function getNumRows() { return 1; }
    public function loadResult()
    {
        if (strpos($this->query, 'dateformat') !== false) {
            return '%d/%m/%Y';
        }
        if (strpos($this->query, 'datesep') !== false) {
            return '/';
        }
        if (strpos($this->query, 'ivainclusa') !== false) {
            return 1;
        }
        return null;
    }

    public function loadAssoc() { return $this->loadAssocList()[0] ?? null; }
    public function loadAssocList()
    {
        preg_match('/=\s*(\d+)\s*;?$/D', $this->query, $matches);
        $id = (int) ($matches[1] ?? 0);
        $plan = ['id' => $id, 'name' => 'Testtarif', 'idiva' => 71, 'aliq' => '7.000', 'taxcap' => '0.00',
            'breakfast_included' => 0, 'meal_plans' => $id === 12 ? '["breakfast"]' : '[]'];
        if (strpos($this->query, '#__vikbooking_prices') !== false) {
            if (strpos($this->query, '#__vikbooking_dispcost') !== false) {
                $plan['id'] = [11 => 12, 21 => 22][$id] ?? 0;
            }
            return [$plan];
        }
        if (strpos($this->query, '#__vikbooking_iva') !== false) {
            $tax = [71 => '7.000', 92 => '19.000'][$id] ?? null;
            return $tax === null ? [] : [['name' => 'USt', 'aliq' => $tax, 'taxcap' => '0.00']];
        }
        if (strpos($this->query, '#__vikbooking_dispcost') !== false) {
            return [['id' => $id, 'idprice' => $id === 11 ? 12 : 22, 'idroom' => 1, 'days' => 1, 'cost' => 70]];
        }
        return [];
    }
}

final class VBOFactory
{
    public static function getPlatform() { return new self(); }
    public static function getConfig() { return new self(); }
    public function getDispatcher() { return $this; }
    public function get($key, $default = null)
    {
        return ['numberformat' => '2:.:,', 'currencyname' => 'EUR', 'noemptydecimals' => 0][$key] ?? $default;
    }
    public function getArray($key, $default = []) { return $default; }
    public function getInt($key, $default = 0) { return $default; }
    public function getBool($key, $default = false) { return $default; }
    public function set($key, $value) {}
    public function filter($event, ...$args)
    {
        if ($event === 'onLoadEinvoicingDrivers') {
            return [($GLOBALS['prototype_filters']['vikbooking_load_einvoicing_drivers'])(null)];
        }
        return [];
    }
}
