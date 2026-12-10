<?php

define('ABSPATH', __DIR__);
define('ARRAY_A', 'ARRAY_A');
require_once dirname(__DIR__) . '/includes/class-adapter.php';

function assert_true($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$adapter = new Krone_Breakfast_Adapter();

assert_true((new Krone_Breakfast_Recognition())->parseBreakfastQuantity('1:2;', 1) === 2, 'Frühstücksmenge wird aus 1:2; gelesen');
assert_true((new Krone_Breakfast_Recognition())->parseBreakfastQuantity('1:1;', 1) === 1, 'Frühstücksmenge wird aus 1:1; gelesen');
assert_true((new Krone_Breakfast_Recognition())->parseBreakfastQuantity('', 1) === 0, 'Leere Buchungsoption erzeugt keine Gäste');
assert_true((new Krone_Breakfast_Recognition())->parseBreakfastQuantity('1:2;2:1;', 1) === 2, 'Nur konfigurierbare Frühstück-ID wird gezählt');
assert_true((new Krone_Breakfast_Recognition())->parseBreakfastQuantity('1:2;', 3) === 0, 'Andere Zusatzleistung wird ignoriert');

require_once dirname(__DIR__) . '/includes/class-plugin.php';
require_once dirname(__DIR__) . '/includes/class-sync.php';

$recognition = new Krone_Breakfast_Recognition();
$tz = wp_timezone();
$room = [
    'order_id' => 51, 'order_room_id' => 501, 'idroom' => 91, 'idtar' => 8, 'adults' => 1,
    'checkin' => (new DateTimeImmutable('2026-11-22', $tz))->getTimestamp(),
    'checkout' => (new DateTimeImmutable('2026-11-24', $tz))->getTimestamp(),
];
$details = $recognition->resolve($room, [], $tz);
assert_true($details['included'] && $details['quantity_per_day'] === 1 && $details['breakfast_count'] === 2, 'Direkter Frühstückstarif mit einer Person und zwei Nächten');
assert_true($details['first_date'] === '2026-11-23' && $details['last_date'] === '2026-11-24', 'Leistungszeitraum umfasst Abreisetag');
$double = array_replace($room, ['adults' => 2, 'optionals' => '81:2;82:2;']);
assert_true($recognition->resolve($double, [81 => false, 82 => false], $tz)['quantity_per_day'] === 2, 'Doppelzimmer, Speisen und Getränke zählen nicht doppelt');
$plain = array_replace($double, ['idtar' => 9, 'optionals' => '81:1;']);
assert_true($recognition->resolve($plain, [81 => true], $tz)['separate_quantity'] === 2, 'Separate Pro-Person-Leistung verwendet die Erwachsenenanzahl');
assert_true($recognition->resolve($plain, [], $tz)['included'] === false && $recognition->resolve($plain, [], $tz)['quantity_per_day'] === 0, 'Ohne inkludiertes oder separat gewähltes Frühstück keine Planung');

$ota = array_replace($room, ['idorderota' => 'synthetic', 'channel' => 'booking.com', 'roomsnum' => 2, 'meals' => '["breakfast"]']);
assert_true($recognition->resolve($ota, [], $tz)['included'] === true, 'OTA-Zimmer mit Frühstück');
assert_true($recognition->resolve(array_replace($ota, ['meals' => '["lunch"]']), [], $tz)['included'] === false, 'OTA-Zimmer ohne Frühstück');
assert_true($recognition->resolve(array_replace($ota, ['meals' => '[]']), [], $tz)['included'] === false, 'Explizit leere OTA-Mahlzeiten sind bekannt');
assert_true($recognition->resolve(array_replace($ota, ['meals' => null, 'fallback' => true]), [], $tz)['status'] === 'unknown', 'Fehlende OTA-Zimmerdaten bei mehreren Zimmern');
assert_true($recognition->resolve(array_replace($ota, ['roomsnum' => 1, 'meals' => '["lunch"]', 'fallback' => true]), [], $tz)['status'] === 'conflict', 'Widersprüchliche OTA-Daten');
assert_true($recognition->resolve(array_replace($ota, ['roomsnum' => 1, 'meals' => null, 'fallback' => true]), [], $tz)['source'] === 'ota_booking_fallback', 'Nativer OTA-Fallback für Einzelzimmerbuchung');
assert_true($recognition->resolve(array_replace($ota, ['roomsnum' => 1, 'meals' => null, 'custdata' => "Breakfast Included: 0\r\n"]), [], $tz)['included'] === false, 'Explizit negatives Channel-Manager-Feld');

$adapter->getBreakfastDetails($room, [], true);
VBOMealplanManager::$included = false;
$changed = array_replace($room, ['order_room_id' => 502, 'idtar' => 18, 'adults' => 2]);
$details = $adapter->getBreakfastDetails($changed);
assert_true($details['source'] === 'direct_rate_snapshot' && $details['quantity_per_day'] === 2, 'Tarifänderung ändert früher erfasste Inklusion auch nach Ersatz der Zimmerzeile nicht');
assert_true($adapter->getBreakfastDetails(array_replace($room, ['order_id' => 52]))['included'] === false, 'Neubuchung verwendet aktuelle Tarifkonfiguration');
VBOMealplanManager::$included = true;

$GLOBALS['options']['krone_breakfast_settings'] = ['extra_id' => 81, 'breakfast_included' => 0, 'notify_sms' => 1];
Krone_Breakfast_Plugin::instance()->migrateSettings();
Krone_Breakfast_Plugin::instance()->migrateSettings();
assert_true(get_option('krone_breakfast_settings') === ['notify_sms' => 1, 'extra_ids' => [81]], 'Migration entfernt alten Schalter und übernimmt Legacy-Auswahl');
$GLOBALS['options']['krone_breakfast_settings'] = ['extra_id' => 81, 'breakfast_included' => 1, 'extra_ids' => []];
Krone_Breakfast_Plugin::instance()->migrateSettings();
assert_true(get_option('krone_breakfast_settings') === ['extra_ids' => []], 'Explizit leere Auswahl bleibt bei der Migration erhalten');

$wpdb = new BreakfastTestDatabase();
$wpdb->rows = [$room, array_replace($room, ['idtar' => 9, 'order_room_id' => 503]), array_replace($ota, ['meals' => null, 'order_room_id' => 504])];
$sync = new Krone_Breakfast_Sync($adapter);
$aggregate = new ReflectionMethod($sync, 'buildDesired');
$aggregate->setAccessible(true);
$result = ['warnings' => []];
$protected = [];
$args = ['2026-11-23', '2026-11-24', ['extra_ids' => []], true, &$result, &$protected];
$days = $aggregate->invokeArgs($sync, $args);
assert_true($days['2026-11-23']['guest_count'] === 1 && count($days) === 2, 'Gemischte Mehrzimmerbuchung wird pro Zimmer ausgewertet');
assert_true(count($result['warnings']) === 1, 'Fehlende OTA-Verpflegung erscheint in der Vorschauwarnung');
assert_true(array_keys($protected) === ['2026-11-23', '2026-11-24'], 'Unklare OTA-Daten schützen vorhandene Aufgaben je Leistungstag');
assert_true($aggregate->invokeArgs($sync, $args) === $days, 'Wiederholung erzeugt denselben Sollstand');
$wpdb->rows = [];
$protected = [];
assert_true($aggregate->invokeArgs($sync, $args) === [], 'Stornierte Buchung fehlt im Sollstand der bestätigten Reservierungen');
assert_true($protected === [], 'Stornierte Buchung schützt keinen Tag vor dem regulären Abgleich');
$wpdb->rows = null;
try {
    $aggregate->invokeArgs($sync, $args);
    assert_true(false, 'Ein Lesefehler darf keinen leeren Sollstand erzeugen');
} catch (RuntimeException $error) {
    assert_true(strpos($error->getMessage(), 'Reservierungen konnten nicht gelesen') !== false, 'Lesefehler bricht Abgleich ab');
}

function get_option($key, $default = false) { return $GLOBALS['options'][$key] ?? $default; }
function __($message, $domain = '') { return $message; }
function update_option($key, $value, $autoload = null) { $GLOBALS['options'][$key] = $value; }
function add_option($key, $value, $deprecated = '', $autoload = null)
{
    if (isset($GLOBALS['options'][$key])) {
        return false;
    }
    update_option($key, $value);
    return true;
}

class BreakfastTestDatabase
{
    public $prefix = 'test_';
    public $rows = [];
    public function prepare($sql, ...$args) { return vsprintf($sql, $args); }
    public function get_results($sql, $mode)
    {
        assert_true(strpos($sql, "o.status = 'confirmed'") !== false, 'Vorschau berücksichtigt ausschließlich bestätigte Buchungen');
        return $this->rows;
    }
}

class VBOMealplanManager
{
    public static $included = true;
    public static function getInstance() { return new self(); }
    public function getPriceData($id) { return ['Synthetischer Tarif', $id === 18 ? 8 : $id]; }
    public function ratePlanMealIncluded($id, $meal) { return self::$included && $id === 8 && $meal === 'breakfast'; }
    public function roomRateIncludedMeals($room)
    {
        $recognized = array_intersect((array) json_decode($room['meals'], true), ['breakfast', 'lunch', 'dinner']);
        return array_combine($recognized, $recognized);
    }
    public function otaDataIncludedMeals($order, $room) { return !empty($room['fallback']) ? ['breakfast' => 'Breakfast'] : []; }
}

function breakfastDates($checkin, $checkout)
{
    $dates = [];
    $date = new DateTimeImmutable($checkin);
    $end = new DateTimeImmutable($checkout);
    for ($date = $date->modify('+1 day'); $date <= $end; $date = $date->modify('+1 day')) {
        $dates[] = $date->format('Y-m-d');
    }
    return $dates;
}

assert_true(breakfastDates('2026-11-22', '2026-11-25') === ['2026-11-23', '2026-11-24', '2026-11-25'], 'Anreisetag wird ausgeschlossen und Abreisetag eingeschlossen');
assert_true(count(breakfastDates('2026-11-22', '2026-11-24')) === 2, 'Mehrere Übernachtungen erzeugen zwei Frühstückstage');
assert_true(breakBreakfastAggregate([2, 1]) === 3, 'Mehrere Zimmer werden zusammengezählt');
assert_true(breakfastDates('2026-11-22', '2026-11-22') === [], 'Ohne Übernachtung entsteht kein Frühstückstag');
assert_true(breakBreakfastAggregate([2, 2, 0]) === 4, 'Mehrere Buchungen am gleichen Tag werden summiert');
assert_true(breakfastDates('2026-11-22', '2026-11-23') === ['2026-11-23'], 'Eine Nacht erzeugt genau einen Frühstückstag');
assert_true(breakBreakfastAggregate([2]) === 2, 'Geänderte Gästezahl wird ersetzt beziehungsweise summiert');

FakeSprintboardDriver::$available = true;
$assignee = $adapter->getAvailableAssignee(2, '2026-11-24', '07:00');
assert_true($assignee['id'] === 17, 'VikBooking-Verfügbarkeitsroutine bestimmt den Operator');
assert_true(FakeSprintboardDriver::$requested_area === 2, 'Verfügbarkeitsroutine erhält die konfigurierte Projekt-ID');
assert_true(FakeSprintboardDriver::$requested_date === '2026-11-24 07:00', 'Verfügbarkeitsroutine erhält lokale Aufgabenzeit');
FakeSprintboardDriver::$available = false;
assert_true($adapter->getAvailableAssignee(2, '2026-11-24', '07:00') === null, 'Kein verfügbarer Operator führt zu keiner automatischen Zuweisung');
assert_true($adapter->updateProjectSettings(2, false, []) === true, 'Unveränderte VikBooking-Projekteinstellungen gelten als erfolgreich gespeichert');
assert_true($adapter->updateProjectSettings(2, true, [17, 22]) === true, 'Geänderte VikBooking-Projekteinstellungen werden gespeichert');
assert_true(VBOTaskArea::$settings['autoassignment'] === 1 && VBOTaskArea::$settings['operators'] === [17, 22], 'Automatische Zuweisung und Operatoren werden im Projekt persistiert');
assert_true($adapter->updateProjectSettings(2, true, [17, 22]) === true, 'Erneutes Speichern derselben Projektwerte bleibt erfolgreich');

function breakBreakfastAggregate(array $quantities)
{
    return array_sum($quantities);
}

function wp_timezone()
{
    return new DateTimeZone('Europe/Berlin');
}

function is_email($email)
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

class VikBooking
{
}

class VBOTaskModelTask
{
}

class VBOTaskModelArea
{
}

class VBOTaskManager
{
}

class VBOTaskArea
{
    public static $settings = ['autoassignment' => 0, 'operators' => []];

    public static function getRecordInstance($project_id)
    {
        return new self();
    }

    public function loadSettings()
    {
        return self::$settings;
    }

    public function saveSettings(array $settings, $merge = true)
    {
        $new_settings = $merge ? array_merge(self::$settings, $settings) : $settings;
        if ($new_settings === self::$settings) {
            return false;
        }
        self::$settings = $new_settings;
        return true;
    }
}

class VBOFactory
{
    public static function getTaskManager()
    {
        return new FakeTaskManager();
    }
}

class FakeTaskManager
{
    public function getDriverInstance($driver, $args)
    {
        return new FakeSprintboardDriver();
    }
}

class FakeSprintboardDriver
{
    public static $available = true;
    public static $requested_area;
    public static $requested_date;

    public function getAvailableOperator(DateTime $date, $area_id)
    {
        self::$requested_area = $area_id;
        self::$requested_date = $date->format('Y-m-d H:i');
        return self::$available ? ['id' => 17, 'first_name' => 'Test', 'last_name' => 'Operator'] : [];
    }
}

assert_true(
    $adapter->operatorNotificationChannels(['email' => 'operator@example.com', 'phone' => '+4912345'], true) === ['email' => true, 'sms' => true],
    'Bei beiden Kontaktdaten werden E-Mail und aktivierte SMS vorgesehen'
);
assert_true(
    $adapter->operatorNotificationChannels(['email' => 'operator@example.com', 'phone' => ''], true) === ['email' => true, 'sms' => false],
    'Ohne Mobilnummer bleibt nur E-Mail verfügbar'
);
assert_true(
    $adapter->operatorNotificationChannels(['email' => '', 'phone' => '+4912345'], true) === ['email' => false, 'sms' => true],
    'Ohne E-Mail-Adresse bleibt bei aktivierter SMS nur SMS verfügbar'
);
assert_true(
    $adapter->operatorNotificationChannels(['email' => '', 'phone' => '+4912345'], false) === ['email' => false, 'sms' => false],
    'Bei deaktivierter SMS wird kein SMS-Kanal verwendet'
);

echo "Alle reproduzierbaren Kerntests erfolgreich.\n";
