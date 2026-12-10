<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli' || defined('ABSPATH')) {
    exit(1);
}

// No WordPress bootstrap, network, database or native invoice generator.
define('ABSPATH', __DIR__);
$source = $argv[1] ?? dirname(__DIR__, 2) . '/vikbooking';
define('VBO_ADMIN_PATH', $source . '/admin');
define('VBO_SITE_PATH', $source . '/site');
define('WP_CLI', true);
require __DIR__ . '/native-runtime.php';
require VBO_SITE_PATH . '/helpers/lib.vikbooking.php';
require VBO_ADMIN_PATH . '/helpers/src/mealplan/manager.php';
require VBO_ADMIN_PATH . '/helpers/src/taxonomy/summary.php';
require VBO_ADMIN_PATH . '/helpers/conditional_rules.php';

// The test template has no conditional tokens. Bypass unrelated rule discovery.
$rules = new ReflectionClass(VikBookingHelperConditionalRules::class);
$instance = $rules->getProperty('instance');
$instance->setAccessible(true);
$instance->setValue(null, $rules->newInstanceWithoutConstructor());

function check(bool $valid, string $message): void
{
    if (!$valid) {
        throw new RuntimeException($message);
    }
}

function rejected(callable $action): void
{
    try {
        $action();
    } catch (DomainException $error) {
        return;
    }
    throw new RuntimeException('Invalid fixture was accepted.');
}

function nativeCents(string $formatted): int
{
    return (int) round((float) trim(str_replace('EUR', '', $formatted)) * 100);
}

function nativeInvoice(array $booking, array $rooms): array
{
    $template = '{invoice_grandtotal}|{invoice_totalnet}|{invoice_totaltax}|{invoice_tax_summary}|{invoice_products_descriptions}';
    $html = VikBooking::parseInvoiceTemplate($template, $booking, $rooms, 'TEST', '', '2026-12-09', '');
    [$gross, $net, $tax, $summary, $positions] = explode('|', $html, 5);
    preg_match_all('~<td>(\d+)%</td>\s*<td>([^<]+)</td>~', $summary, $rates, PREG_SET_ORDER);
    $rateTax = [];
    foreach ($rates as $rate) {
        $rateTax[(int) $rate[1] * 100] = nativeCents($rate[2]);
    }
    ksort($rateTax);
    preg_match_all('~<tr>(.*?)</tr>~s', $positions, $tableRows);
    $amounts = [];
    foreach ($tableRows[1] as $tableRow) {
        preg_match_all('~<td>(.*?)</td>~s', $tableRow, $cells);
        $grossCell = trim($cells[1][3] ?? '');
        if ($grossCell !== '' && $grossCell[0] !== '-') {
            $amounts[] = nativeCents($grossCell);
        }
    }
    return [
        'gross' => nativeCents($gross), 'net' => nativeCents($net), 'tax' => nativeCents($tax),
        'rates' => $rateTax, 'positions' => $positions, 'line_amounts' => $amounts,
    ];
}

require dirname(__DIR__) . '/krone-accounting-manager.php';
$GLOBALS['prototype_environment'] = 'local';
$hook = $GLOBALS['prototype_filters']['vikbooking_load_einvoicing_drivers'];
check($hook(null) === null, 'Prototype must be off by default');
require VBO_ADMIN_PATH . '/helpers/einvoicing/einvoicing.php';
require dirname(__DIR__) . '/includes/class-invoice-driver.php';
require dirname(__DIR__, 2) . '/krone-breakfast-manager/includes/class-adapter.php';
require __DIR__ . '/fixtures.php';
$cases = accountingFixtures();
define('KRONE_ACCOUNTING_ISOLATED_TEST', true);
define('KRONE_ACCOUNTING_TEST_FIXTURES', array_map(
    static function (array $case) { return $case['fixture']; },
    $cases
));
$GLOBALS['prototype_environment'] = 'production';
check($hook(null) === null, 'Production must not register the driver');
$outsideBooking = $cases[1]['booking'];
$outsideRooms = $cases[1]['rooms'];
(new VikBookingEInvoicingKroneAccountingPrototype())->elaborateBookingDetails($outsideBooking, $outsideRooms);
check($outsideRooms === $cases[1]['rooms'], 'Production must not transform fixtures');
$GLOBALS['prototype_environment'] = 'local';

require VBO_ADMIN_PATH . '/helpers/src/einvoicing/factory.php';
$drivers = VBOEinvoicingFactory::getInstance()->getDrivers();
check(count($drivers) === 1 && $drivers[0] instanceof VikBookingEInvoicingKroneAccountingPrototype, 'Native factory did not load the driver');
$driver = $drivers[0];
check($driver->generateEInvoice(1) === false, 'External generation must stay disabled');
$calculator = new Krone_Accounting_Breakfast_Allocation();
$results = [];
foreach ($cases as $id => $case) {
    $booking = $case['booking'];
    $rooms = $case['rooms'];
    $driver->elaborateBookingDetails($booking, $rooms);
    check($booking === $case['booking'], "$id changed operational booking data");
    $output = $rooms;
    $driver->elaborateBookingDetails($booking, $rooms);
    check($rooms === $output, "$id repeated allocation changed the invoice copy");

    $lines = [];
    foreach ($rooms as $room) {
        $lines[] = [
            'gross' => (int) round((float) ($room['cust_cost'] ?? $room['room_cost']) * 100),
            'rate' => 700, 'native_direct' => $room['cust_cost'] === null,
        ];
        foreach (json_decode($room['extracosts'], true) ?: [] as $extra) {
            $lines[] = [
                'gross' => (int) round((float) $extra['cost'] * 100),
                'rate' => $extra['idtax'] === 71 ? 700 : 1900, 'native_direct' => false,
            ];
        }
    }
    $positions = array_column($lines, 'gross');
    $expectedPositions = $case['positions'];
    sort($positions);
    sort($expectedPositions);
    check($positions === $expectedPositions, "$id unexpected invoice input positions");
    $before = $calculator->summarize($lines);
    $gross = $before['gross'] - $case['coupon'] - $case['refund'];
    // Test assumption only. Allocate the reduction proportionally to gross at each rate.
    $remaining = $gross;
    $groups = [];
    foreach ($before['rates'] as $rate => $group) {
        $part = count($groups) + 1 === count($before['rates']) ? $remaining
            : intdiv($group['gross'] * $gross + intdiv($before['gross'], 2), $before['gross']);
        $groups[] = ['gross' => $part, 'rate' => $rate];
        $remaining -= $part;
    }
    $summary = $calculator->summarize($groups);
    check([$summary['gross'], $summary['net'], $summary['tax']] === $case['expected'], "$id unexpected tax summary");
    $native = nativeInvoice($booking, $output);
    check($native['gross'] === $summary['gross'], "$id native parser changed invoice gross");
    $nativeAmounts = $native['line_amounts'];
    sort($nativeAmounts);
    check($nativeAmounts === $expectedPositions, "$id native invoice position amounts differ");
    check((strpos($native['positions'], 'Frühstück Speisen') !== false) === (count($lines) >= 3), "$id native food position");
    check((strpos($native['positions'], 'Frühstück Getränke') !== false) === (count($lines) >= 3), "$id native drink position");
    unset($native['positions']);
    $results[$id] = ['output' => $output, 'summary' => $summary, 'native' => $native];
    printf("%02d | %s | original %d | paid %d | %s | gross/net/tax %d/%d/%d | VAT %s | native parser %s\n",
        $id, $case['name'], $case['total'], $case['paid'], implode('+', array_column($lines, 'gross')),
        $summary['gross'], $summary['net'], $summary['tax'], json_encode(array_column($summary['rates'], 'tax')),
        json_encode($native));
}
check($results[1]['summary']['rates'][700]['tax'] === 438, 'Reference 7% amount');
check($results[1]['summary']['rates'][1900]['tax'] === 48, 'Reference 19% amount');
check($results[1]['summary'] === $results[6]['summary'], 'OTA tax summary differs');
check($results[1]['native']['tax'] === 487 && $results[1]['native']['rates'][700] === 439, 'Native rounding changed in the reference case');
check($results[10]['native']['tax'] !== array_sum($results[10]['native']['rates']), 'Native refund breakdown changed');
check($results[1]['output'][0]['extracosts'] === $results[6]['output'][0]['extracosts'], 'OTA invoice options differ');
check($results[5]['output'] === $cases[5]['rooms'], 'Unincluded breakfast changed invoice data');

$booking = $cases[1]['booking'];
$rooms = $cases[1]['rooms'];
$snapshot = serialize($results[1]);
$booking['days'] = 2;
rejected(static function () use ($driver, $booking, $rooms) { $driver->elaborateBookingDetails($booking, $rooms); });
check(serialize($results[1]) === $snapshot, 'Simulated original changed after revised input');
$booking = $cases[1]['booking'];
$rooms[0]['optionals'] = '88:1;';
rejected(static function () use ($driver, $booking, $rooms) { $driver->elaborateBookingDetails($booking, $rooms); });
$otaBooking = $cases[6]['booking'];
$otaRooms = $cases[6]['rooms'];
$otaRooms[0]['meals'] = null;
rejected(static function () use ($driver, $otaBooking, $otaRooms) { $driver->elaborateBookingDetails($otaBooking, $otaRooms); });
$GLOBALS['prototype_options']['krone_breakfast_rate_1_12'] = ['included' => false, 'status' => 'resolved', 'error' => null];
$rooms = $cases[1]['rooms'];
$driver->elaborateBookingDetails($booking, $rooms);
check($rooms === $cases[1]['rooms'], 'A stored shared breakfast decision must take priority over the current rate');
unset($GLOBALS['prototype_options']['krone_breakfast_rate_1_12']);
$rooms = $cases[4]['rooms'];
$rooms[1]['id'] = $rooms[0]['id'];
$booking = $cases[4]['booking'];
$input = $rooms;
rejected(static function () use ($driver, &$booking, &$rooms) { $driver->elaborateBookingDetails($booking, $rooms); });
check($rooms === $input, 'Failure partially mutated the room list');
rejected(static function () use ($calculator, $cases) {
    $calculator->room(1000, 700, 1, 1, true, $cases[1]['fixture']['components']);
});
echo "12 synthetic scenarios and safety checks passed. Native HTML parser executed. No PDF generator called.\n";

require dirname(__DIR__) . '/includes/class-accounting-draft.php';
$reference = $cases[1];
$details = (new Krone_Accounting_Breakfast_Provider())->resolve($reference['booking'], $reference['rooms'][0]);
$draft = (new Krone_Accounting_Draft())->build(['currency' => 'EUR', 'gross' => 7000], [[
    'id' => 100, 'gross' => 7000, 'guests' => 1, 'nights' => 1,
    'first_date' => '2026-12-09', 'last_date' => '2026-12-10', 'breakfast' => $details,
]], ['version' => 'HTML-test', 'valid_from' => '2026-01-01', 'room_rate' => 700, 'components' => $reference['fixture']['components']]);
$totals = $draft['totals'];
$invoice = ['number' => 'TEST', 'for_date' => 1796900000, 'rawcont' => [
    'rows' => array_map(static function (array $position): array {
        return ['service' => $position['name'], 'net' => $position['net'] / 100, 'tax' => $position['tax'] / 100, 'tot' => $position['gross'] / 100];
    }, $draft['positions']),
    'totalnet' => $totals['net'] / 100, 'totaltax' => $totals['tax'] / 100, 'totaltot' => $totals['gross'] / 100,
]];
$customer = ['first_name' => 'Test', 'last_name' => 'Kunde', 'email' => ''];
[$template] = VikBooking::loadCustomInvoiceTmpl($invoice, $customer);
$manualHtml = VikBooking::parseCustomInvoiceTemplate($template, $invoice, $customer);
foreach (['EUR 60.00', 'EUR 7.00', 'EUR 3.00', 'EUR 65.14', 'EUR 4.86', 'EUR 70.00'] as $amount) {
    check(strpos($manualHtml, $amount) !== false, "Native manual invoice HTML omitted $amount");
}
echo "Native manual invoice HTML kept the precomputed central amounts. No document stored.\n";
