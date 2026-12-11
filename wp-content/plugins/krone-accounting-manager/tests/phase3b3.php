<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli' || !defined('ABSPATH')) exit(1);
if (!defined('KRONE_ACCOUNTING_ISOLATED_TEST')) define('KRONE_ACCOUNTING_ISOLATED_TEST', true);
if (!defined('KRONE_ACCOUNTING_TEST_NUMBER_PREFIX')) define('KRONE_ACCOUNTING_TEST_NUMBER_PREFIX', 'TST-2026');

if (!class_exists('VikBooking')) {
    final class VikBooking
    {
        public static function getCurrencyCodePp(): string { return 'EUR'; }
        public static function ivaInclusa(): bool { return true; }
    }
}

if (!class_exists('Krone_Breakfast_Adapter')) {
    final class Krone_Breakfast_Adapter
    {
        public function getBreakfastDetails(array $row): array
        {
            $included = !empty($row['test_breakfast']);
            return ['status' => 'resolved', 'included' => $included, 'included_people' => $included ? 1 : 0];
        }
    }
}

require_once dirname(__DIR__) . '/includes/class-accounting-draft.php';
require_once dirname(__DIR__) . '/includes/class-accounting-rules.php';
require_once dirname(__DIR__) . '/includes/class-invoice-store.php';
require_once dirname(__DIR__) . '/includes/class-invoice-generator.php';

function phase3b3Assert(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

function phase3b3ExpectException(callable $callback, string $message): void
{
    try {
        $callback();
    } catch (DomainException $expected) {
        return;
    }
    throw new RuntimeException($message);
}

final class Phase3b3FailingPdfRenderer
{
    public function render(array $document, array $positions, array $taxGroups, string $path): void
    {
        if (empty($document['invoice_number']) || !$positions || !$taxGroups || $path === '') {
            throw new RuntimeException('Simulierter Renderer erhielt keine vollständigen Testdaten.');
        }
        throw new RuntimeException('Simulierter PDF-Erstellungsfehler nach Nummernreservierung.');
    }
}

function phase3b3CreateBooking(int $bookingId, int $roomRowId, int $roomTypeId, array $overrides = []): void
{
    global $wpdb;
    $now = time();
    $checkin = $now + 86400;
    $checkout = $checkin + 86400;
    $data = array_merge([
        'id' => $bookingId,
        'custdata' => wp_json_encode([
            'custname' => 'Synthetic',
            'custlastname' => 'Generator Fixture',
            'address' => 'Teststrasse 1',
            'zip' => '63857',
            'city' => 'Testort',
            'country' => 'DE',
        ]),
        'ts' => $now - 30,
        'status' => 'confirmed',
        'days' => 1,
        'checkin' => $checkin,
        'checkout' => $checkout,
        'sid' => '',
        'totpaid' => '100.00',
        'roomsnum' => 1,
        'total' => '100.00',
        'idorderota' => 0,
        'channel' => 'synthetic-local-test',
        'chcurrency' => 'EUR',
        'tot_city_taxes' => '0.00',
        'tot_fees' => '0.00',
        'closure' => 0,
        'refund' => '0.00',
        'pkg' => '',
        'split_stay' => '',
        'coupon' => '',
    ], $overrides);
    $ok = $wpdb->insert($wpdb->prefix . 'vikbooking_orders', $data);
    if (!$ok) throw new RuntimeException('Synthetische Testbuchung konnte nicht angelegt werden: ' . $wpdb->last_error);
    $room = $wpdb->insert($wpdb->prefix . 'vikbooking_ordersrooms', [
        'id' => $roomRowId,
        'idorder' => $bookingId,
        'idroom' => $roomTypeId,
        'adults' => 1,
        'children' => 0,
        'idtar' => 1,
        'optionals' => '',
        'extracosts' => '',
        'room_cost' => '100.00',
        'cust_cost' => null,
        'meals' => '',
    ]);
    if (!$room) throw new RuntimeException('Synthetische Buchungsposition konnte nicht angelegt werden: ' . $wpdb->last_error);
}

function phase3b3Snapshot(int $prefixCounter): array
{
    global $wpdb;
    $documents = $wpdb->prefix . 'krone_invoice_documents';
    $jobs = $wpdb->prefix . 'krone_invoice_mail_jobs';
    $counter = $wpdb->prefix . 'krone_invoice_number_counter';
    $counterValue = $wpdb->get_var($wpdb->prepare("SELECT last_value FROM {$counter} WHERE invoice_prefix=%s", 'TST-2026'));
    return [
        'document_count' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$documents} WHERE invoice_number_prefix='TST-2026'"),
        'mail_job_count' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$jobs}"),
        'counter' => $counterValue === null ? 0 : (int) $counterValue,
        'expected_counter' => $prefixCounter,
    ];
}

function phase3b3ProtectedDocuments(): array
{
    global $wpdb;
    $table = $wpdb->prefix . 'krone_invoice_documents';
    $rows = (array) $wpdb->get_results(
        "SELECT id,invoice_number,customer_snapshot,draft_snapshot,positions_snapshot,tax_snapshot,pdf_relative_path,pdf_sha256,pdf_bytes
           FROM {$table} WHERE status='issued' ORDER BY id",
        ARRAY_A
    );
    $root = realpath(WP_CONTENT_DIR . '/krone-private-invoices');
    $snapshot = [];
    foreach ($rows as $row) {
        $relative = (string) $row['pdf_relative_path'];
        $path = WP_CONTENT_DIR . '/krone-private-invoices/' . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relative);
        $real = is_file($path) ? realpath($path) : false;
        if (!$root || !$real || strpos($real, $root . DIRECTORY_SEPARATOR) !== 0) {
            throw new RuntimeException('Bestands-PDF liegt nicht im privaten Archiv.');
        }
        $snapshot[(int) $row['id']] = [
            'invoice_number' => $row['invoice_number'],
            'customer_snapshot' => $row['customer_snapshot'],
            'draft_snapshot' => $row['draft_snapshot'],
            'positions_snapshot' => $row['positions_snapshot'],
            'tax_snapshot' => $row['tax_snapshot'],
            'stored_hash' => $row['pdf_sha256'],
            'actual_hash' => hash_file('sha256', $real),
            'stored_bytes' => (int) $row['pdf_bytes'],
            'actual_bytes' => filesize($real),
        ];
    }
    return $snapshot;
}

global $wpdb;
$store = new Krone_Invoice_Store();
$store->ensureTables();
$generator = new Krone_Invoice_Generator($store);
$orders = $wpdb->prefix . 'vikbooking_orders';
$rooms = $wpdb->prefix . 'vikbooking_ordersrooms';
$nativeInvoices = $wpdb->prefix . 'vikbooking_invoices';
$documents = $wpdb->prefix . 'krone_invoice_documents';
$positions = $wpdb->prefix . 'krone_invoice_positions';
$taxes = $wpdb->prefix . 'krone_invoice_tax_groups';
$integrity = $wpdb->prefix . 'krone_invoice_integrity_events';
$audit = $wpdb->prefix . 'krone_invoice_audit';
$jobs = $wpdb->prefix . 'krone_invoice_mail_jobs';
$attempts = $wpdb->prefix . 'krone_invoice_mail_attempts';
$runs = $wpdb->prefix . 'krone_invoice_generator_runs';
$counterTable = $wpdb->prefix . 'krone_invoice_number_counter';

$options = [Krone_Invoice_Generator::OPTION, Krone_Accounting_Rules::OPTION];
$oldOptions = [];
foreach ($options as $option) {
    $missing = new stdClass();
    $value = get_option($option, $missing);
    $oldOptions[$option] = [
        'exists' => $value !== $missing,
        'value' => $value,
    ];
}
$testBookingIds = [];
$testRoomIds = [];
$nativeInvoiceIds = [];
$runBaseline = (int) $wpdb->get_var("SELECT COALESCE(MAX(id),0) FROM {$runs}");
$counterBaselineValue = $wpdb->get_var($wpdb->prepare("SELECT last_value FROM {$counterTable} WHERE invoice_prefix=%s", 'TST-2026'));
$counterBaseline = $counterBaselineValue === null ? 0 : (int) $counterBaselineValue;
$protectedBaseline = phase3b3ProtectedDocuments();
$bookingBase = max(700000000, (int) $wpdb->get_var("SELECT COALESCE(MAX(id),0) FROM {$orders}") + 1000) + random_int(1, 100000);
$roomRowBase = max(700000000, (int) $wpdb->get_var("SELECT COALESCE(MAX(id),0) FROM {$rooms}") + 1000) + random_int(1, 100000);
$roomTypeId = (int) $wpdb->get_var("SELECT MIN(id) FROM {$wpdb->prefix}vikbooking_rooms");
if ($roomTypeId <= 0) throw new RuntimeException('Für die synthetischen Generatorfixtures wurde kein lokaler Zimmertyp gefunden.');

try {
    $baseRule = [
        'version' => 'GEN-TEST-2026',
        'valid_from' => '2020-01-01',
        'currency' => 'EUR',
        'tax_ids' => ['room' => 1, 'food' => 1, 'drink' => 1],
        'room_rate' => 700,
        'components' => [
            ['name' => 'Frühstück Speisen', 'unit_cents' => 700, 'rate' => 700],
            ['name' => 'Frühstück Getränke', 'unit_cents' => 300, 'rate' => 1900],
        ],
    ];
    update_option(Krone_Accounting_Rules::OPTION, ['test_mode' => true, 'versions' => [$baseRule]], false);

    phase3b3ExpectException(static function () use ($generator): void {
        $generator->sanitizeSettings(['trigger' => 'checkout', 'start_date' => '']);
    }, 'Leeres Startdatum wurde akzeptiert.');
    phase3b3ExpectException(static function () use ($generator): void {
        $generator->sanitizeSettings([
            'trigger' => 'checkout',
            'start_date' => '2026-01-01',
            'batch_limit' => 10,
            'statuses' => ['confirmed'],
            'payments' => ['paid'],
            'channels' => ['synthetic_test'],
            'queue_handoff' => 'local_test_queue',
            'handoff_recipient' => 'external@example.com',
        ]);
    }, 'Externer Queue-Empfänger wurde akzeptiert.');

    $date = (new DateTimeImmutable('today', wp_timezone()))->format('Y-m-d');
    $yesterday = (new DateTimeImmutable($date, wp_timezone()))->modify('-1 day')->format('Y-m-d');
    $settings = $generator->sanitizeSettings([
        'trigger' => 'booking_confirmation',
        'start_date' => $yesterday,
        'statuses' => ['confirmed'],
        'payments' => ['paid'],
        'channels' => ['synthetic_test'],
        'batch_limit' => 1,
        'approval_phrase' => 'ABRECHNUNGSREGELN LOKAL FREIGEGEBEN',
    ]);
    $settings['policy_approved_by'] = 1;
    $settings['policy_approved_at'] = gmdate('Y-m-d H:i:s');
    update_option(Krone_Invoice_Generator::OPTION, $settings, false);

    $cursor = (int) $wpdb->get_var("SELECT COALESCE(MAX(id),0) FROM {$orders}");
    for ($index = 1; $index <= 3; $index++) {
        $bookingId = $bookingBase + $index;
        $roomRowId = $roomRowBase + $index;
        phase3b3CreateBooking($bookingId, $roomRowId, $roomTypeId);
        $testBookingIds[] = $bookingId;
        $testRoomIds[] = $roomRowId;
    }
    phase3b3CreateBooking($bookingBase + 4, $roomRowBase + 4, $roomTypeId);
    $testBookingIds[] = $bookingBase + 4;
    $testRoomIds[] = $roomRowBase + 4;
    phase3b3CreateBooking($bookingBase + 5, $roomRowBase + 5, $roomTypeId);
    $testBookingIds[] = $bookingBase + 5;
    $testRoomIds[] = $roomRowBase + 5;
    $blockedCases = [
        ['status' => 'cancelled'],
        ['total' => '0.00', 'totpaid' => '0.00'],
        ['channel' => '', 'sid' => 'synthetic-direct-session'],
        ['idorderota' => 99111, 'channel' => 'synthetic-ota'],
        ['refund' => '10.00'],
        ['status' => 'standby'],
        ['custdata' => wp_json_encode(['custname' => 'Synthetic', 'custlastname' => 'Missing Address'])],
        ['ts' => time() + 3600],
    ];
    foreach ($blockedCases as $index => $overrides) {
        $bookingId = $bookingBase + 10 + $index;
        $roomRowId = $roomRowBase + 10 + $index;
        phase3b3CreateBooking($bookingId, $roomRowId, $roomTypeId, $overrides);
        $testBookingIds[] = $bookingId;
        $testRoomIds[] = $roomRowId;
    }
    $nativeInvoiceId = $roomRowBase + 30;
    $nativeInvoiceIds[] = $nativeInvoiceId;
    $nativeInsert = $wpdb->insert($nativeInvoices, [
        'id' => $nativeInvoiceId,
        'number' => 'SYNTHETIC-GEN-CONFLICT-' . $nativeInvoiceId,
        'idorder' => $bookingBase + 20,
        'idcustomer' => 0,
        'emailed' => 0,
    ]);
    if (!$nativeInsert) throw new RuntimeException('Synthetische native Rechnungskollision konnte nicht angelegt werden: ' . $wpdb->last_error);
    phase3b3CreateBooking($bookingBase + 20, $roomRowBase + 20, $roomTypeId);
    $testBookingIds[] = $bookingBase + 20;
    $testRoomIds[] = $roomRowBase + 20;

    $baseline = phase3b3Snapshot($counterBaseline);
    $firstPreview = $generator->preview($cursor, true);
    phase3b3Assert(count($firstPreview['items']) === 1, 'Batchlimit 1 wurde im Dry-Run nicht eingehalten.');
    phase3b3Assert($firstPreview['eligible_count'] === 1 && $firstPreview['next_cursor'] > 0, 'Einzelbuchung wurde nicht korrekt als Testkandidat erkannt.');
    phase3b3Assert(phase3b3Snapshot($counterBaseline) === $baseline, 'Dry-Run hat Belege, Versandaufträge oder Nummern verändert.');

    $firstResult = $generator->execute($firstPreview, $firstPreview['preview_hash'], true, 0);
    phase3b3Assert($firstResult['counts']['issued'] === 1, 'Einzelner synthetischer Generatorlauf hat nicht genau einen Beleg ausgestellt.');
    $firstDocument = $store->findIssuedByBooking($testBookingIds[0]);
    phase3b3Assert($firstDocument && strpos($firstDocument['invoice_number'], 'TST-2026-') === 0, 'Testlauf hat keine isolierte TST-Rechnung erzeugt.');
    $firstHash = (string) $firstDocument['pdf_sha256'];
    $existingPreview = $generator->preview($testBookingIds[0] - 1, true);
    phase3b3Assert(
        count($existingPreview['items']) === 1
            && $existingPreview['items'][0]['outcome'] === 'already_issued'
            && $existingPreview['eligible_count'] === 0,
        'Bereits ausgestellte Krone-Rechnung wurde nicht idempotent übersprungen.'
    );
    $secondPage = $generator->preview($firstResult['next_cursor'], true);
    phase3b3Assert(count($secondPage['items']) === 1 && $secondPage['eligible_count'] === 1, 'Fortsetzung über den Batchcursor ist fehlgeschlagen.');
    $secondResult = $generator->execute($secondPage, $secondPage['preview_hash'], true, 0);
    phase3b3Assert($secondResult['counts']['issued'] === 1, 'Mehrere synthetische Generatorläufe konnten nicht fortgesetzt werden.');

    $settings['queue_handoff'] = 'local_test_queue';
    $settings['handoff_recipient'] = 'phase3b3@example.test';
    $settings['handoff_language'] = 'de';
    update_option(Krone_Invoice_Generator::OPTION, $settings, false);
    $thirdPreview = $generator->preview($testBookingIds[1], true);
    phase3b3Assert($thirdPreview['items'][0]['booking_id'] === $testBookingIds[2] && $thirdPreview['eligible_count'] === 1, 'Paralleler Testfall konnte nicht isoliert werden.');

    $wpCli = getenv('KRONE_PHASE3B3_WPCLI');
    phase3b3Assert(is_string($wpCli) && is_file($wpCli), 'Achtfach-Paralleltest benötigt KRONE_PHASE3B3_WPCLI mit dem LocalWP-WP-CLI-PHAR.');
    $workers = [];
    $phpIni = php_ini_loaded_file();
    $phpConfig = $phpIni
        ? ' -c ' . escapeshellarg($phpIni)
        : ' -d extension_dir=' . escapeshellarg((string) ini_get('extension_dir'))
            . ' -d extension=mysqli -d extension=mbstring -d extension=openssl';
    for ($worker = 0; $worker < 8; $worker++) {
        $command = escapeshellarg(PHP_BINARY) . $phpConfig
            . ' ' . escapeshellarg($wpCli)
            . ' --path=' . escapeshellarg(ABSPATH) . ' --skip-plugins --skip-themes eval-file --use-include '
            . escapeshellarg(__DIR__ . '/phase3b3-worker.php') . ' ' . $testBookingIds[2];
        $pipes = [];
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) throw new RuntimeException('Generator-Parallelworker konnte nicht gestartet werden.');
        fclose($pipes[0]);
        $workers[] = ['process' => $process, 'stdout' => $pipes[1], 'stderr' => $pipes[2]];
    }
    $workerResults = [];
    foreach ($workers as $worker) {
        $stdout = stream_get_contents($worker['stdout']);
        $stderr = stream_get_contents($worker['stderr']);
        fclose($worker['stdout']);
        fclose($worker['stderr']);
        $exitCode = proc_close($worker['process']);
        $lines = preg_split('/\R/', trim((string) $stdout));
        $decoded = null;
        foreach (array_reverse($lines) as $line) {
            $candidate = json_decode($line, true);
            if (is_array($candidate) && isset($candidate['status'])) {
                $decoded = $candidate;
                break;
            }
        }
        if ($exitCode !== 0 || !is_array($decoded)) {
            throw new RuntimeException('Generator-Parallelworker fehlgeschlagen: ' . trim((string) $stderr . ' ' . (string) $stdout));
        }
        $workerResults[] = $decoded;
    }
    $completedWorkers = array_values(array_filter($workerResults, static function (array $worker): bool { return $worker['status'] === 'completed'; }));
    phase3b3Assert(count($completedWorkers) === 1, 'Acht parallele Läufe haben nicht genau einen erfolgreichen Beansprucher ergeben.');
    $workerRun = $wpdb->get_row($wpdb->prepare("SELECT results_json FROM {$runs} WHERE id=%d", (int) $completedWorkers[0]['run_id']), ARRAY_A);
    $thirdDocument = $store->findIssuedByBooking($testBookingIds[2]);
    phase3b3Assert($thirdDocument && strpos($thirdDocument['invoice_number'], 'TST-2026-') === 0, 'Paralleltest hat keinen isolierten Beleg erzeugt.');
    $thirdJobs = $store->mailJobsForDocument((int) $thirdDocument['id']);
    phase3b3Assert(
        count($thirdJobs) === 1 && $thirdJobs[0]['status'] === 'queued',
        'Queue-only-Übergabe ist nicht genau einmal eingereiht worden: ' . wp_json_encode([
            'jobs' => $thirdJobs,
            'run' => $workerRun['results_json'] ?? null,
        ])
    );
    phase3b3Assert(count($store->mailAttemptsForJob((int) $thirdJobs[0]['id'])) === 0, 'Queue-only-Übergabe hat unerwartet einen Maileraufruf erzeugt.');

    $stalePreview = $generator->preview($testBookingIds[2], true);
    phase3b3Assert($stalePreview['items'][0]['booking_id'] === $testBookingIds[3] && $stalePreview['eligible_count'] === 1, 'Stale-Preview-Testkandidat wurde nicht erkannt.');
    $wpdb->update($orders, ['status' => 'cancelled'], ['id' => $testBookingIds[3]]);
    phase3b3ExpectException(static function () use ($generator, $stalePreview): void {
        $generator->execute($stalePreview, $stalePreview['preview_hash'], true, 0);
    }, 'Generator hat eine seit der Vorschau geänderte Buchung nicht gesperrt.');

    $recoveryIssuer = new Krone_Invoice_Issuer($store);
    $injectPdfRenderer = Closure::bind(
        static function (Krone_Invoice_Issuer $issuer, object $renderer): void {
            $issuer->pdf = $renderer;
        },
        null,
        Krone_Invoice_Issuer::class
    );
    if (!$injectPdfRenderer) throw new RuntimeException('PDF-Testrenderer konnte nicht eingesetzt werden.');
    $injectPdfRenderer($recoveryIssuer, new Phase3b3FailingPdfRenderer());
    $counterBeforeFailure = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT last_value FROM {$counterTable} WHERE invoice_prefix=%s",
        'TST-2026'
    ));
    $pdfFailureMessage = '';
    try {
        $recoveryIssuer->issueBooking($testBookingIds[4]);
    } catch (RuntimeException $exception) {
        $pdfFailureMessage = $exception->getMessage();
    }
    phase3b3Assert(
        strpos($pdfFailureMessage, 'Simulierter PDF-Erstellungsfehler') !== false,
        'Simulierter PDF-Erstellungsfehler wurde nicht ausgelöst.'
    );
    $failedDocument = $store->findByBooking($testBookingIds[4]);
    $failureSummary = $failedDocument ? [
        'status' => $failedDocument['status'],
        'failure_code' => $failedDocument['failure_code'],
        'failure_message' => $failedDocument['failure_message'],
        'invoice_number_value' => $failedDocument['invoice_number_value'],
        'counter_before_failure' => $counterBeforeFailure,
    ] : null;
    phase3b3Assert(
        $failedDocument
            && $failedDocument['status'] === 'failed'
            && strpos($failedDocument['failure_message'], 'Simulierter PDF-Erstellungsfehler') !== false
            && (int) $failedDocument['invoice_number_value'] === $counterBeforeFailure + 1,
        'PDF-Fehler hat keinen fehlgeschlagenen Beleg mit reservierter Testnummer hinterlassen: ' . wp_json_encode($failureSummary)
    );
    $recovered = (new Krone_Invoice_Issuer($store))->retry((int) $failedDocument['id']);
    $counterAfterRecovery = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT last_value FROM {$counterTable} WHERE invoice_prefix=%s",
        'TST-2026'
    ));
    phase3b3Assert(
        $recovered['status'] === 'issued'
            && $recovered['document']['invoice_number'] === $failedDocument['invoice_number']
            && is_string($recovered['document']['pdf_sha256'])
            && $recovered['document']['pdf_sha256'] !== ''
            && $counterAfterRecovery === $counterBeforeFailure + 1,
        'Wiederanlauf hat keine verifizierte PDF mit derselben Rechnungsnummer ohne neue Nummernvergabe erstellt.'
    );

    $beforeRepeat = $store->byId((int) $thirdDocument['id']);
    $repeat = (new Krone_Invoice_Issuer($store))->issueBooking($testBookingIds[2]);
    $afterRepeat = $store->byId((int) $thirdDocument['id']);
    phase3b3Assert(!empty($repeat['repeated']) && (int) $repeat['document']['id'] === (int) $thirdDocument['id'], 'Wiederholung hat keinen bestehenden Beleg zurückgegeben.');
    phase3b3Assert($beforeRepeat['invoice_number'] === $afterRepeat['invoice_number'] && $beforeRepeat['pdf_sha256'] === $afterRepeat['pdf_sha256'], 'Wiederholung hat Rechnungsnummer oder PDF-Hash verändert.');
    phase3b3Assert($firstHash !== '', 'Archivierter PDF-Hash fehlt.');

    $settings['queue_handoff'] = 'disabled';
    $settings['handoff_recipient'] = '';
    $settings['batch_limit'] = 10;
    update_option(Krone_Invoice_Generator::OPTION, $settings, false);
    $checks = $generator->preview($testBookingIds[2], false);
    $byId = [];
    foreach ($checks['items'] as $item) $byId[$item['booking_id']] = $item;
    phase3b3Assert(strpos($byId[$bookingBase + 10]['reason'] ?? '', 'Buchungsstatus') !== false, 'Stornierte Buchung wurde nicht blockiert.');
    phase3b3Assert(strpos($byId[$bookingBase + 11]['reason'] ?? '', 'Zahlungsstatus ungeklärt') !== false, 'Unklarer Zahlungsstatus wurde nicht blockiert.');
    phase3b3Assert(strpos($byId[$bookingBase + 12]['reason'] ?? '', 'Buchungskanal') !== false, 'Nicht freigegebene Direktbuchung wurde nicht blockiert.');
    phase3b3Assert(strpos($byId[$bookingBase + 13]['reason'] ?? '', 'Buchungskanal') !== false, 'Ungeklärte OTA-Buchung wurde nicht blockiert.');
    phase3b3Assert(strpos($byId[$bookingBase + 14]['reason'] ?? '', 'Erstattungsfall') !== false, 'Erstattungsfall wurde nicht blockiert.');
    phase3b3Assert(strpos($byId[$bookingBase + 15]['reason'] ?? '', 'Buchungsstatus') !== false, 'Nicht bestätigte Buchung wurde nicht blockiert.');
    phase3b3Assert(strpos($byId[$bookingBase + 16]['reason'] ?? '', 'Kundenname oder Kundenanschrift') !== false, 'Fehlende Kundenanschrift wurde nicht blockiert.');
    phase3b3Assert(!isset($byId[$bookingBase + 17]), 'Buchungsbestätigung vor dem konfigurierten Ausstellungszeitpunkt wurde aufgenommen.');
    phase3b3Assert(strpos($byId[$bookingBase + 20]['reason'] ?? '', 'Native VikBooking-Rechnung') !== false, 'Native VikBooking-Rechnungskollision wurde nicht blockiert.');

    $future = (new DateTimeImmutable($date, wp_timezone()))->modify('+1 day')->format('Y-m-d');
    $settings['start_date'] = $future;
    update_option(Krone_Invoice_Generator::OPTION, $settings, false);
    phase3b3Assert($generator->preview($cursor, true)['items'] === [], 'Buchung vor dem Startdatum wurde in den Kandidaten aufgenommen.');
    echo "Phase 3b.3 generator integration checks passed; synthetic issuance, batch continuation, eight-way exclusion, queue-only, idempotency, stale-preview rejection, PDF failure recovery, blockers, and dry-run verified.\n";
} finally {
    $idList = $testBookingIds ? implode(',', array_map('intval', $testBookingIds)) : '';
    $roomList = $testRoomIds ? implode(',', array_map('intval', $testRoomIds)) : '';
    if ($idList !== '') {
        $docRows = (array) $wpdb->get_results("SELECT id,pdf_relative_path,invoice_number_prefix,invoice_number_value FROM {$documents} WHERE booking_id IN ({$idList})", ARRAY_A);
        $reservedValues = [];
        foreach ($docRows as $doc) {
            if ($doc['invoice_number_prefix'] === 'TST-2026') $reservedValues[] = (int) $doc['invoice_number_value'];
            $relative = (string) ($doc['pdf_relative_path'] ?? '');
            $root = realpath(WP_CONTENT_DIR . '/krone-private-invoices');
            $path = $relative !== '' ? WP_CONTENT_DIR . '/krone-private-invoices/' . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relative) : '';
            $real = $path !== '' && is_file($path) ? realpath($path) : false;
            if ($root && $real && strpos($real, $root . DIRECTORY_SEPARATOR) === 0) unlink($real);
        }
        $docIds = $docRows ? implode(',', array_map('intval', array_column($docRows, 'id'))) : '';
        if ($docIds !== '') {
            $jobIds = array_map('intval', (array) $wpdb->get_col("SELECT id FROM {$jobs} WHERE document_id IN ({$docIds})"));
            if ($jobIds) {
                $jobList = implode(',', $jobIds);
                $wpdb->query("DELETE FROM {$attempts} WHERE job_id IN ({$jobList})");
                $wpdb->query("DELETE FROM {$jobs} WHERE id IN ({$jobList})");
            }
            foreach ([$positions, $taxes, $integrity, $audit] as $table) {
                $wpdb->query("DELETE FROM {$table} WHERE document_id IN ({$docIds})");
            }
            $wpdb->query("DELETE FROM {$documents} WHERE id IN ({$docIds})");
        }
        $wpdb->query("DELETE FROM {$runs} WHERE id > {$runBaseline} AND mode='synthetic_test'");
        if ($nativeInvoiceIds) $wpdb->query("DELETE FROM {$nativeInvoices} WHERE id IN (" . implode(',', array_map('intval', $nativeInvoiceIds)) . ')');
        $wpdb->query("DELETE FROM {$rooms} WHERE id IN ({$roomList})");
        $wpdb->query("DELETE FROM {$orders} WHERE id IN ({$idList})");

        if ($reservedValues) {
            sort($reservedValues);
            $current = $wpdb->get_var($wpdb->prepare("SELECT last_value FROM {$counterTable} WHERE invoice_prefix=%s", 'TST-2026'));
            $expected = range($counterBaseline + 1, $counterBaseline + count($reservedValues));
            if ((int) $current === $counterBaseline + count($reservedValues) && $reservedValues === $expected) {
                if ($counterBaseline === 0) {
                    $wpdb->delete($counterTable, ['invoice_prefix' => 'TST-2026']);
                } else {
                    $wpdb->update($counterTable, ['last_value' => $counterBaseline, 'updated_at' => gmdate('Y-m-d H:i:s')], ['invoice_prefix' => 'TST-2026']);
                }
            } else {
                echo "WARNING: test TST counter was not restored because another reservation was detected.\n";
            }
        }
    }
    foreach ($oldOptions as $option => $old) {
        if ($old['exists']) update_option($option, $old['value'], false);
        else delete_option($option);
    }
    if (phase3b3ProtectedDocuments() !== $protectedBaseline) {
        throw new RuntimeException('Eine bereits ausgestellte Rechnung, ihr Snapshot oder PDF-Hash wurde durch die Tests verändert.');
    }
    $counterAfter = $wpdb->get_var($wpdb->prepare("SELECT last_value FROM {$counterTable} WHERE invoice_prefix=%s", 'TST-2026'));
    if (($counterAfter === null ? 0 : (int) $counterAfter) !== $counterBaseline) {
        throw new RuntimeException('Der TST-Nummernzähler entspricht nach Testbereinigung nicht dem vorherigen Stand.');
    }
}
