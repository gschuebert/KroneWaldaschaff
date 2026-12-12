<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli' || defined('ABSPATH')) {
    exit(1);
}

require dirname(__DIR__) . '/includes/class-invoice-correction.php';

function phase3b6Expect(bool $condition, string $test): void
{
    if (!$condition) {
        throw new RuntimeException($test);
    }
    echo "OK {$test}\n";
}

function phase3b6Reject(callable $preview, string $expected): void
{
    try {
        $preview();
    } catch (DomainException $error) {
        phase3b6Expect(strpos($error->getMessage(), $expected) !== false, $expected);
        return;
    }
    throw new RuntimeException('Expected rejection: ' . $expected);
}

$service = new Krone_Invoice_Correction();
$document = [
    'invoice_number' => 'TST-3B6-00000001', 'currency' => 'EUR', 'rule_version' => 'historisch-1',
    'status' => 'issued', 'document_type' => 'invoice', 'original_document_id' => null,
    'net_cents' => 13000, 'tax_cents' => 1270, 'original_gross_cents' => 14270,
    'positions_snapshot' => json_encode([
        ['name' => 'Übernachtung', 'rate' => 700, 'net' => 10000, 'tax' => 700, 'gross' => 10700],
        ['name' => 'Frühstück', 'rate' => 1900, 'net' => 2001, 'tax' => 379, 'gross' => 2380],
        ['name' => 'Zusatzleistung', 'rate' => 1900, 'net' => 999, 'tax' => 191, 'gross' => 1190],
    ], JSON_THROW_ON_ERROR),
    'tax_snapshot' => json_encode([
        700 => ['net' => 10000, 'tax' => 700, 'gross' => 10700],
        1900 => ['net' => 3000, 'tax' => 570, 'gross' => 3570],
    ], JSON_THROW_ON_ERROR),
];

$before = serialize($document);
$mixed = $service->previewCancellation($document, [], 'Synthetische Prüfung');
phase3b6Expect($mixed['status'] === 'blocked' && $mixed['totals'] === ['net' => -13000, 'tax' => -1270, 'gross' => -14270]
    && $mixed['remaining'] === ['net' => 0, 'tax' => 0, 'gross' => 0], 'Gemischte Sätze und Restsaldo in gesperrter Vorschau');
phase3b6Expect($mixed['positions'][1]['tax'] === -379 && $mixed['positions'][2]['tax'] === -191
    && $mixed['taxes'][1900]['tax'] === -570 && $mixed['rule_version'] === 'historisch-1', 'Gespeicherte Centverteilung und Regelversion');
phase3b6Expect(serialize($document) === $before, 'Unverändertes Original');

foreach ([700, 1900] as $rate) {
    $tax = $rate === 700 ? 700 : 1900;
    $group = ['net' => 10000, 'tax' => $tax, 'gross' => 10000 + $tax];
    $single = array_replace($document, [
        'net_cents' => $group['net'], 'tax_cents' => $group['tax'], 'original_gross_cents' => $group['gross'],
        'positions_snapshot' => json_encode([['name' => 'Leistung', 'rate' => $rate] + $group], JSON_THROW_ON_ERROR),
        'tax_snapshot' => json_encode([$rate => $group], JSON_THROW_ON_ERROR),
    ]);
    $preview = $service->previewCancellation($single, [], 'Synthetisch');
    phase3b6Expect($preview['taxes'][$rate]['tax'] === -$tax && $preview['totals']['gross'] === -$group['gross'],
        'Exakte Vorschau für ' . ($rate / 100) . ' Prozent');
}

phase3b6Reject(static function () use ($service, $document) {
    return $service->previewCancellation($document, [['id' => 100, 'document_type' => 'cancellation']], 'Wiederholung');
}, 'bereits Folgebelege');
phase3b6Reject(static function () use ($service, $document) {
    return $service->previewCancellation($document, [], '');
}, 'Korrekturgrund');
phase3b6Reject(static function () use ($service, $document) {
    return $service->previewCancellation(array_replace($document, ['net_cents' => 12000]), [], 'Widerspruch');
}, 'Belegsummen');
phase3b6Reject(static function () use ($service, $document) {
    return $service->previewCancellation(array_replace($document, ['invoice_number' => 'REG-1', 'pdf_relative_path' => null]), [], 'Falscher Bereich');
}, 'Test-Originalrechnung');
