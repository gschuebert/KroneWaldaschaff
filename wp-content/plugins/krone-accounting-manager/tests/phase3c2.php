<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || !defined('ABSPATH') || wp_get_environment_type() !== 'local'
    || !Krone_Accounting_Profile::cliTest() || defined('KRONE_ACCOUNTING_PROFILE')
    || Krone_Accounting_Profile::name() !== 'krone') {
    throw new RuntimeException('Isolierte lokale CLI mit Krone-Standardprofil erforderlich.');
}
function a2ok(bool $value, string $test): void {
    if (!$value) throw new RuntimeException($test);
    echo "OK $test\n";
}
function a2deny(callable $fn, string $reason = 'Profil'): void {
    try { $fn(); } catch (DomainException $e) {
        a2ok(stripos($e->getMessage(), $reason) !== false, $e->getMessage());
        return;
    }
    throw new RuntimeException('Sperre fehlt: ' . $reason);
}
global $wpdb;
$admin = (int) (get_users(['role'=>'administrator','number'=>1,'fields'=>'ID'])[0] ?? 0);
wp_set_current_user($admin);
Krone_Accounting_Profile::check('settings');
$store = new Krone_Invoice_Store();
$issuer = new Krone_Invoice_Issuer($store);
$download = new Krone_Invoice_Download($store, new Krone_Invoice_Integrity($store));
$service = new Krone_Invoice_Advance($store);
$controller = new Krone_Invoice_Advance_Admin($store);
$generator = new Krone_Invoice_Generator($store);
$mailer = new Krone_Invoice_Mailer($store);
$table = $wpdb->prefix . 'krone_invoice_documents';
$jobs = $wpdb->prefix . 'krone_invoice_mail_jobs';
$docs = [];
foreach (['deposit','final','invoice','cancellation'] as $kind) {
    $docs[$kind] = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$table} WHERE document_type=%s AND status='issued' AND invoice_number LIKE 'TST-%%' ORDER BY id DESC LIMIT 1", $kind
    ), ARRAY_A);
    a2ok(!empty($docs[$kind]), 'Historie ' . $kind);
}
$history = static function () use ($wpdb, $table, $store) {
    $root = (new Krone_Invoice_Integrity($store))->archiveRoot();
    $rows = $wpdb->get_results("SELECT * FROM {$table} WHERE status='issued' ORDER BY id", ARRAY_A);
    foreach ($rows as &$row) {
        $path = $root . '/' . $row['pdf_relative_path'];
        $row['actual'] = is_file($path) ? hash_file('sha256', $path) : null;
    }
    return hash('sha256', serialize($rows));
};
$before = $history();
wp_set_current_user(0);
a2deny(fn() => $download->buildZip(['1'], 'test'), 'Archiv');
a2deny(fn() => $issuer->issueCancellation(1, 'X', 'X'), 'Dienst');
a2deny(fn() => (new Krone_Accounting_Rules())->save([]), 'Dienst');
wp_set_current_user($admin);
$ids = array_map('strval', array_column($docs, 'id'));
$path = $download->buildZip($ids, 'test');
try {
    $zip = new ZipArchive();
    a2ok($zip->open($path) === true && $zip->numFiles === 4, 'Archivdownload');
    $actual = [];
    for ($i = 0; $i < 4; $i++) $actual[] = hash('sha256', $zip->getFromIndex($i));
    $expected = array_column($docs, 'pdf_sha256');
    sort($expected);
    sort($actual);
    a2ok($actual === $expected, 'Alle vier PDF-Hashes im ZIP');
} finally { unset($zip); unlink($path); }

$_GET = ['advance_booking' => '1', 'document_id' => $docs['final']['id']];
$_POST = ['KRONE_ACCOUNTING_PROFILE'=>'regression'];
ob_start();
(new Krone_Invoice_Admin($store))->render();
$html = ob_get_clean();
a2ok(strpos($html, 'krone_advance_action') === false && strpos($html, 'name="advance_booking"') === false
    && strpos($html, 'krone_mail_action') === false && strpos($html, 'Original-PDF laden') !== false, 'Nur historische Ansicht');
foreach (['deposit','final','payment','issue','cancel','resume'] as $action) {
    a2deny(fn() => $controller->handle(1, ['krone_advance_action'=>$action, '_wpnonce'=>wp_create_nonce('krone_advance_' . $action)]));
}
a2deny(fn() => $issuer->advancePayment(1, []));
a2deny(fn() => $issuer->issueDraft(['document_type'=>'deposit']), 'Standardpfad');
a2deny(fn() => $issuer->issueDraft(['correction'=>['type'=>'difference']]), 'Standardpfad');
a2deny(fn() => $service->deposit([], [], []));
a2deny(fn() => $service->finalAmounts([], [], [], ''));
foreach (['partial_correction','difference_correction'] as $action) {
    a2deny(fn() => Krone_Accounting_Profile::check($action));
    a2deny(fn() => (new Krone_Invoice_Correction_Case($store))->preview($docs['invoice'], $action, 'Test', 'TST', []), 'Fallart');
}
foreach (['deposit','final'] as $type) {
    $doc = $docs[$type];
    $booking = (int) $doc['booking_id'];
    $id = (int) $doc['id'];
    a2deny(fn() => $issuer->previewAdvance($booking, $type, []));
    a2deny(fn() => $issuer->issueAdvance($booking, $type, [], 'forged'));
    a2deny(fn() => $issuer->retry($id));
    a2deny(fn() => $issuer->issueBooking($booking), 'Reguläre');
    a2deny(fn() => $mailer->queueOnly($id, 'a2@example.test', 'de', wp_generate_uuid4(), $admin));
    a2deny(fn() => $mailer->requestSend($id, 'a2@example.test', 'de', wp_generate_uuid4(), $admin));
}

add_filter('pre_option_' . Krone_Invoice_Generator::OPTION, static function () use ($admin) {
    return ['trigger'=>'checkout','timezone'=>'Europe/Berlin','start_date'=>'2025-01-01','batch_limit'=>1,
        'statuses'=>['confirmed'],'payments'=>['paid'],'channels'=>['synthetic_test'],'policy_approved'=>true,
        'policy_approved_by'=>$admin,'policy_approved_at'=>'2026-01-01 00:00:00','queue_handoff'=>'disabled'];
});
putenv('KRONE_ACCOUNTING_TEST_PROFILE=regression');
$preview = $generator->preview(2000000000, true);
putenv('KRONE_ACCOUNTING_TEST_PROFILE=krone');
a2deny(fn() => $generator->execute($preview, $preview['preview_hash'], true, $admin), 'Vorschau');

a2ok($wpdb->query('START TRANSACTION') !== false, 'Temporäre Reservierungen');
try {
    foreach (['deposit','final','cancellation'] as $type) {
        $copy = $docs[$type];
        unset($copy['id']);
        $copy['booking_id'] = random_int(1500000000, 1999999999);
        $copy['status'] = 'number_reserved';
        $copy['invoice_number_prefix'] = 'TST-A2-' . bin2hex(random_bytes(5));
        $copy['invoice_number'] = $copy['invoice_number_prefix'] . '-1';
        $copy['invoice_number_value'] = 1;
        if ($type !== 'cancellation') a2deny(fn() => $store->insertDocument($copy));
        a2ok((bool) $wpdb->insert($table, $copy), 'Simulierte Altreservierung');
        $rid = (int) $wpdb->insert_id;
        a2deny(fn() => $issuer->issueBooking($copy['booking_id']), 'Reguläre');
        a2ok($store->byId($rid)['status'] === 'number_reserved', 'Reservierung geschützt ' . $type);
    }
    foreach (['deposit','final'] as $type) {
        $id = (int) $docs[$type]['id'];
        a2deny(fn() => $store->reserveNumber($type === 'deposit' ? 'TST-ANZ' : 'TST-SCHLUSS', false));
        // createMailJob starts its own transaction. Keep test rows inside our rollback.
        $ok = $wpdb->insert($jobs, ['document_id'=>$id,'purpose'=>'test_send','idempotency_key'=>hash('sha256', wp_generate_uuid4()),
            'recipient_email'=>'a2@example.test','recipient_source'=>'generator_handoff','language'=>'de','subject'=>'Test',
            'status'=>'queued','created_at'=>gmdate('Y-m-d H:i:s'),'updated_at'=>gmdate('Y-m-d H:i:s'),
            'message_hash'=>str_repeat('a',64),'message_snapshot'=>null,'created_by'=>$admin]);
        a2ok((bool) $ok, 'Queue-Fixture ' . $wpdb->last_error);
        $jid = (int) $wpdb->insert_id;
        a2ok(!in_array($jid, array_map('intval', array_column($store->mailJobsByStatus('queued', 100), 'id')), true), 'Batch überspringt gesperrten Auftrag');
        $dispatch = new ReflectionMethod($mailer, 'dispatch');
        $dispatch->setAccessible(true);
        a2deny(fn() => $dispatch->invoke($mailer, $jid, 0));
        a2ok($store->mailJobById($jid)['status'] === 'queued', 'Keine Übernahme');
        $wpdb->update($jobs, ['status'=>'failed'], ['id'=>$jid]);
        a2deny(fn() => $mailer->retryFailed($jid, $admin));
        a2ok($store->mailJobById($jid)['status'] === 'failed', 'Kein Retry');
    }
} finally { $wpdb->query('ROLLBACK'); }
a2ok(!$store->byId($rid) && !$store->mailJobById($jid), 'Fixtures zurückgerollt');
a2ok($before === $history(), 'Alle Originalzeilen und PDF-Hashes gleich');
echo "T02/T03 OK\n";
