<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli' || !defined('ABSPATH') || wp_get_environment_type() !== 'local'
    || !defined('DISABLE_WP_CRON') || !DISABLE_WP_CRON
    || !defined('KRONE_ACCOUNTING_ISOLATED_TEST') || !KRONE_ACCOUNTING_ISOLATED_TEST) {
    throw new RuntimeException('Dieses Skript benötigt isoliertes lokales WP-CLI.');
}

function phase3b8Check(bool $valid, string $test): void
{
    if (!$valid) throw new RuntimeException($test);
    echo "OK {$test}\n";
}

function phase3b8Reject(callable $work, string $part): void
{
    try {
        $work();
    } catch (DomainException $error) {
        phase3b8Check(strpos($error->getMessage(), $part) !== false, 'Blockiert · ' . $part);
        return;
    }
    throw new RuntimeException('Erwartete Sperre fehlt: ' . $part);
}

final class Krone_3b8_Mail_Probe implements Krone_Invoice_Mail_Transport
{
    public $messages = [];

    public function send(array $message, string $pdfPath, string $expectedHash, int $expectedBytes): array
    {
        $this->messages[] = $message;
        phase3b8Check(hash_file('sha256', $pdfPath) === $expectedHash && filesize($pdfPath) === $expectedBytes, 'Archivanhang stimmt überein');
        return ['status' => 'failed', 'error_code' => 'synthetic_failure', 'message' => 'Synthetischer Versandfehler'];
    }
}

global $wpdb;
$store = new Krone_Invoice_Store();
$store->ensureTables();
$integrity = new Krone_Invoice_Integrity($store);
$templates = new Krone_Invoice_Mail_Template();
$probe = new Krone_3b8_Mail_Probe();
$fake = new Krone_Invoice_Mailer($store, $integrity, $probe);
$mailer = new Krone_Invoice_Mailer($store, $integrity);
$savedProfiles = get_option(Krone_Invoice_Mail_Template::OPTION, false);
$savedLegacy = get_option('krone_invoice_mail_templates', false);
$actor = (int) (get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID'])[0] ?? 0);
wp_set_current_user($actor);
$docTable = $wpdb->prefix . 'krone_invoice_documents';
$jobTable = $wpdb->prefix . 'krone_invoice_mail_jobs';
$attemptTable = $wpdb->prefix . 'krone_invoice_mail_attempts';
$cronTable = $wpdb->prefix . 'vikbooking_cronjobs';
$source = $wpdb->get_row("SELECT * FROM {$docTable} WHERE invoice_number = 'TST-2026-00000001'", ARRAY_A);
$ids = [];
$cron = 0;
try {
    delete_option(Krone_Invoice_Mail_Template::OPTION);
    delete_option('krone_invoice_mail_templates');
    $customer = ['name' => 'Jörg & Söhne <Test>', 'first_name' => 'Jörg', 'last_name' => 'Müller', 'salutation' => 'Herr',
        'company' => 'Söhne & Co.', 'language' => 'en-GB'];
    $fixture = $source;
    $fixture['customer_snapshot'] = wp_json_encode($customer);
    $fixture['draft_snapshot'] = wp_json_encode(['advance' => ['paid' => 21400, 'due' => 0, 'excess' => 500]]);
    foreach (Krone_Invoice_Mail_Template::TYPES as $kind => $labels) {
        $doc = $fixture;
        $doc['document_type'] = $kind === 'replacement' ? 'invoice' : $kind;
        $doc['original_document_id'] = $kind === 'replacement' ? 1 : null;
        foreach (['de', 'en'] as $language) {
            $message = $mailer->preview($doc, 'matrix@example.test', $language);
            phase3b8Check($message['document_type'] === $labels[$language === 'en' ? 1 : 0]
                && strpos($message['html'], 'cid:krone-hotel-logo') !== false
                && strpos($message['html'], '<Test>') === false && phase3b8ValidHash($message), $kind . ' ' . $language);
        }
    }
    phase3b8Check($mailer->preview($fixture, 'matrix@example.test', 'auto')['language'] === 'en', 'Sprache aus Kundensnapshot');
    phase3b8Check(strpos($mailer->preview($fixture, 'matrix@example.test', 'de')['html'], 'Sehr geehrter Herr Müller') !== false, 'Persönliche Anrede');
    phase3b8Reject(static function () use ($templates) { $templates->sanitize('Test {unbekannt}', '<p>Text</p>'); }, 'Platzhalter');
    phase3b8Reject(static function () use ($templates) { $templates->sanitize('Test', '<p><script>alert(1)</script></p>'); }, 'Ausführbarer');
    phase3b8Reject(static function () use ($templates) { $templates->sanitize('Test', '<p id="{first_name}">Hallo</p>'); }, 'nur als Text');
    $a = $templates->sanitize('Test {invoice_number}', '<p onclick="alert(1)">Hallo <strong>{company_name}</strong></p><img src="https://invalid.test/pixel">');
    update_option(Krone_Invoice_Mail_Template::OPTION, ['de' => ['invoice' => $a]]);
    phase3b8Check($templates->profile('invoice', 'de') === $a, 'Gespeicherte Vorlage und Version roundtrip');
    $custom = $mailer->preview($fixture, 'matrix@example.test', 'de');
    phase3b8Check(strpos($custom['html'], 'Söhne &amp; Co.') !== false && strpos($custom['html'], 'onclick') === false
        && strpos($custom['html'], 'invalid.test') === false, 'Firmenname, HTML-Escaping und Sanitizing');
    $missing = array_replace($fixture, ['customer_snapshot' => '{}']);
    phase3b8Reject(static function () use ($mailer, $missing) { $mailer->preview($missing, 'matrix@example.test', 'de'); }, 'company_name');
    $profiles = $templates->profiles();
    $profiles['de']['cancellation'] = $profiles['de']['final'] = $templates->sanitize('Test', '<p>Bitte zahlen Sie jetzt.</p>');
    update_option(Krone_Invoice_Mail_Template::OPTION, $profiles);
    foreach (['cancellation', 'final'] as $type) {
        $doc = array_replace($fixture, ['document_type' => $type]);
        phase3b8Reject(static function () use ($mailer, $doc) { $mailer->preview($doc, 'matrix@example.test', 'de'); }, 'Zahlungsaufforderung');
    }

    $prefix = 'TST-3B8-' . strtoupper(bin2hex(random_bytes(5)));
    for ($i = 1; $i <= 3; $i++) {
        $copy = $fixture;
        unset($copy['id']);
        $copy['invoice_number'] = $prefix . '-' . $i;
        $copy['invoice_number_prefix'] = $prefix;
        $copy['invoice_number_value'] = $i;
        $ids[] = $store->insertDocument($copy);
    }
    $one = $store->byId($ids[0]);
    $reference = wp_generate_uuid4();
    $preview = $mailer->preview($one, 'frozen8@example.test', 'de');
    $job = $fake->queueOnly($ids[0], $preview['recipient'], 'de', $reference, $actor);
    $profiles['de']['invoice'] = $templates->sanitize('Neue Version {invoice_number}', '<p>Neue Nachricht</p>');
    update_option(Krone_Invoice_Mail_Template::OPTION, $profiles);
    $fake->requestSend($ids[0], $preview['recipient'], 'de', $reference, $actor);
    $wpdb->update($attemptTable, ['finished_at' => '2025-01-01 00:00:00'], ['job_id' => $job['id']]);
    $wpdb->update($jobTable, ['updated_at' => '2025-01-01 00:00:00'], ['id' => $job['id']]);
    $retry = $mailer->retryFailed((int) $job['id'], $actor);
    phase3b8Check($probe->messages[0] === $preview && $retry['status'] === 'accepted_by_mailer'
        && json_decode($retry['message_snapshot'], true) === $preview, 'Preview, Einreihung und Retry bleiben bytegleich');
    $resend = $fake->requestSend($ids[0], 'resend8@example.test', 'de', wp_generate_uuid4(), $actor, true);
    phase3b8Check(strpos($probe->messages[1]['subject'], 'Neue Version') === 0 && $resend['purpose'] === 'manual_resend', 'Bewusster Neuversand übernimmt aktuelle Version');

    if ((int) $wpdb->get_var("SELECT COUNT(*) FROM {$jobTable} WHERE status = 'queued'") !== 0) {
        throw new RuntimeException('Dispatcher-Test benötigt eine leere Warteschlange.');
    }
    $english = $mailer->queueOnly($ids[1], 'dispatcher8@example.test', 'en', wp_generate_uuid4(), $actor);
    if (!$wpdb->insert($cronTable, [
        'cron_name' => 'Unveröffentlichter Phase 3b.8 Test', 'class_file' => 'krone_send_invoices', 'published' => 0,
        'params' => wp_json_encode(['batch_limit' => '1', 'test_mode' => '0', 'maximum_retries' => '0', 'minimum_retry_delay_minutes' => '60']),
    ])) throw new RuntimeException('Fixture-Cronjob konnte nicht erstellt werden.');
    $cron = (int) $wpdb->insert_id;
    $model = VBOMvcModel::getInstance('cronjob');
    $model->dispatch($model->getItem($cron), ['strict' => false]);
    $after = $store->mailJobById((int) $english['id']);
    phase3b8Check($after['status'] === 'accepted_by_mailer' && $after['message_snapshot'] === $english['message_snapshot'], 'Nativer Dispatcher übernimmt eingefrorenes Englisch');
    $profiles['de']['invoice'] = ['standard' => true];
    update_option(Krone_Invoice_Mail_Template::OPTION, $profiles);
    $standard = $mailer->requestSend($ids[2], 'standard8@example.test', 'de', wp_generate_uuid4(), $actor);
    phase3b8Check($standard['status'] === 'accepted_by_mailer' && $standard['subject'] === 'Rechnung für deine Reservierung',
        'Wiederhergestellte deutsche Krone-Standardvorlage in Mailpit');
} finally {
    if ($cron) $wpdb->delete($cronTable, ['id' => $cron]);
    foreach ($ids as $id) {
        $jobs = $store->mailJobsForDocument($id);
        foreach ($jobs as $job) $wpdb->delete($attemptTable, ['job_id' => $job['id']]);
        $wpdb->delete($jobTable, ['document_id' => $id]);
        $wpdb->delete($wpdb->prefix . 'krone_invoice_integrity_events', ['document_id' => $id]);
        $wpdb->delete($wpdb->prefix . 'krone_invoice_audit', ['document_id' => $id]);
        $wpdb->delete($docTable, ['id' => $id]);
    }
    foreach ([Krone_Invoice_Mail_Template::OPTION => $savedProfiles, 'krone_invoice_mail_templates' => $savedLegacy] as $option => $value) {
        if ($value === false) delete_option($option);
        else update_option($option, $value);
    }
}

function phase3b8ValidHash(array $message): bool
{
    return isset($message['content_hash']) && $message['content_hash'] === Krone_Invoice_Mail_Template::hash($message);
}
