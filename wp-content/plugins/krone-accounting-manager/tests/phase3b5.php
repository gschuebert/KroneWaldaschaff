<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli' || !defined('ABSPATH') || wp_get_environment_type() !== 'local'
    || !defined('DISABLE_WP_CRON') || !DISABLE_WP_CRON
    || !defined('KRONE_ACCOUNTING_ISOLATED_TEST') || !KRONE_ACCOUNTING_ISOLATED_TEST) {
    throw new RuntimeException('Dieses Testskript benötigt eine isolierte lokale WordPress-CLI.');
}

function phase3b5Assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo "OK {$message}\n";
}

global $wpdb;
$store = new Krone_Invoice_Store();
$integrity = new Krone_Invoice_Integrity($store);
$archive = new Krone_Invoice_Archive();
$view = new Krone_Invoice_Archive_View($archive);
$download = new Krone_Invoice_Download($store, $integrity);
$token = '3B5-' . strtoupper(bin2hex(random_bytes(5)));
$documents = $wpdb->prefix . 'krone_invoice_documents';
$jobs = $wpdb->prefix . 'krone_invoice_mail_jobs';
$events = $wpdb->prefix . 'krone_invoice_integrity_events';
$root = $integrity->archiveRoot();
$files = [];
$zipFile = null;
$actor = get_current_user_id();
$administrator = get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID'])[0] ?? 0;
wp_set_current_user($administrator);
phase3b5Assert(current_user_can('manage_options'), 'Lokaler Administrator für Handler-Tests');

$baseline = static function () use ($wpdb, $documents, $root): string {
    $rows = $wpdb->get_results("SELECT * FROM {$documents} ORDER BY id", ARRAY_A);
    foreach ($rows as &$row) {
        $path = $root . '/' . $row['pdf_relative_path'];
        $row['actual_hash'] = is_file($path) ? hash_file('sha256', $path) : null;
    }
    return hash('sha256', serialize($rows));
};
$before = $baseline();
phase3b5Assert($wpdb->query('START TRANSACTION') !== false, 'Fixture-Transaktion gestartet');
try {
    $pdf = file_get_contents(dirname(__DIR__) . '/test-pdfs/TST-NATIVE-00000001.pdf');
    $hash = hash('sha256', $pdf);
    $testIds = [];
    for ($index = 1; $index <= 1004; $index++) {
        $test = $index !== 1004;
        $relative = $index <= 4 ? 'test/' . $token . '-' . $index . '.pdf' : null;
        if ($index <= 3) {
            $path = $root . '/' . $relative;
            if (file_exists($path) || file_put_contents($path, $index === 3 ? 'beschädigt' : $pdf) === false) {
                throw new RuntimeException('Fixture-PDF konnte nicht angelegt werden.');
            }
            $files[] = $path;
        }
        $testIds[$index] = $store->insertDocument([
            'booking_id' => 700030000 + $index, 'booking_revision' => $token,
            'document_type' => $index === 2 ? 'correction' : 'invoice', 'status' => $index === 5 ? 'failed' : 'issued',
            'invoice_number' => ($test ? 'TST-' : '') . $token . '-' . sprintf('%04d', $index),
            'invoice_number_prefix' => ($test ? 'TST-' : '') . $token, 'invoice_number_value' => $index,
            'issue_date' => '2026-01-15', 'service_from' => '2026-01-08', 'service_to' => '2026-01-10',
            'currency' => $index === 2 ? 'USD' : 'EUR', 'rule_version' => 'archive-fixture', 'rule_valid_from' => '2026-01-01',
            'original_gross_cents' => 1190, 'net_cents' => 1000, 'tax_cents' => 190, 'booking_gross_cents' => 1190,
            'customer_snapshot' => wp_json_encode(['name' => $token . ' Kunde', 'company' => $index === 2 ? '<script>alert(37)</script> Fixture GmbH' : '']),
            'draft_snapshot' => wp_json_encode(['channel' => $index === 2 ? 'direct' : 'fixture-ota', 'invoice_design' => ['version' => 'fixture']]),
            'positions_snapshot' => '[{"name":"Fixture"}]', 'tax_snapshot' => '[{"tax_cents":190}]',
            'pdf_relative_path' => $relative, 'pdf_bytes' => $relative ? strlen($pdf) : null, 'pdf_sha256' => $relative ? $hash : null,
            'original_document_id' => $index === 2 ? $testIds[1] : null,
            'created_at' => '2026-01-15 00:00:00', 'updated_at' => '2026-01-15 00:00:00',
        ]);
    }

    foreach (['failed', 'queued'] as $status) {
        if (!$wpdb->insert($jobs, [
            'document_id' => $testIds[2], 'purpose' => 'fixture', 'idempotency_key' => hash('sha256', $status),
            'status' => $status, 'recipient_email' => 'archive@example.test', 'recipient_source' => 'fixture', 'language' => 'de',
            'created_at' => '2026-01-15 00:00:00', 'updated_at' => '2026-01-15 00:00:00',
        ])) {
            throw new RuntimeException('Versandfixture konnte nicht angelegt werden.');
        }
    }
    foreach (['failed', 'ok'] as $status) {
        if (!$wpdb->insert($events, [
            'document_id' => $testIds[2], 'event_type' => 'fixture', 'result' => $status,
            'checked_at' => '2026-01-15 00:00:00', 'checked_by' => 0,
        ])) {
            throw new RuntimeException('Integritätsfixture konnte nicht angelegt werden.');
        }
    }

    $page = static function (array $filters) use ($archive, $token): array {
        return $archive->page($archive->filters($filters + ['q' => $token]));
    };
    foreach ([20, 50, 100] as $limit) {
        $first = $page(['sort' => 'number', 'direction' => 'asc', 'size' => (string) $limit]);
        $second = $page(['sort' => 'number', 'direction' => 'asc', 'size' => (string) $limit, 'paged' => '2']);
        phase3b5Assert(
            count($first['rows']) === $limit && $first['count'] === 1003
            && (int) $first['rows'][0]['id'] === $testIds[1] && (int) $second['rows'][0]['id'] === $testIds[$limit + 1],
            'Sortierung und Pagination mit Seitengröße ' . $limit
        );
    }
    phase3b5Assert(
        (int) $page(['sort' => 'number', 'direction' => 'desc'])['rows'][0]['id'] === $testIds[1003]
        && count($page(['size' => '100', 'paged' => '999999999'])['rows']) === 3,
        'Absteigende Sortierung und Begrenzung auf die letzte Seite'
    );
    phase3b5Assert($page(['scope' => 'other'])['count'] === 1, 'Testbereich getrennt vom weiteren Archiv');
    phase3b5Assert($page(['type' => 'final'])['rows'] === [], 'Leerer Trefferbereich');
    phase3b5Assert($page(['q' => '700030004'])['count'] === 1 && $page(['q' => 'Fixture GmbH'])['count'] === 1
        && $page(['q' => $token . ' Kunde'])['count'] === 1003, 'Suche nach Buchung, Firma und Kundenname');
    $combined = $page([
        'type' => 'correction', 'status' => 'issued', 'mail' => 'queued', 'integrity' => 'ok', 'channel' => 'direct',
        'from' => '2026-01-15', 'to' => '2026-01-15', 'service_from' => '2026-01-09', 'service_to' => '2026-01-09',
    ]);
    $total = $combined['totals'][0] ?? [];
    phase3b5Assert($combined['count'] === 1 && $total['currency'] === 'USD'
        && (int) $total['issued'] === 1 && (int) $total['net'] === 1000 && (int) $total['tax'] === 190
        && (int) $total['gross'] === 1190 && (int) $total['pending'] === 1 && (int) $total['failed'] === 1,
        'Kombinierte Filter und exakte Kennzahlen für Dokumente sowie alle zugehörigen Versandaufträge');
    $totals = array_column($page([])['totals'], null, 'currency');
    phase3b5Assert((int) $totals['EUR']['issued'] === 1001 && (int) $totals['USD']['issued'] === 1,
        'Währungstrennung und Ausschluss nicht ausgestellter Beträge');
    phase3b5Assert($page(['q' => "' OR 1=1 --", 'sort' => 'id desc; DROP TABLE users', 'type' => ['invoice']])['count'] === 0
        && Krone_Invoice_Archive::id('12x') === 0 && Krone_Invoice_Archive::id('-12') === 0,
        'Manipulierte Suche, Sortierfelder, Filterarrays und IDs');
    ob_start();
    $view->overview(['q' => 'Fixture GmbH']);
    $view->detail($store->byId($testIds[2]));
    $html = ob_get_clean();
    phase3b5Assert(strpos($html, '<script>alert(37)</script>') === false && strpos($html, '&lt;script&gt;') !== false
        && strpos($html, 'archive-fixture') !== false && strpos($html, $hash) !== false && strpos($html, $token . '-0001') !== false,
        'Escaping, Detaildaten, SHA-256 und Belegreferenz');

    $zipFile = $download->buildZip([(string) $testIds[1], (string) $testIds[2]], 'test');
    $zip = new ZipArchive();
    phase3b5Assert($zip->open($zipFile) === true && $zip->numFiles === 2
        && $zip->getFromIndex(0) === $pdf && $zip->getFromIndex(1) === $pdf, 'ZIP enthält byteidentische Originale');
    $zip->close();
    foreach ([
        'beschädigt' => [[(string) $testIds[1], (string) $testIds[3]], 'test', 'Hash'],
        'fehlend' => [[(string) $testIds[4]], 'test', 'existiert nicht'],
        'anderer Bereich' => [[(string) $testIds[1004]], 'test', 'anderen Archivbereich'],
        'manipuliert' => [[(string) $testIds[1] . 'x'], 'test', 'ungültige'],
        'doppelt' => [[(string) $testIds[1], (string) $testIds[1]], 'test', 'doppelte'],
        'nicht ausgestellt' => [[(string) $testIds[5]], 'test', 'nicht ausgestellt'],
    ] as $label => [$ids, $scope, $expected]) {
        $failure = '';
        try {
            $unexpectedFile = $download->buildZip($ids, $scope);
            unlink($unexpectedFile);
        } catch (RuntimeException $exception) {
            $failure = $exception->getMessage();
        }
        phase3b5Assert(strpos($failure, $expected) !== false, 'Kontrollierter ZIP-Abbruch: ' . $label);
    }

    add_filter('wp_die_handler', static function () {
        return static function ($message, $title, $args) {
            throw new RuntimeException(wp_strip_all_tags($message), (int) $args['response']);
        };
    });
    foreach (['single' => 'krone_invoice_download', 'bulk' => 'krone_invoice_zip'] as $method => $action) {
        phase3b5Assert(has_action('admin_post_' . $action) !== false, 'Download-Hook registriert: ' . $method);
        foreach ([false, true] as $authenticated) {
            // A valid administrator nonce with no session user, then an invalid nonce as administrator.
            wp_set_current_user($administrator);
            $nonce = $authenticated ? 'invalid' : wp_create_nonce($action);
            wp_set_current_user($authenticated ? $administrator : 0);
            $_GET = $_POST = ['_wpnonce' => $nonce];
            $code = 0;
            try {
                $download->$method();
            } catch (RuntimeException $exception) {
                $code = $exception->getCode();
            }
            phase3b5Assert($code === 403, $method . ($authenticated ? ': ungültiger Nonce' : ': Capability-Sperre'));
        }
    }
    $_GET = ['_wpnonce' => wp_create_nonce('krone_invoice_download'), 'document_id' => $testIds[4] . 'x'];
    $code = 0;
    try {
        $download->single();
    } catch (RuntimeException $exception) {
        $code = $exception->getCode();
    }
    phase3b5Assert($code === 409, 'Einzel-Download lehnt manipulierte ID ab');
} finally {
    $wpdb->query('ROLLBACK');
    foreach ($files as $file) {
        unlink($file);
    }
    if ($zipFile !== null) {
        unlink($zipFile);
    }
    wp_set_current_user($actor);
}
phase3b5Assert($baseline() === $before, 'Bestandszeilen, Snapshots und physische PDF-Hashes unverändert');
