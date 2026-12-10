<?php

if (PHP_SAPI !== 'cli' || $argc !== 2) {
    exit(1);
}

define('ABSPATH', __DIR__);

class JObject { public function __construct($data) {} }
class JText
{
    public static function _($key) { return self::translate($key); }
    public static function translate($key) { return ucfirst(strtolower(substr($key, strlen('VBO_MEAL_')))); }
}
class VBOFactory
{
    public static function getConfig() { return new self(); }
    public function getArray($key, $default) { return $default; }
    public function set($key, $value) {}
}
class VikBooking
{
    public static function isSite() { return false; }
    public static function getPriceInfo($id)
    {
        return [
            41 => ['meal_plans' => '["breakfast"]', 'breakfast_included' => 0],
            42 => ['meal_plans' => '["lunch"]', 'breakfast_included' => 0],
            43 => ['meal_plans' => null, 'breakfast_included' => 1],
        ][$id] ?? [];
    }
}
class JFactory
{
    private $query;
    public static function getDbo() { return new self(); }
    public function setQuery($query, $offset, $limit) { $this->query = $query; }
    public function loadAssoc()
    {
        preg_match('/=([0-9]+)$/', trim(str_replace(' ', '', $this->query)), $matches);
        $id = (int) ($matches[1] ?? 0);
        return VikBooking::getPriceInfo($id) ? ['name' => 'Synthetischer Tarif', 'id' => $id] : [];
    }
}

require $argv[1];
require dirname(__DIR__) . '/includes/class-breakfast-recognition.php';

$recognition = new Krone_Breakfast_Recognition();
$tz = new DateTimeZone('Europe/Berlin');
$direct = ['idtar' => 41, 'adults' => 1];
$ota = [
    'idorderota' => 'test', 'channel' => 'booking.com', 'roomsnum' => 1, 'adults' => 1,
    'custdata' => 'meal_plan: Breakfast is included in the room rate.',
];

$actual = [
    $recognition->resolve($direct, [], $tz)['included'],
    $recognition->resolve(['idtar' => 42], [], $tz)['included'],
    $recognition->resolve(['idtar' => 43], [], $tz)['included'],
    $recognition->resolve($ota, [], $tz)['source'],
    $recognition->resolve($ota + ['meals' => '["lunch"]'], [], $tz)['status'],
    $recognition->resolve(array_replace($ota, ['roomsnum' => 2]), [], $tz)['included'],
];
$expected = [true, false, true, 'ota_booking_fallback', 'conflict', null];
if ($actual !== $expected) {
    fwrite(STDERR, 'Unexpected native meal results: ' . json_encode($actual) . PHP_EOL);
    exit(1);
}
echo "Native VBOMealplanManager: 6 assertions passed.\n";
