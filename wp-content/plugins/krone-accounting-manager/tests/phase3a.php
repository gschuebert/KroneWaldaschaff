<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit(1);
require_once dirname(__DIR__) . '/includes/class-accounting-draft.php';
require_once dirname(__DIR__) . '/includes/class-invoice-store.php';
require_once dirname(__DIR__) . '/includes/class-invoice-issuer.php';

if (!defined('ABSPATH')) exit(1);
if (!defined('KRONE_ACCOUNTING_ISOLATED_TEST')) define('KRONE_ACCOUNTING_ISOLATED_TEST', true);

function phase3Expect(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException($message);
}

$rule = ['version' => 'TEST-2026-1', 'valid_from' => '2026-01-01', 'currency' => 'EUR', 'room_rate' => 700, 'components' => [
    ['name' => 'Frühstück Speisen', 'unit_cents' => 700, 'rate' => 700],
    ['name' => 'Frühstück Getränke', 'unit_cents' => 300, 'rate' => 1900],
]];

$cases = [
    [900001, 'Einzelzimmer inklusive Frühstück', 7000, [[1, 7000, 1, true, 1]], []],
    [900002, 'Premium-Einzelzimmer inklusive Frühstück', 14000, [[2, 14000, 1, true, 1]], []],
    [900003, 'Doppelzimmer mit zwei Personen', 11000, [[3, 11000, 2, true, 1]], []],
    [900004, 'Mehrere Übernachtungen', 22000, [[4, 22000, 2, true, 2]], []],
    [900005, 'Mehrzimmerbuchung', 16000, [[5, 7000, 1, true, 1], [6, 9000, 2, false, 1]], []],
    [900006, 'Buchung ohne Frühstück', 7000, [[7, 7000, 1, false, 1]], []],
    [900007, 'Zusätzliche kostenpflichtige Leistung', 8200, [[8, 7000, 1, true, 1]], [['name' => 'Parkplatz', 'gross' => 1200, 'rate' => 1900, 'breakfast_overlap' => false]]],
];

$store = new Krone_Invoice_Store();
$store->ensureTables();
$issuer = new Krone_Invoice_Issuer($store);
$model = new Krone_Accounting_Draft();

foreach ($cases as [$bookingId, $name, $gross, $roomsSpec, $extras]) {
    $rooms = [];
    foreach ($roomsSpec as [$roomId, $roomGross, $guests, $included, $nights]) {
        $rooms[] = [
            'id' => (string) $roomId,
            'gross' => $roomGross,
            'guests' => $guests,
            'nights' => $nights,
            'first_date' => '2026-12-09',
            'last_date' => $nights === 2 ? '2026-12-11' : '2026-12-10',
            'breakfast' => ['included' => $included, 'status' => 'resolved', 'included_people' => $included ? $guests : 0, 'source' => 'synthetic_test'],
            'extras' => $extras,
        ];
    }
    $draft = $model->build([
        'id' => $bookingId,
        'revision' => hash('sha256', $name),
        'channel' => 'synthetic-local-test',
        'currency' => 'EUR',
        'gross' => $gross,
    ], $rooms, $rule);
    phase3Expect($draft['status'] === 'calculated', $name . ': Draft ist blockiert');

    $first = $issuer->issueDraft($draft, ['customer' => ['name' => 'Synthetischer Testkunde', 'address' => 'Lokale Testadresse']]);
    phase3Expect($first['status'] === 'issued', $name . ': Ausstellung fehlgeschlagen');

    $second = $issuer->issueDraft($draft, ['customer' => ['name' => 'Synthetischer Testkunde', 'address' => 'Lokale Testadresse']]);
    phase3Expect($second['repeated'] === true, $name . ': Wiederholung erzeugte neues Dokument');
    phase3Expect($second['document']['pdf_sha256'] === $first['document']['pdf_sha256'], $name . ': PDF-Hash änderte sich');

    $check = (new Krone_Invoice_Integrity($store))->check($first['document']);
    phase3Expect($check['result'] === 'ok', $name . ': Integrität fehlgeschlagen');

    echo $name . ' | ' . $first['document']['invoice_number'] . ' | brutto=' . number_format($gross / 100, 2, ',', '.')
        . ' | netto=' . number_format(((int) $draft['totals']['net']) / 100, 2, ',', '.')
        . ' | tax=' . number_format(((int) $draft['totals']['tax']) / 100, 2, ',', '.')
        . ' | sha=' . $first['document']['pdf_sha256'] . PHP_EOL;
}

$blocked = $model->build(['id' => 900099, 'revision' => 'blocked', 'currency' => 'EUR', 'gross' => 7000, 'adjustments' => [['kind' => 'coupon', 'cents' => 700]]], [[
    'id' => '99', 'gross' => 7000, 'guests' => 1, 'nights' => 1,
    'first_date' => '2026-12-09', 'last_date' => '2026-12-10',
    'breakfast' => ['included' => true, 'status' => 'resolved', 'included_people' => 1, 'source' => 'synthetic_test'],
]], $rule);
phase3Expect($blocked['status'] === 'blocked', 'Unbestätigter Rabatt wurde nicht blockiert');
try {
    $issuer->issueDraft($blocked);
    throw new RuntimeException('Blockierter steuerlicher Fall wurde ausgestellt');
} catch (DomainException $expected) {
    echo 'Blocked coupon | blocked as expected | ' . $expected->getMessage() . PHP_EOL;
}

echo "Phase 3a local PDF integration suite passed.\n";
