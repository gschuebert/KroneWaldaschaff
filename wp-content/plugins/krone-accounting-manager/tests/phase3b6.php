<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli' || !defined('ABSPATH') || wp_get_environment_type() !== 'local'
    || !defined('DISABLE_WP_CRON') || DISABLE_WP_CRON !== true
    || !defined('KRONE_ACCOUNTING_ISOLATED_TEST') || KRONE_ACCOUNTING_ISOLATED_TEST !== true) {
    throw new RuntimeException('Nur in isolierter lokaler WordPress-CLI ausführen.');
}

require_once dirname(__DIR__) . '/includes/class-accounting-draft.php';

function phase3b6Check(bool $valid, string $test): void
{
    if (!$valid) {
        throw new RuntimeException($test);
    }
    echo "OK {$test}\n";
}

global $wpdb;
$store = new Krone_Invoice_Store();
$integrity = new Krone_Invoice_Integrity($store);
$issuer = new Krone_Invoice_Issuer($store);
$service = new Krone_Invoice_Correction();
$archive = new Krone_Invoice_Archive();
$admin = (int) (get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID'])[0] ?? 0);
wp_set_current_user($admin);
if (!current_user_can('manage_options')) {
    throw new RuntimeException('Testadministrator fehlt.');
}

$worker = getenv('KRONE_PHASE3B6_WORKER');
if ($worker !== false) {
    [$originalId, $reason, $hash] = json_decode($worker, true, 512, JSON_THROW_ON_ERROR);
    $result = $issuer->issueCancellation($originalId, $reason, $hash);
    echo 'DOCUMENT ' . (int) $result['document']['id'] . PHP_EOL;
    return;
}

$store->ensureTables();
$bookingTable = $wpdb->prefix . 'vikbooking_orders';
$documentTable = $wpdb->prefix . 'krone_invoice_documents';
$relationTable = $wpdb->prefix . 'krone_invoice_relations';
$root = $integrity->archiveRoot();
$ids = [];
$originals = [];
$token = '3b6-' . bin2hex(random_bytes(5));
$zipFile = null;
try {
    foreach ([700, 1900, 0] as $rate) {
        $bookingId = random_int(701000000, 709999999);
        $inserted = $wpdb->insert($bookingTable, [
            'id' => $bookingId, 'status' => 'confirmed', 'channel' => 'synthetic-local-test',
            'custdata' => '{}', 'totpaid' => '0.00', 'refund' => '0.00', 'total' => '70.00',
        ]);
        if (!$inserted) {
            throw new RuntimeException('Synthetische Buchung konnte nicht angelegt werden: ' . $wpdb->last_error);
        }
        $ids[] = $bookingId;
        $amount = $rate === 0 ? 8200 : 7000;
        $draft = (new Krone_Accounting_Draft())->build([
            'id' => $bookingId, 'revision' => $token, 'channel' => 'synthetic-local-test',
            'currency' => 'EUR', 'gross' => $amount, 'paid_observed' => 0,
        ], [[
            'id' => '1', 'room_name' => 'Synthetisches Testzimmer', 'gross' => 7000, 'guests' => 1, 'nights' => 1,
            'first_date' => '2025-01-03', 'last_date' => '2025-01-04',
            'breakfast' => ['included' => $rate === 0, 'status' => 'resolved', 'included_people' => $rate === 0 ? 1 : 0],
            'extras' => $rate === 0 ? [['name' => 'Zusatzleistung', 'gross' => 1200, 'rate' => 1900, 'breakfast_overlap' => false]] : [],
        ]], [
            'version' => 'test-historisch', 'valid_from' => '2025-01-01', 'currency' => 'EUR', 'room_rate' => $rate ?: 700,
            'components' => [
                ['name' => 'Frühstück Speisen', 'unit_cents' => 700, 'rate' => 700],
                ['name' => 'Frühstück Getränke', 'unit_cents' => 300, 'rate' => 1900],
            ],
        ]);
        $original = $issuer->issueDraft($draft, ['customer' => ['name' => 'Synthetischer Stornotest', 'address' => 'Testadresse']])['document'];
        $originals[] = $original;
        $originalId = (int) $original['id'];
        $reason = $token . '-' . $rate;
        $preview = $service->approvedPreview($original, [], $reason);
        $rejection = '';
        try {
            $issuer->issueCancellation($originalId, $reason, str_repeat('0', 64));
        } catch (DomainException $error) {
            $rejection = $error->getMessage();
        }
        phase3b6Check(strpos($rejection, 'veraltet') !== false && !$archive->references($original), 'Veraltete Vorschau ohne Folgebeleg');

        if ($rate === 0) {
            $wpCli = getenv('KRONE_PHASE3B6_WPCLI');
            if (!$wpCli || !is_file($wpCli)) {
                throw new RuntimeException('Für den Paralleltest KRONE_PHASE3B6_WPCLI setzen.');
            }
            $workers = [];
            $env = getenv();
            $env['KRONE_PHASE3B6_WORKER'] = json_encode([$originalId, $reason, $preview['hash']], JSON_THROW_ON_ERROR);
            try {
                for ($i = 0; $i < 8; $i++) {
                    $process = proc_open([PHP_BINARY, $wpCli, 'eval', 'require ' . var_export(__FILE__, true) . ';'],
                        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, ABSPATH, $env);
                    if (!is_resource($process)) {
                        throw new RuntimeException('Worker konnte nicht starten.');
                    }
                    fclose($pipes[0]);
                    $workers[] = [$process, $pipes[1], $pipes[2]];
                }
                $workerIds = [];
                foreach ($workers as [$process, $out, $err]) {
                    $stdout = stream_get_contents($out);
                    $stderr = stream_get_contents($err);
                    fclose($out);
                    fclose($err);
                    if (proc_close($process) !== 0 || !preg_match('/DOCUMENT (\d+)/', $stdout, $match)) {
                        throw new RuntimeException('Storno-Worker fehlgeschlagen: ' . $stdout . $stderr);
                    }
                    $workerIds[] = (int) $match[1];
                }
                phase3b6Check(count($workerIds) === 8 && count(array_unique($workerIds)) === 1, 'Acht parallele Stornos ergeben einen Beleg');
                $storno = $store->byId($workerIds[0]);
            } finally {
                foreach ($workers as [$process, $out, $err]) {
                    if (is_resource($out)) fclose($out);
                    if (is_resource($err)) fclose($err);
                    if (is_resource($process)) proc_close($process);
                }
            }
        } elseif ($rate === 1900) {
            $failPdf = static function ($escaped, $raw) use ($original) {
                if ($raw === $original['invoice_number']) {
                    throw new RuntimeException('Synthetischer Renderfehler');
                }
                return $escaped;
            };
            add_filter('esc_html', $failPdf, 10, 2);
            $failure = '';
            try {
                $issuer->issueCancellation($originalId, $reason, $preview['hash']);
            } catch (RuntimeException $error) {
                $failure = $error->getMessage();
            } finally {
                remove_filter('esc_html', $failPdf, 10);
            }
            $reserved = $archive->references($original)[0] ?? null;
            phase3b6Check($failure === 'Synthetischer Renderfehler' && $reserved && $reserved['status'] === 'failed', 'PDF-Fehler behält reservierte Nummer');
            $storno = $issuer->retry((int) $reserved['id'])['document'];
            phase3b6Check($storno['invoice_number'] === $reserved['invoice_number'], 'Recovery verwendet dieselbe Stornonummer');
        } else {
            $wpdb->update($bookingTable, ['totpaid' => '1.00'], ['id' => $bookingId]);
            $blocked = '';
            try {
                $issuer->issueCancellation($originalId, $reason, $preview['hash']);
            } catch (DomainException $error) {
                $blocked = $error->getMessage();
            } finally {
                $wpdb->update($bookingTable, ['totpaid' => '0.00'], ['id' => $bookingId]);
            }
            phase3b6Check(strpos($blocked, 'ohne Zahlung') !== false && !$archive->references($original), 'Zwischenzeitliche Zahlung blockiert Ausstellung');
            $paymentDuringRender = static function ($escaped, $raw) use ($original, $wpdb, $bookingTable, $bookingId) {
                if ($raw === $original['invoice_number']) {
                    $wpdb->update($bookingTable, ['totpaid' => '1.00'], ['id' => $bookingId]);
                }
                return $escaped;
            };
            add_filter('esc_html', $paymentDuringRender, 10, 2);
            $blocked = '';
            try {
                $issuer->issueCancellation($originalId, $reason, $preview['hash']);
            } catch (DomainException $error) {
                $blocked = $error->getMessage();
            } finally {
                remove_filter('esc_html', $paymentDuringRender, 10);
                $wpdb->update($bookingTable, ['totpaid' => '0.00'], ['id' => $bookingId]);
            }
            $reserved = $archive->references($original)[0] ?? null;
            phase3b6Check(strpos($blocked, 'ohne Zahlung') !== false && $reserved && $reserved['status'] === 'failed',
                'Zahlung während des Renderns verhindert den Abschluss');
            $storno = $issuer->retry((int) $reserved['id'])['document'];
            phase3b6Check($storno['invoice_number'] === $reserved['invoice_number'], 'Archiv-PDF wird mit derselben Nummer wiederaufgenommen');
        }

        $snapshot = json_decode($storno['draft_snapshot'], true, 512, JSON_THROW_ON_ERROR);
        phase3b6Check($storno['status'] === 'issued' && $storno['document_type'] === 'cancellation'
            && strpos($storno['invoice_number'], 'TST-STORNO-') === 0
            && $storno['original_document_id'] === $original['id'] && $storno['service_from'] === $original['service_from']
            && $storno['service_to'] === $original['service_to'] && $storno['rule_version'] === $original['rule_version']
            && (int) $storno['original_gross_cents'] === -(int) $original['original_gross_cents']
            && (int) $storno['net_cents'] === -(int) $original['net_cents'] && (int) $storno['tax_cents'] === -(int) $original['tax_cents']
            && $snapshot['invoice_design']['version'] === 'krone-native-v1.0' && $snapshot['cancellation']['reason'] === $reason
            && hash_file('sha256', $root . '/' . $storno['pdf_relative_path']) === $storno['pdf_sha256'],
            'Festgeschriebenes und integritätsgeprüftes Storno für Fall ' . $rate);
        $duplicate = $issuer->issueCancellation($originalId, $reason, $preview['hash'])['document'];
        phase3b6Check($duplicate['id'] === $storno['id'] && count($archive->references($original)) === 1
            && $wpdb->get_var($wpdb->prepare("SELECT relation_type FROM {$relationTable} WHERE source_document_id = %d AND target_document_id = %d",
                $storno['id'], $originalId)) === 'reverses', 'Idempotenz und Originalreferenz');
        $blocked = '';
        try {
            $issuer->issueCancellation($originalId, $reason . '-neu', $preview['hash']);
        } catch (DomainException $error) {
            $blocked = $error->getMessage();
        }
        phase3b6Check(strpos($blocked, 'Folgebelege') !== false, 'Zweiter unabhängiger Stornoantrag blockiert');
        phase3b6Check($store->byId($originalId) === $original
            && hash_file('sha256', $root . '/' . $original['pdf_relative_path']) === $original['pdf_sha256'], 'Originalzeile, Snapshots und PDF unverändert');

        $filtered = $archive->page($archive->filters(['q' => (string) $bookingId]));
        phase3b6Check($filtered['count'] === 2 && (int) $filtered['totals'][0]['gross'] === 0
            && (int) $filtered['totals'][0]['correction_gross'] === -(int) $original['original_gross_cents'],
            'Archivfilter und vorzeichenrichtige Kennzahlen');
    }

    $zipFile = (new Krone_Invoice_Download($store, $integrity))->buildZip([(string) $storno['id']], 'test');
    $zip = new ZipArchive();
    phase3b6Check($zip->open($zipFile) === true && hash('sha256', $zip->getFromIndex(0)) === $storno['pdf_sha256'], 'Geschützter ZIP-Pfad führt das Original-Storno-PDF');
    $zip->close();

    $dieHandler = static function () {
        return static function ($message, $title, $args) {
            throw new RuntimeException(wp_strip_all_tags($message), (int) $args['response']);
        };
    };
    add_filter('wp_die_handler', $dieHandler);
    $_GET = ['document_id' => (string) $originals[0]['id']];
    $controller = new Krone_Invoice_Admin($store);
    foreach (['krone_cancellation_preview', 'krone_cancellation_issue'] as $action) {
        foreach ([false, true] as $signedIn) {
            wp_set_current_user($signedIn ? $admin : 0);
            $_POST = [$action => '1', '_wpnonce' => 'invalid'];
            $response = 0;
            try {
                $controller->render();
            } catch (RuntimeException $error) {
                $response = $error->getCode();
            }
            phase3b6Check($response === 403, $action . ($signedIn ? ' verweigert falschen Nonce' : ' verweigert fehlende Berechtigung'));
        }
    }
    remove_filter('wp_die_handler', $dieHandler);
    wp_set_current_user($admin);
    $_GET = $_POST = [];

    $mailer = new Krone_Invoice_Mailer($store);
    $mailToken = wp_generate_uuid4();
    $recipient = 'phase3b6@example.test';
    $job = $mailer->queueOnly((int) $storno['id'], $recipient, 'de', $mailToken, $admin);
    phase3b6Check($job['status'] === 'queued', 'Vorhandene Queue akzeptiert den Stornobeleg');
    $job = $mailer->requestSend((int) $storno['id'], $recipient, 'de', $mailToken, $admin, false);
    $attempt = $store->mailAttemptsForJob((int) $job['id'])[0] ?? null;
    phase3b6Check($job['status'] === 'accepted_by_mailer' && ($attempt['attachment_sha256'] ?? '') === $storno['pdf_sha256'],
        'Mailpit akzeptiert den geprüften Stornoanhang');
} finally {
    if ($zipFile && is_file($zipFile)) {
        unlink($zipFile);
    }
    // Archive fixtures are retained as issued local test documents. Remove only temporary booking rows.
    foreach ($ids as $bookingId) {
        $wpdb->delete($bookingTable, ['id' => $bookingId, 'channel' => 'synthetic-local-test']);
    }
}
