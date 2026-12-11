<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli' || !defined('ABSPATH') || wp_get_environment_type() !== 'local'
    || !defined('DISABLE_WP_CRON') || DISABLE_WP_CRON !== true
    || !defined('KRONE_ACCOUNTING_ISOLATED_TEST') || KRONE_ACCOUNTING_ISOLATED_TEST !== true
    || !preg_match('/^TST-[A-Z0-9._-]+$/D', KRONE_ACCOUNTING_TEST_NUMBER_PREFIX)) {
    throw new RuntimeException('Recovery tests require the isolated local CLI and a TST prefix.');
}

require_once dirname(__DIR__) . '/includes/class-accounting-draft.php';
require_once dirname(__DIR__) . '/includes/class-invoice-issuer.php';

function recoveryAssert(bool $condition, string $reason): void
{
    if (!$condition) {
        throw new RuntimeException($reason);
    }
}

global $wpdb;
$store = new Krone_Invoice_Store();
$store->ensureTables();
$prefix = KRONE_ACCOUNTING_TEST_NUMBER_PREFIX;
$counterTable = $wpdb->prefix . 'krone_invoice_number_counter';
$documents = $wpdb->prefix . 'krone_invoice_documents';
$readCounter = static fn() => $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$counterTable} WHERE invoice_prefix=%s",
    $prefix
), ARRAY_A);
$baseline = $readCounter();
$originals = static fn() => $wpdb->get_results(
    "SELECT * FROM {$documents} WHERE status='issued' ORDER BY id",
    ARRAY_A
);
$issuedBefore = $originals();
$bookingId = max(
    (int) $wpdb->get_var("SELECT MAX(booking_id) FROM {$documents}"),
    (int) $wpdb->get_var("SELECT MAX(id) FROM {$wpdb->prefix}vikbooking_orders")
) + random_int(100, 100000);

$rule = [
    'version' => 'TEST-2026-1', 'valid_from' => '2026-01-01', 'currency' => 'EUR', 'room_rate' => 700,
    'components' => [
        ['name' => 'Food', 'unit_cents' => 700, 'rate' => 700],
        ['name' => 'Drinks', 'unit_cents' => 300, 'rate' => 1900],
    ],
];
$room = [
    'id' => '98', 'gross' => 7000, 'guests' => 1, 'nights' => 1,
    'first_date' => '2026-12-09', 'last_date' => '2026-12-10',
    'breakfast' => ['included' => true, 'status' => 'resolved', 'included_people' => 1, 'source' => 'synthetic_test'],
];
$fixtures = [];
try {
    foreach ([true, false] as $hasDesign) {
        $bookingId++;
        recoveryAssert(!$store->findByBooking($bookingId), 'Fixture ID already in use');
        $draft = (new Krone_Accounting_Draft())->build([
            'id' => $bookingId, 'revision' => 'recovery-test', 'channel' => 'synthetic-local-test',
            'currency' => 'EUR', 'gross' => 7000,
        ], [$room], $rule);
        $draft['rooms']['98']['room_name'] = 'Synthetisches Testzimmer';
        $issuer = new Krone_Invoice_Issuer($store);
        $renderer = new ReflectionProperty($issuer, 'pdf');
        $renderer->setAccessible(true);
        $renderer->setValue($issuer, new class {
            public function render(array $document, array $positions, array $taxGroups, string $path): void
            {
                throw new RuntimeException('Synthetic renderer failure');
            }
        });
        try {
            $issuer->issueDraft($draft, ['customer' => ['name' => 'Recovery Test', 'address' => 'Synthetic']]);
            throw new LogicException('Expected synthetic renderer failure');
        } catch (RuntimeException $error) {
            recoveryAssert($error->getMessage() === 'Synthetic renderer failure', $error->getMessage());
        }
        $fixture = $store->findByBooking($bookingId);
        recoveryAssert($fixture && $fixture['status'] === 'failed' && $fixture['invoice_number_prefix'] === $prefix,
            'No failed synthetic reservation found');
        $id = (int) $fixture['id'];
        $fixtures[$id] = (int) $fixture['invoice_number_value'];
        $snapshot = json_decode($fixture['draft_snapshot'], true, 512, JSON_THROW_ON_ERROR);
        recoveryAssert(!empty($snapshot['invoice_design']), 'Expected complete design snapshot on the fixture');
        if (!$hasDesign) {
            unset($snapshot['invoice_design']);
            $store->updateDocument($id, ['draft_snapshot' => wp_json_encode($snapshot)]);
        }
        $before = $readCounter();
        $retry = new Krone_Invoice_Issuer($store);
        if ($hasDesign) {
            $result = $retry->retry($id);
            recoveryAssert($result['status'] === 'issued' && $result['document']['invoice_number'] === $fixture['invoice_number']
                && !empty($result['document']['pdf_sha256']), 'Recovery did not preserve the reserved number and archive a valid PDF');
            echo "Complete design snapshot: recovered with the same TST number.\n";
        } else {
            try {
                $retry->retry($id);
                throw new LogicException('Missing snapshot unexpectedly accepted');
            } catch (RuntimeException $error) {
                recoveryAssert(strpos($error->getMessage(), 'Rechnungsdesign-Snapshot fehlt') !== false, $error->getMessage());
            }
            $blocked = $store->byId($id);
            recoveryAssert($blocked['status'] === 'failed' && $blocked['invoice_number'] === $fixture['invoice_number']
                && empty($blocked['pdf_relative_path']), 'Missing snapshot did not block recovery cleanly');
            echo "Missing design snapshot: blocked without PDF or new number.\n";
        }
        recoveryAssert($before === $readCounter(), 'Recovery changed the number counter');
    }
} finally {
    foreach ($fixtures as $id => $number) {
        $document = $store->byId($id);
        if (!empty($document['pdf_relative_path'])) {
            $archive = realpath(WP_CONTENT_DIR . '/krone-private-invoices');
            $pdf = $archive ? realpath($archive . '/' . $document['pdf_relative_path']) : false;
            recoveryAssert($pdf && strpos($pdf, $archive . DIRECTORY_SEPARATOR) === 0 && unlink($pdf),
                'Could not clean up the synthetic recovery PDF');
        }
        foreach (['positions', 'tax_groups', 'integrity_events', 'audit', 'documents'] as $suffix) {
            $key = $suffix === 'documents' ? 'id' : 'document_id';
            recoveryAssert($wpdb->delete($wpdb->prefix . 'krone_invoice_' . $suffix, [$key => $id]) !== false,
                'Could not clean up the synthetic recovery fixture');
        }
    }
    if ($fixtures) {
        $start = (int) ($baseline['last_value'] ?? 0);
        $end = $start + count($fixtures);
        if (array_values($fixtures) === range($start + 1, $end) && (int) $readCounter()['last_value'] === $end) {
            $condition = ['invoice_prefix' => $prefix, 'last_value' => $end];
            $changed = $baseline ? $wpdb->update($counterTable, $baseline, $condition) : $wpdb->delete($counterTable, $condition);
            recoveryAssert($changed === 1, 'Could not restore the synthetic counter');
        } else {
            throw new RuntimeException('Concurrent number reservation detected; the counter was preserved.');
        }
    }
    recoveryAssert($issuedBefore === $originals(), 'An existing issued document was changed');
}
