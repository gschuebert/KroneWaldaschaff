<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli' || !defined('ABSPATH')) {
    exit(1);
}

if (!defined('KRONE_ACCOUNTING_ISOLATED_TEST')) {
    define('KRONE_ACCOUNTING_ISOLATED_TEST', true);
}
if (!defined('KRONE_ACCOUNTING_TEST_NUMBER_PREFIX')) {
    define('KRONE_ACCOUNTING_TEST_NUMBER_PREFIX', 'TST-3B1F');
}

require_once dirname(__DIR__) . '/includes/class-accounting-draft.php';
require_once dirname(__DIR__) . '/includes/class-invoice-store.php';
require_once dirname(__DIR__) . '/includes/class-invoice-issuer.php';

function phase3b1Expect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function phase3b1PdfText(string $pdf): string
{
    preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $matches);
    $text = '';
    foreach ($matches[1] as $stream) {
        $decoded = @gzuncompress($stream);
        $text .= $decoded === false ? $stream : $decoded;
    }

    return $text;
}

function phase3b1Money(int $cents): string
{
    $whole = number_format(intdiv($cents, 100), 0, ',', '.');
    $fraction = str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    return $whole . ',' . $fraction . ' EUR';
}

function phase3b1Room(string $id, string $name, int $gross, int $guests, int $nights, bool $breakfast, array $extras = []): array
{
    $start = new DateTimeImmutable('2026-12-09');
    $end = $start->modify('+' . $nights . ' days');

    return [
        'id' => $id,
        'room_id' => (int) $id,
        'room_name' => $name,
        'gross' => $gross,
        'guests' => $guests,
        'nights' => $nights,
        'first_date' => $start->format('Y-m-d'),
        'last_date' => $end->format('Y-m-d'),
        'breakfast' => [
            'included' => $breakfast,
            'status' => 'resolved',
            'included_people' => $breakfast ? $guests : 0,
            'source' => 'synthetic_test',
        ],
        'extras' => $extras,
    ];
}

$rule = [
    'version' => 'TEST-2026-1',
    'valid_from' => '2026-01-01',
    'currency' => 'EUR',
    'room_rate' => 700,
    'components' => [
        ['name' => 'Frühstück Speisen', 'unit_cents' => 700, 'rate' => 700],
        ['name' => 'Frühstück Getränke', 'unit_cents' => 300, 'rate' => 1900],
    ],
];

$cases = [
    [
        930011,
        'Einzelzimmer',
        [phase3b1Room('930011-1', 'Einzelzimmer', 7000, 1, 1, true)],
        ['name' => 'Synthetische Privatperson', 'address' => 'Teststraße 1', 'zip' => '63857', 'city' => 'Waldaschaff', 'country' => 'Deutschland'],
    ],
    [
        930012,
        'Premium-Einzelzimmer',
        [phase3b1Room('930012-1', 'Premium-Einzelzimmer', 14000, 1, 1, true)],
        ['name' => 'Synthetischer Premiumgast', 'address' => 'Teststraße 2', 'zip' => '63857', 'city' => 'Waldaschaff', 'country' => 'Deutschland'],
    ],
    [
        930013,
        'Doppelzimmer mit zwei Personen',
        [phase3b1Room('930013-1', 'Doppelzimmer', 11000, 2, 1, true)],
        ['name' => 'Synthetische Doppelbelegung', 'address' => 'Teststraße 3', 'zip' => '63857', 'city' => 'Waldaschaff', 'country' => 'Deutschland'],
    ],
    [
        930014,
        'Mehrere Übernachtungen',
        [phase3b1Room('930014-1', 'Einzelzimmer', 22000, 2, 2, true)],
        ['name' => 'Synthetischer Mehrnachtgast', 'address' => 'Teststraße 4', 'zip' => '63857', 'city' => 'Waldaschaff', 'country' => 'Deutschland'],
    ],
    [
        930015,
        'Mehrzimmerbuchung',
        [
            phase3b1Room('930015-1', 'Einzelzimmer', 7000, 1, 1, true),
            phase3b1Room('930015-2', 'Doppelzimmer', 9000, 2, 1, false),
        ],
        ['name' => 'Synthetischer Mehrzimmergast', 'address' => 'Teststraße 5', 'zip' => '63857', 'city' => 'Waldaschaff', 'country' => 'Deutschland'],
    ],
    [
        930016,
        'Privatkunde',
        [phase3b1Room('930016-1', 'Einzelzimmer', 7000, 1, 1, true)],
        ['name' => 'Max Mustermann (synthetisch)', 'address' => 'Musterweg 6', 'zip' => '63857', 'city' => 'Waldaschaff', 'country' => 'Deutschland'],
    ],
    [
        930017,
        'Firmenkunde',
        [phase3b1Room('930017-1', 'Premium-Einzelzimmer', 14000, 1, 1, true)],
        ['company' => 'SYNTHETIC Testgesellschaft', 'name' => 'Testkontakt', 'address' => 'Beispielallee 7', 'zip' => '63857', 'city' => 'Waldaschaff', 'country' => 'Deutschland', 'vat_number' => 'TEST-NICHT-GUELTIG'],
    ],
    [
        930018,
        'Zusätzliche kostenpflichtige Leistung',
        [phase3b1Room('930018-1', 'Einzelzimmer', 7000, 1, 1, true, [
            ['name' => 'Parkplatz (synthetisch)', 'gross' => 1200, 'rate' => 1900, 'breakfast_overlap' => false],
        ])],
        ['name' => 'Synthetischer Gast mit Zusatzleistung', 'address' => 'Teststraße 8', 'zip' => '63857', 'city' => 'Waldaschaff', 'country' => 'Deutschland'],
    ],
    [
        930019,
        'Mehrseitige Rechnung',
        array_map(
            static function (int $index): array {
                return phase3b1Room('930019-' . $index, 'Testzimmer ' . $index, 7000, 1, 1, true);
            },
            range(1, 16)
        ),
        ['name' => 'Synthetischer Mehrseiten-Test', 'address' => 'Teststraße 9', 'zip' => '63857', 'city' => 'Waldaschaff', 'country' => 'Deutschland'],
    ],
    [
        930020,
        'Buchung ohne inkludiertes Frühstück',
        [phase3b1Room('930020-1', 'Einzelzimmer', 7000, 1, 1, false)],
        ['name' => 'Synthetischer Gast ohne Frühstück', 'address' => 'Teststraße 10', 'zip' => '63857', 'city' => 'Waldaschaff', 'country' => 'Deutschland'],
    ],
];

$store = new Krone_Invoice_Store();
$store->ensureTables();
$issuer = new Krone_Invoice_Issuer($store);
$model = new Krone_Accounting_Draft();
$integrity = new Krone_Invoice_Integrity($store);
$archiveRoot = $integrity->archiveRoot();

foreach ($cases as [$bookingId, $label, $rooms, $customer]) {
    $gross = array_sum(array_column($rooms, 'gross'));
    foreach ($rooms as $room) {
        foreach ($room['extras'] as $extra) {
            $gross += (int) $extra['gross'];
        }
    }

    $draft = $model->build([
        'id' => $bookingId,
        'revision' => hash('sha256', $label),
        'channel' => 'synthetic-local-test',
        'currency' => 'EUR',
        'gross' => $gross,
    ], $rooms, $rule);
    phase3b1Expect($draft['status'] === 'calculated', $label . ': zentrale Abrechnung ist blockiert.');

    $meta = ['customer' => $customer];
    $first = $issuer->issueDraft($draft, $meta);
    phase3b1Expect($first['status'] === 'issued', $label . ': Rechnung wurde nicht ausgestellt.');
    phase3b1Expect((int) $first['document']['original_gross_cents'] === (int) $draft['totals']['gross'], $label . ': Brutto weicht vom zentralen Modell ab.');
    phase3b1Expect((int) $first['document']['net_cents'] === (int) $draft['totals']['net'], $label . ': Netto weicht vom zentralen Modell ab.');
    phase3b1Expect((int) $first['document']['tax_cents'] === (int) $draft['totals']['tax'], $label . ': Steuer weicht vom zentralen Modell ab.');

    $snapshot = json_decode((string) $first['document']['draft_snapshot'], true);
    phase3b1Expect(($snapshot['invoice_design']['version'] ?? '') === 'krone-native-v1.0', $label . ': Designversion fehlt im Beleg-Snapshot.');
    phase3b1Expect(($snapshot['invoice_design']['source_template_sha256'] ?? '') !== '', $label . ': Vorlagenhash fehlt im Beleg-Snapshot.');

    $pdfPath = $archiveRoot . '/' . $first['document']['pdf_relative_path'];
    $pdf = file_get_contents($pdfPath);
    phase3b1Expect(is_string($pdf) && strpos($pdf, '%PDF-') === 0, $label . ': PDF ist nicht lesbar.');
    phase3b1Expect(preg_match_all('/\/Subtype\s*\/Image\b/', $pdf) > 0, $label . ': originales Logo fehlt im PDF.');
    $pdfText = phase3b1PdfText($pdf);
    phase3b1Expect(strpos($pdfText, phase3b1Money((int) $draft['totals']['gross'])) !== false, $label . ': PDF-Brutto weicht vom zentralen Modell ab.');
    phase3b1Expect(strpos($pdfText, phase3b1Money((int) $draft['totals']['net'])) !== false, $label . ': PDF-Netto weicht vom zentralen Modell ab.');
    phase3b1Expect(strpos($pdfText, phase3b1Money((int) $draft['totals']['tax'])) !== false, $label . ': PDF-Steuer weicht vom zentralen Modell ab.');
    phase3b1Expect(strpos($pdfText, 'TEST-2026-1') === false && strpos($pdfText, 'Regelversion') === false, $label . ': interne Steuerdiagnose steht auf der Kundenrechnung.');
    $pages = preg_match_all('/\/Type\s*\/Page\b/', $pdf);
    if ($bookingId === 930019) {
        phase3b1Expect($pages > 1, 'Mehrseitentest: PDF hat nur eine Seite.');
        phase3b1Expect(substr_count($pdfText, 'Leistung') >= 2, 'Mehrseitentest: Positionskopf wird nicht auf Folgeseiten wiederholt.');
    }

    $check = $integrity->check($first['document']);
    phase3b1Expect(($check['result'] ?? '') === 'ok', $label . ': Integritätsprüfung fehlgeschlagen.');

    $second = $issuer->issueDraft($draft, $meta);
    phase3b1Expect(($second['repeated'] ?? false) === true, $label . ': Wiederholung erzeugte eine neue Rechnung.');
    phase3b1Expect($second['document']['pdf_sha256'] === $first['document']['pdf_sha256'], $label . ': PDF-Hash änderte sich bei Wiederholung.');

    echo implode('|', [
        $label,
        $first['document']['invoice_number'],
        (string) $draft['totals']['gross'],
        (string) $draft['totals']['net'],
        (string) $draft['totals']['tax'],
        (string) $pages,
        $first['document']['pdf_sha256'],
    ]) . PHP_EOL;
}

echo "Phase 3b.1 local PDF suite passed.\n";
