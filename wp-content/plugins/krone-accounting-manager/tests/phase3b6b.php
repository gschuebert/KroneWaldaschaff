<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli' || !defined('ABSPATH') || wp_get_environment_type() !== 'local'
    || !defined('DISABLE_WP_CRON') || !DISABLE_WP_CRON || !defined('KRONE_ACCOUNTING_ISOLATED_TEST') || !KRONE_ACCOUNTING_ISOLATED_TEST) {
    throw new RuntimeException('Dieses Skript benötigt isoliertes lokales WP-CLI.');
}
require_once dirname(__DIR__) . '/includes/class-accounting-draft.php';

function phase3b6bExpect(bool $ok, string $test): void
{
    if (!$ok) throw new RuntimeException($test);
    echo "OK {$test}\n";
}

function phase3b6bRejected(callable $call, string $expected): void
{
    try {
        $call();
    } catch (DomainException $error) {
        phase3b6bExpect(strpos($error->getMessage(), $expected) !== false, $expected);
        return;
    }
    throw new RuntimeException('Erwartete Sperre fehlt: ' . $expected);
}

global $wpdb;
$store = new Krone_Invoice_Store();
$issuer = new Krone_Invoice_Issuer($store);
$service = new Krone_Invoice_Correction_Case($store);
$archive = new Krone_Invoice_Archive();
$integrity = new Krone_Invoice_Integrity($store);
$admin = (int) (get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID'])[0] ?? 0);
wp_set_current_user($admin);
Krone_Invoice_Correction_Case::authorize();
$worker = getenv('KRONE_3B6B_WORKER');
if ($worker !== false) {
    $case = $issuer->issueCorrectionCase(...json_decode($worker, true, 512, JSON_THROW_ON_ERROR));
    echo 'CASE ' . $case['id'] . PHP_EOL;
    return;
}

$store->ensureTables();
$bookingTable = $wpdb->prefix . 'vikbooking_orders';
$root = $integrity->archiveRoot();
$key = strtoupper(bin2hex(random_bytes(5)));
$ids = [];
$zipFile = null;
$tests = [
    ['paid', 2, 21400, ['claim_cancelled' => '1'], [20000, 1400, 21400], [0, 0, 0, 0, 21400], null],
    ['part_paid', 2, 8000, ['claim_cancelled' => '1'], [20000, 1400, 21400], [0, 0, 0, 0, 8000], null],
    ['address', 2, 21400, ['same_recipient' => '1', 'street' => 'Testweg', 'house' => '3', 'zip' => '12345',
        'city' => 'Testort', 'country' => 'DE'], [20000, 1400, 21400], [20000, 1400, 21400, 0, 0], 'reserved'],
    ['extend', 2, 21400, ['gross_cents' => '10700'], [20000, 1400, 21400], [30000, 2100, 32100, 10700, 0], 'pdf_ready'],
    ['shorten', 3, 32100, ['no_fee' => '1'], [30000, 2100, 32100], [20000, 1400, 21400, 0, 10700], 'before_commit'],
    ['discount', 2, 27350, ['position' => '0', 'gross_cents' => '2140'], [25000, 2350, 27350], [23000, 2210, 25210, 0, 2140], null],
    ['extra', 2, 10000, ['label' => 'Test-Zusatzleistung', 'gross_cents' => '4760', 'service_on' => '2025-10-11',
        'not_billed' => '1'], [20000, 1400, 21400], [24000, 2160, 26160, 16160, 0], null],
];

try {
    foreach ($tests as $index => [$type, $nights, $payment, $change, $old, $expected, $failAt]) {
        $bid = random_int(711000000, 719999999);
        $roomGross = 10700 * $nights;
        if (!$wpdb->insert($bookingTable, [
            'id' => $bid, 'status' => 'confirmed', 'channel' => 'synthetic-local-test',
            'custdata' => '{}', 'totpaid' => number_format($payment / 100, 2, '.', ''), 'refund' => '0.00',
            'chcurrency' => 'EUR', 'total' => number_format($old[2] / 100, 2, '.', ''),
        ])) {
            throw new RuntimeException('Buchungsfixture konnte nicht angelegt werden.');
        }
        $ids[] = $bid;
        $draft = (new Krone_Accounting_Draft())->build([
            'id' => $bid, 'revision' => $key, 'channel' => 'synthetic-local-test', 'currency' => 'EUR',
            'gross' => $old[2], 'paid_observed' => $payment,
        ], [[
            'id' => '1', 'room_name' => 'Synthetisches Testzimmer', 'gross' => $roomGross, 'guests' => 1, 'nights' => $nights,
            'first_date' => '2025-10-10', 'last_date' => '2025-10-' . (10 + $nights),
            'breakfast' => ['included' => false, 'status' => 'resolved'],
            'extras' => $type === 'discount' ? [['name' => 'Unveränderte Zusatzleistung', 'gross' => 5950,
                'rate' => 1900, 'breakfast_overlap' => false]] : [],
        ]], ['version' => 'historisch-test', 'valid_from' => '2025-01-01', 'currency' => 'EUR', 'room_rate' => 700, 'components' => []]);
        $original = $issuer->issueDraft($draft, ['customer' => ['name' => 'Synthetischer Gast', 'address' => 'Altweg 1']])['document'];
        if ($index === 0) {
            $die = static function () {
                return static function ($message, $title, $args) {
                    throw new RuntimeException(wp_strip_all_tags($message), (int) $args['response']);
                };
            };
            add_filter('wp_die_handler', $die);
            $actions = new Krone_Invoice_Correction_Admin($store);
            foreach (['payment', 'preview', 'issue', 'resume'] as $action) {
                foreach ([0, $admin] as $user) {
                    wp_set_current_user($user);
                    $result = 0;
                    try {
                        $actions->handle(['document_id' => (string) $original['id']],
                            ['krone_case_action' => $action, '_wpnonce' => 'invalid']);
                    } catch (RuntimeException $error) {
                        $result = $error->getCode();
                    }
                    phase3b6bExpect($result === 403, $action . ($user ? ' falscher Nonce' : ' fehlende Berechtigung'));
                }
            }
            remove_filter('wp_die_handler', $die);
            wp_set_current_user($admin);
        }
        $reason = 'Synthetischer Test ' . $type;
        $evidence = $key . '-' . $index;
        phase3b6bRejected(static function () use ($service, $original, $type, $reason, $evidence, $change) {
            $service->preview($original, $type, $reason, $evidence, $change);
        }, 'widersprechen');
        $service->recordPayment($original, 'TST-' . $evidence, $payment - 1, '2025-10-12');
        $service->recordPayment($original, 'TST-' . $evidence . '-B', 1, '2025-10-12');
        phase3b6bRejected(static function () use ($service, $original, $evidence) {
            $service->recordPayment($original, 'TST-' . $evidence, 1, '2025-10-12');
        }, 'bereits erfasst');
        $preview = $service->preview($original, $type, $reason, $evidence, $change);
        $actual = $preview['replacement']['totals'] ?? ['net' => 0, 'tax' => 0, 'gross' => 0];
        phase3b6bExpect([$actual['net'], $actual['tax'], $actual['gross'], $preview['due'], $preview['excess']] === $expected
            && $preview['paid'] === $payment && count($preview['assignments']) === 2
            && array_sum(array_column($preview['assignments'], 'credited')) === $preview['allocated']
            && array_sum(array_column($preview['assignments'], 'unassigned')) === $preview['excess'], $type . ' Sollbeträge und Zuordnung');
        $params = [(int) $original['id'], $type, $reason, $evidence, $change, $preview['hash']];
        $stale = $params;
        $stale[5] = str_repeat('0', 64);
        phase3b6bRejected(static function () use ($issuer, $stale) { $issuer->issueCorrectionCase(...$stale); }, 'veraltet');
        phase3b6bExpect(!$store->correctionCase($bid), 'Veraltete Vorschau reserviert keinen Vorgang');
        if ($type === 'paid') {
            $wpdb->update($bookingTable, ['totpaid' => '0.00'], ['id' => $bid]);
            try {
                phase3b6bRejected(static function () use ($issuer, $params) { $issuer->issueCorrectionCase(...$params); }, 'widersprechen');
            } finally {
                $wpdb->update($bookingTable, ['totpaid' => '214.00'], ['id' => $bid]);
            }
        }

        if ($failAt) {
            $failure = static function ($step) use ($failAt) {
                if ($step === $failAt) throw new RuntimeException('test-failure-' . $step);
            };
            add_action('krone_correction_case_checkpoint', $failure);
            try {
                $issuer->issueCorrectionCase(...$params);
                throw new LogicException('Fehlerinjektion blieb ohne Wirkung.');
            } catch (RuntimeException $error) {
                phase3b6bExpect($error->getMessage() === 'test-failure-' . $failAt, 'Abbruch ' . $failAt);
            } finally {
                remove_action('krone_correction_case_checkpoint', $failure);
            }
            $pending = $store->correctionCase($bid);
            $stornoBefore = $store->byId((int) $pending['cancellation_id']);
            $replacementBefore = $store->byId((int) $pending['replacement_id']);
            phase3b6bExpect($pending['state'] === 'reserved' && $stornoBefore['status'] !== 'issued'
                && $replacementBefore['status'] !== 'issued' && $store->correctionBlockReason($bid) === 'Korrekturvorgang in Bearbeitung',
                'Gemeinsame Sperre und keine teilweise Festschreibung');
            if ($failAt === 'before_commit') {
                $wpdb->update($bookingTable, ['totpaid' => '1.00'], ['id' => $bid]);
                try {
                    phase3b6bRejected(static function () use ($issuer, $bid) {
                        $issuer->resumeCorrectionCase($bid);
                    }, 'widersprechen');
                    phase3b6bExpect($store->correctionCase($bid)['state'] === 'reserved', 'Zahlungsänderung beim Abschluss blockiert beide Belege');
                } finally {
                    $wpdb->update($bookingTable, ['totpaid' => '321.00'], ['id' => $bid]);
                }
            }
            try {
                (new Krone_Invoice_Download($store, $integrity))->buildZip([(string) $pending['cancellation_id']], 'test');
                throw new LogicException('Reservierter Beleg war herunterladbar.');
            } catch (RuntimeException $error) {
                phase3b6bExpect(strpos($error->getMessage(), 'nicht ausgestellt') !== false, 'Reservierter Beleg bleibt für ZIP gesperrt');
            }
            $case = $issuer->resumeCorrectionCase($bid);
            phase3b6bExpect($case['cancellation_id'] === $pending['cancellation_id'] && $case['replacement_id'] === $pending['replacement_id']
                && $store->byId((int) $case['cancellation_id'])['invoice_number'] === $stornoBefore['invoice_number']
                && $store->byId((int) $case['replacement_id'])['invoice_number'] === $replacementBefore['invoice_number'],
                'Wiederanlauf mit identischen Belegen und Nummern');
            if ($failAt !== 'reserved') {
                phase3b6bExpect($store->byId((int) $case['cancellation_id'])['pdf_sha256'] === $stornoBefore['pdf_sha256'],
                    'Bereits archiviertes PDF wiederverwendet');
            }
        } elseif ($type === 'extra') {
            $cli = getenv('KRONE_3B6B_WPCLI');
            if (!$cli || !is_file($cli)) throw new RuntimeException('KRONE_3B6B_WPCLI fehlt.');
            $env = getenv();
            $env['KRONE_3B6B_WORKER'] = json_encode($params, JSON_THROW_ON_ERROR);
            $workers = [];
            try {
                for ($i = 0; $i < 8; $i++) {
                    $process = proc_open([PHP_BINARY, $cli, 'eval', 'require ' . var_export(__FILE__, true) . ';'],
                        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, ABSPATH, $env);
                    if (!is_resource($process)) throw new RuntimeException('Workerstart fehlgeschlagen.');
                    fclose($pipes[0]);
                    $workers[] = [$process, $pipes[1], $pipes[2]];
                }
                $caseIds = [];
                foreach ($workers as [$process, $out, $err]) {
                    $stdout = stream_get_contents($out);
                    $stderr = stream_get_contents($err);
                    fclose($out);
                    fclose($err);
                    if (proc_close($process) !== 0 || !preg_match('/CASE (\d+)/', $stdout, $match)) {
                        throw new RuntimeException($stdout . $stderr);
                    }
                    $caseIds[] = $match[1];
                }
                phase3b6bExpect(count($caseIds) === 8 && count(array_unique($caseIds)) === 1, 'Acht parallele Bestätigungen');
            } finally {
                foreach ($workers as [$process, $out, $err]) {
                    if (is_resource($out)) fclose($out);
                    if (is_resource($err)) fclose($err);
                    if (is_resource($process)) proc_close($process);
                }
            }
            $case = $store->correctionCase($bid);
        } else {
            $case = $issuer->issueCorrectionCase(...$params);
        }

        $cancellation = $store->byId((int) $case['cancellation_id']);
        $replacement = $case['replacement_id'] ? $store->byId((int) $case['replacement_id']) : null;
        phase3b6bExpect($case['state'] === 'issued' && (int) $case['approved_by'] === $admin && $case['preview_hash'] === $preview['hash']
            && [(int) $cancellation['net_cents'], (int) $cancellation['tax_cents'], (int) $cancellation['original_gross_cents']]
            === array_map(static function (int $n): int { return -$n; }, $old), 'Storno, Freigabe und Hash');
        if ($replacement) {
            $snapshot = json_decode($replacement['draft_snapshot'], true, 512, JSON_THROW_ON_ERROR);
            phase3b6bExpect($replacement['status'] === 'issued' && $replacement['invoice_number_prefix'] === 'TST-ERSATZ'
                && $snapshot['invoice_design']['version'] === 'krone-native-v1.0'
                && $snapshot['correction']['cancellation_number'] === $cancellation['invoice_number']
                && $snapshot['correction']['payment']['due'] === $expected[3]
                && $issuer->issueBooking($bid)['document']['id'] === $replacement['id'], 'Ersatzrechnung, Referenzen und aktive Rechnung');
        } else {
            phase3b6bRejected(static function () use ($issuer, $bid) { $issuer->issueBooking($bid); }, 'vollständig storniert');
        }
        phase3b6bExpect($store->byId((int) $original['id']) === $original
            && hash_file('sha256', $root . '/' . $original['pdf_relative_path']) === $original['pdf_sha256'], 'Original und PDF unverändert');
        $generator = new Krone_Invoice_Generator($store);
        $inspect = new ReflectionMethod($generator, 'inspectBooking');
        $inspect->setAccessible(true);
        $booking = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$bookingTable} WHERE id = %d", $bid), ARRAY_A);
        $candidate = $inspect->invoke($generator, $booking, $generator->settings(), true);
        phase3b6bExpect($candidate['outcome'] === 'blocked'
            && $candidate['reason'] === ($replacement ? 'Aktive Ersatzrechnung vorhanden' : 'Rechnung vollständig storniert'), 'Generator-Konflikt blockiert');
        $page = $archive->page($archive->filters(['q' => (string) $bid]));
        phase3b6bExpect((int) $page['totals'][0]['gross'] === $expected[2]
            && $page['count'] === ($replacement ? 3 : 2), 'Archivsaldo der Belegkette');
        phase3b6bExpect($issuer->issueCorrectionCase(...$params)['id'] == $case['id'], 'Idempotente Wiederholung');
    }

    $zipFile = (new Krone_Invoice_Download($store, $integrity))->buildZip([(string) $cancellation['id'], (string) $replacement['id']], 'test');
    $zip = new ZipArchive();
    phase3b6bExpect($zip->open($zipFile) === true && $zip->numFiles === 2
        && hash('sha256', $zip->getFromIndex(0)) === $cancellation['pdf_sha256']
        && hash('sha256', $zip->getFromIndex(1)) === $replacement['pdf_sha256'], 'ZIP mit identischen archivierten Belegen');
    $zip->close();
    $mailer = new Krone_Invoice_Mailer($store);
    $job = $mailer->requestSend((int) $replacement['id'], 'phase3b6b@example.test', 'de', wp_generate_uuid4(), $admin, false);
    $attempt = $store->mailAttemptsForJob((int) $job['id'])[0] ?? [];
    phase3b6bExpect($job['status'] === 'accepted_by_mailer' && ($attempt['attachment_sha256'] ?? '') === $replacement['pdf_sha256'],
        'Separat bestätigter Mailpit-Versand');
} finally {
    if ($zipFile && is_file($zipFile)) unlink($zipFile);
    foreach ($ids as $bid) $wpdb->delete($bookingTable, ['id' => $bid, 'channel' => 'synthetic-local-test']);
}
