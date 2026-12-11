<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli' || !defined('ABSPATH')) {
    exit(1);
}

require_once dirname(__DIR__) . '/includes/class-invoice-store.php';
require_once dirname(__DIR__) . '/includes/class-invoice-integrity.php';
require_once dirname(__DIR__) . '/includes/class-invoice-mailer.php';
require_once dirname(__DIR__) . '/includes/class-invoice-admin.php';

global $wpdb;

final class Krone_Phase3b2_Test_Transport implements Krone_Invoice_Mail_Transport
{
    public $calls = 0;
    private $results;
    private $throws;

    public function __construct(array $results = [], bool $throws = false)
    {
        $this->results = $results;
        $this->throws = $throws;
    }

    public function send(array $message, string $pdfPath, string $expectedHash, int $expectedBytes): array
    {
        $this->calls++;
        if (!is_file($pdfPath) || filesize($pdfPath) !== $expectedBytes
            || hash_file('sha256', $pdfPath) !== $expectedHash
            || empty($message['recipient'])) {
            throw new RuntimeException('Testtransport erhielt kein verifiziertes PDF oder keinen Empfänger.');
        }
        if ($this->throws) {
            throw new RuntimeException('Simulierter Prozessabbruch nach Maileraufruf.');
        }

        return array_shift($this->results) ?: [
            'status' => 'accepted_by_mailer',
            'message_id' => '<phase3b2@example.test>',
            'response' => 'SMTP 250',
            'message' => 'Lokaler Testtransport.',
        ];
    }
}

function phase3b2Assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function phase3b2Api(string $path): string
{
    $socket = stream_socket_client('tcp://127.0.0.1:10000', $errno, $error, 3, STREAM_CLIENT_CONNECT);
    if (!$socket) {
        throw new RuntimeException('Mailpit API ist nicht erreichbar: ' . $error);
    }
    stream_set_timeout($socket, 3);
    fwrite($socket, "GET " . $path . " HTTP/1.1\r\nHost: 127.0.0.1\r\nConnection: close\r\nAccept: application/json\r\n\r\n");
    $response = stream_get_contents($socket, 2 * 1024 * 1024);
    fclose($socket);
    if (!is_string($response) || strpos($response, "HTTP/1.1 200") !== 0) {
        throw new RuntimeException('Mailpit API lieferte keinen HTTP-200-Status für ' . $path . '.');
    }
    $parts = preg_split("/\r\n\r\n/", $response, 2);
    $headers = strtolower((string) ($parts[0] ?? ''));
    $body = (string) ($parts[1] ?? '');
    if (strpos($headers, 'transfer-encoding: chunked') !== false) {
        $decoded = '';
        while (($lineEnd = strpos($body, "\r\n")) !== false) {
            $length = hexdec(trim(substr($body, 0, $lineEnd)));
            $body = substr($body, $lineEnd + 2);
            if ($length === 0) {
                break;
            }
            if (strlen($body) < $length + 2) throw new RuntimeException('Unvollständige Mailpit-Chunk-Antwort.');
            $decoded .= substr($body, 0, $length);
            $body = substr($body, $length + 2);
        }
        $body = $decoded;
    }

    return $body;
}

function phase3b2ApiJson(string $path): array
{
    $decoded = json_decode(phase3b2Api($path), true);
    if (!is_array($decoded)) {
        throw new RuntimeException('Mailpit API-Antwort ist kein JSON-Objekt.');
    }

    return $decoded;
}

function phase3b2VerifyMail(array $rows, string $recipient, string $subject, array $document): array
{
    $matched = null;
    foreach ($rows as $row) {
        $addresses = array_column((array) ($row['To'] ?? []), 'Address');
        if (in_array($recipient, $addresses, true) && ($row['Subject'] ?? '') === $subject) {
            $matched = $row;
            break;
        }
    }
    phase3b2Assert(is_array($matched) && !empty($matched['ID']), 'Testnachricht fehlt in Mailpit: ' . $recipient);
    $detail = phase3b2ApiJson('/api/v1/message/' . rawurlencode((string) $matched['ID']));
    phase3b2Assert(($detail['From']['Address'] ?? '') === 'rechnung@example.test', 'Absenderadresse in Mailpit weicht ab.');
    phase3b2Assert(($detail['From']['Name'] ?? '') === 'Hotel Krone', 'Absendername in Mailpit weicht ab.');
    phase3b2Assert(($detail['To'][0]['Address'] ?? '') === $recipient, 'Empfänger in Mailpit weicht ab.');
    phase3b2Assert(($detail['Subject'] ?? '') === $subject, 'Betreff in Mailpit weicht ab.');
    phase3b2Assert(stripos((string) ($detail['HTML'] ?? ''), '<html') !== false, 'HTML-Darstellung wurde nicht an Mailpit übertragen.');
    phase3b2Assert(stripos((string) ($detail['HTML'] ?? ''), (string) $document['invoice_number']) !== false, 'HTML-Nachricht enthält die Rechnungsnummer nicht.');
    $attachments = $detail['Attachments'] ?? [];
    phase3b2Assert(count($attachments) === 1, 'Mailpit-Nachricht enthält nicht exakt einen PDF-Anhang.');
    $attachment = $attachments[0];
    $fileName = (string) ($attachment['FileName'] ?? '');
    phase3b2Assert($fileName === $document['invoice_number'] . '.pdf', 'PDF-Anhang hat einen unerwarteten Dateinamen.');
    phase3b2Assert(($attachment['ContentType'] ?? '') === 'application/pdf', 'PDF-Anhang hat einen unerwarteten MIME-Typ.');
    phase3b2Assert((int) ($attachment['Size'] ?? 0) === (int) $document['pdf_bytes'], 'PDF-Anhanggröße stimmt nicht mit dem Archiv überein.');
    $partId = (string) ($attachment['PartID'] ?? '');
    phase3b2Assert($partId !== '', 'Mailpit-Anhang hat keine Part-ID.');
    $attachedPdf = phase3b2Api('/api/v1/message/' . rawurlencode((string) $matched['ID']) . '/part/' . rawurlencode($partId));
    phase3b2Assert(hash('sha256', $attachedPdf) === $document['pdf_sha256'], 'PDF-Anhanghash stimmt nicht mit dem archivierten Original überein.');

    return [
        'id' => (string) $matched['ID'],
        'recipient' => $recipient,
        'subject' => $subject,
        'filename' => $fileName,
        'sha256' => hash('sha256', $attachedPdf),
    ];
}

function phase3b2TestToken(string $label): string
{
    return $label . '-' . bin2hex(random_bytes(16));
}

function phase3b2Snapshot(): array
{
    global $wpdb;
    $table = $wpdb->prefix . 'krone_invoice_documents';
    $rows = (array) $wpdb->get_results(
        "SELECT id,invoice_number,invoice_number_prefix,invoice_number_value,customer_snapshot,draft_snapshot,positions_snapshot,tax_snapshot,pdf_relative_path,pdf_sha256,pdf_bytes
         FROM {$table} WHERE status='issued' AND invoice_number LIKE 'TST-%' ORDER BY id",
        ARRAY_A
    );
    $snapshot = [];
    foreach ($rows as $row) {
        $relative = (string) $row['pdf_relative_path'];
        $path = WP_CONTENT_DIR . '/krone-private-invoices/' . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relative);
        $root = realpath(WP_CONTENT_DIR . '/krone-private-invoices');
        $real = is_file($path) ? realpath($path) : false;
        if (!$root || !$real || strpos($real, $root . DIRECTORY_SEPARATOR) !== 0) {
            throw new RuntimeException('Bestands-PDF liegt nicht im privaten Archiv.');
        }
        $snapshot[(int) $row['id']] = [
            'row' => $row,
            'hash' => hash_file('sha256', $real),
            'bytes' => filesize($real),
        ];
    }

    return $snapshot;
}

function phase3b2CleanupDocument(int $documentId): void
{
    global $wpdb;
    $jobs = $wpdb->prefix . 'krone_invoice_mail_jobs';
    $attempts = $wpdb->prefix . 'krone_invoice_mail_attempts';
    $jobIds = array_map('intval', (array) $wpdb->get_col($wpdb->prepare("SELECT id FROM {$jobs} WHERE document_id=%d", $documentId)));
    if ($jobIds) {
        $list = implode(',', $jobIds);
        if ($wpdb->query("DELETE FROM {$attempts} WHERE job_id IN ({$list})") === false
            || $wpdb->query("DELETE FROM {$jobs} WHERE id IN ({$list})") === false) {
            throw new RuntimeException('Testversandhistorie konnte nicht bereinigt werden.');
        }
    }
    foreach (['krone_invoice_integrity_events', 'krone_invoice_audit'] as $suffix) {
        $table = $wpdb->prefix . $suffix;
        if ($wpdb->delete($table, ['document_id' => $documentId]) === false) {
            throw new RuntimeException('Temporäre Testprotokolle konnten nicht bereinigt werden.');
        }
    }
    $documents = $wpdb->prefix . 'krone_invoice_documents';
    if ($wpdb->delete($documents, ['id' => $documentId]) === false) {
        throw new RuntimeException('Temporärer Versandtest-Beleg konnte nicht bereinigt werden.');
    }
}

function phase3b2AddTestDocument(array $source, string $prefix, ?string $relativePath): int
{
    $copy = $source;
    unset($copy['id']);
    $copy['invoice_number_prefix'] = $prefix;
    $copy['invoice_number_value'] = 1;
    $copy['invoice_number'] = $prefix . '-00000001';
    $copy['status'] = 'issued';
    $copy['pdf_relative_path'] = $relativePath;
    $copy['created_by'] = 0;
    $copy['created_at'] = gmdate('Y-m-d H:i:s');
    $copy['updated_at'] = gmdate('Y-m-d H:i:s');
    $store = new Krone_Invoice_Store();

    return $store->insertDocument($copy);
}

function phase3b2RunParallel(int $documentId, string $recipient, string $token, string $phpIni): array
{
    $worker = __DIR__ . '/phase3b2-parallel-worker.php';
    $children = [];
    for ($index = 0; $index < 8; $index++) {
        $command = [PHP_BINARY, '-c', $phpIni, $worker, (string) $documentId, $recipient, 'en', $token, '1'];
        $pipes = [];
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 4));
        if (!is_resource($process)) {
            throw new RuntimeException('Paralleler Versandworker konnte nicht gestartet werden.');
        }
        fclose($pipes[0]);
        $children[] = ['process' => $process, 'pipes' => $pipes];
    }

    $results = [];
    foreach ($children as $child) {
        $stdout = stream_get_contents($child['pipes'][1]);
        $stderr = stream_get_contents($child['pipes'][2]);
        fclose($child['pipes'][1]);
        fclose($child['pipes'][2]);
        $exitCode = proc_close($child['process']);
        if ($exitCode !== 0) {
            throw new RuntimeException('Paralleler Versandworker fehlgeschlagen: ' . trim((string) $stderr));
        }
        $lines = preg_split('/\r\n|\r|\n/', trim((string) $stdout));
        $result = json_decode((string) end($lines), true);
        phase3b2Assert(is_array($result) && isset($result['status']), 'Paralleler Worker lieferte kein Ergebnis.');
        $results[] = $result['status'];
    }

    return $results;
}

$store = new Krone_Invoice_Store();
$store->ensureTables();
$integrity = new Krone_Invoice_Integrity($store);
$archiveRoot = $integrity->archiveRoot();
$issued = (array) $wpdb->get_results(
    "SELECT * FROM {$wpdb->prefix}krone_invoice_documents
     WHERE status='issued' AND invoice_number LIKE 'TST-%' AND pdf_relative_path IS NOT NULL
     ORDER BY id LIMIT 1",
    ARRAY_A
);
phase3b2Assert((bool) $issued, 'Kein vorhandener synthetischer Testbeleg für Versandtests verfügbar.');
$sourceDocument = $issued[0];
$baselineSnapshot = phase3b2Snapshot();
$counterTable = $wpdb->prefix . 'krone_invoice_number_counter';
$baselineCounters = (array) $wpdb->get_results("SELECT invoice_prefix,last_value FROM {$counterTable} ORDER BY invoice_prefix", ARRAY_A);
$mailpitBefore = phase3b2ApiJson('/api/v1/info');
phase3b2Assert(($mailpitBefore['Version'] ?? '') === 'v1.24.1', 'LocalWP Mailpit-Version konnte nicht bestätigt werden.');
$mailpitAcceptedBefore = (int) ($mailpitBefore['RuntimeStats']['SMTPAccepted'] ?? -1);
$mailpitMessagesBefore = phase3b2ApiJson('/api/v1/messages?limit=100');
$mailpitBaselineIds = array_fill_keys(array_map('strval', array_column($mailpitMessagesBefore['messages'] ?? [], 'ID')), true);
$admin = new Krone_Invoice_Admin($store);
$originalTemplates = get_option('krone_invoice_mail_templates', false);
$temporaryDocumentId = 0;
$temporaryFile = '';

try {
    $prefix = 'TST-3B2-' . strtoupper(substr(bin2hex(random_bytes(5)), 0, 10));
    $archiveCopy = 'test/' . strtolower($prefix) . '-source.pdf';
    $sourcePath = $archiveRoot . '/' . str_replace('/', DIRECTORY_SEPARATOR, (string) $sourceDocument['pdf_relative_path']);
    $temporaryFile = $archiveRoot . '/' . str_replace('/', DIRECTORY_SEPARATOR, $archiveCopy);
    if (!copy($sourcePath, $temporaryFile)) {
        throw new RuntimeException('Synthetische PDF-Testkopie konnte nicht erstellt werden.');
    }
    $originalTestPdf = file_get_contents($temporaryFile);
    if (!is_string($originalTestPdf)) {
        throw new RuntimeException('Synthetische PDF-Testkopie konnte nicht gelesen werden.');
    }
    $temporaryDocumentId = phase3b2AddTestDocument($sourceDocument, $prefix, $archiveCopy);
    $testDocument = $store->byId($temporaryDocumentId);

    $realMailer = new Krone_Invoice_Mailer($store, $integrity);
    $customSettings = $realMailer->sanitizeSettings([
        'subject_de' => 'Beleg {invoice_number} – Hotel Krone',
        'body_de' => "Hallo {customer_name},\nIhre Nummer ist {invoice_number} vom {issue_date}.",
        'subject_en' => 'Invoice {invoice_number} – Hotel Krone',
        'body_en' => "Hello {customer_name},\nInvoice {invoice_number} dated {issue_date}.",
    ]);
    update_option('krone_invoice_mail_templates', $customSettings, false);
    $customPreview = $realMailer->preview($testDocument, 'preview@example.test', 'en');
    phase3b2Assert($customPreview['subject'] === 'Invoice ' . $testDocument['invoice_number'] . ' – Hotel Krone', 'Konfigurierbarer englischer Betreff wurde nicht eingesetzt.');
    phase3b2Assert(strpos($customPreview['body'], 'Hello Synthetischer Testkunde') !== false, 'Konfigurierbarer englischer Nachrichtentext wurde nicht eingesetzt.');
    phase3b2Assert(strpos($customPreview['html'], 'Invoice ' . $testDocument['invoice_number']) !== false, 'Konfigurierbarer Text fehlt in der HTML-Vorschau.');
    $defaultSettings = $realMailer->sanitizeSettings([
        'subject_de' => 'Ihre Rechnung {invoice_number} – Hotel Krone',
        'body_de' => "Guten Tag {customer_name},\n\nanbei erhalten Sie Ihre Rechnung {invoice_number}.\n\nFreundliche Grüße\nHotel Krone",
        'subject_en' => 'Your invoice {invoice_number} – Hotel Krone',
        'body_en' => "Hello {customer_name},\n\nplease find your invoice {invoice_number} attached.\n\nKind regards,\nHotel Krone",
    ]);
    update_option('krone_invoice_mail_templates', $defaultSettings, false);
    $previewToken = phase3b2TestToken('changed-preview');
    $previewSnapshot = $realMailer->preview($testDocument, 'preview-change@example.test', 'de');
    $queuedPreview = $store->createMailJob([
        'document_id' => (int) $testDocument['id'],
        'purpose' => 'test_send',
        'idempotency_key' => hash('sha256', $previewToken),
        'recipient_email' => 'preview-change@example.test',
        'recipient_source' => 'manual_test_override',
        'language' => 'de',
        'subject' => $previewSnapshot['subject'],
        'message_hash' => $previewSnapshot['content_hash'],
        'created_by' => 0,
    ]);
    $changedSettings = $defaultSettings;
    $changedSettings['body_de'] .= "\nGeänderter Nachrichtentext.";
    update_option('krone_invoice_mail_templates', $changedSettings, false);
    $previewGuardTransport = new Krone_Phase3b2_Test_Transport();
    $previewGuard = (new Krone_Invoice_Mailer($store, $integrity, $previewGuardTransport))->requestSend(
        (int) $testDocument['id'],
        'preview-change@example.test',
        'de',
        $previewToken,
        0
    );
    update_option('krone_invoice_mail_templates', $defaultSettings, false);
    phase3b2Assert($queuedPreview['status'] === 'queued', 'Vorschaugebundener Auftrag wurde nicht eingereiht.');
    phase3b2Assert($previewGuard['status'] === 'blocked' && $previewGuard['last_error_code'] === 'message_changed_after_preview', 'Geänderter Inhalt nach Vorschau wurde nicht blockiert.');
    phase3b2Assert($previewGuardTransport->calls === 0, 'Mailer wurde trotz geänderter Vorschau aufgerufen.');

    $successfulToken = phase3b2TestToken('single-success');
    $accepted = $realMailer->requestSend(
        (int) $testDocument['id'],
        'single@example.test',
        'de',
        $successfulToken,
        0
    );
    phase3b2Assert(
        $accepted['status'] === 'accepted_by_mailer',
        'Einzelversand an Mailpit wurde nicht angenommen: ' . $accepted['status'] . ' ' . ($accepted['last_error_code'] ?? '') . ' ' . ($accepted['last_error_message'] ?? '')
    );
    $repeated = $realMailer->requestSend(
        (int) $testDocument['id'],
        'single@example.test',
        'de',
        $successfulToken,
        0
    );
    phase3b2Assert((int) $repeated['id'] === (int) $accepted['id'] && $repeated['status'] === 'accepted_by_mailer', 'Identische Anfrage war nicht idempotent.');

    $parallelToken = phase3b2TestToken('parallel-eight');
    $parallelStatuses = phase3b2RunParallel(
        (int) $testDocument['id'],
        'parallel@example.test',
        $parallelToken,
        (string) php_ini_loaded_file()
    );
    phase3b2Assert(count($parallelStatuses) === 8, 'Acht parallele Versandanforderungen wurden nicht abgeschlossen.');
    phase3b2Assert(count(array_filter($parallelStatuses, static function ($status) { return $status === 'accepted_by_mailer'; })) >= 1, 'Kein paralleler Auftrag wurde angenommen.');
    $parallelJob = $store->mailJobByRequest(
        (int) $testDocument['id'],
        'manual_resend',
        hash('sha256', $parallelToken)
    );
    phase3b2Assert($parallelJob && (int) $parallelJob['attempt_count'] === 1, 'Parallele identische Anforderungen starteten mehr als einen Versuch.');

    $recipientTransport = new Krone_Phase3b2_Test_Transport();
    $blockedMailer = new Krone_Invoice_Mailer($store, $integrity, $recipientTransport);
    $missingRecipient = $blockedMailer->requestSend(
        (int) $testDocument['id'],
        '',
        'de',
        phase3b2TestToken('missing-recipient'),
        0,
        true
    );
    $invalidRecipient = $blockedMailer->requestSend(
        (int) $testDocument['id'],
        'not-an-email',
        'en',
        phase3b2TestToken('invalid-recipient'),
        0,
        true
    );
    $externalRecipient = $blockedMailer->requestSend(
        (int) $testDocument['id'],
        'outside@example.com',
        'de',
        phase3b2TestToken('external-recipient'),
        0,
        true
    );
    phase3b2Assert($missingRecipient['status'] === 'blocked' && $missingRecipient['last_error_code'] === 'recipient_not_allowed', 'Fehlender Empfänger wurde nicht blockiert.');
    phase3b2Assert($invalidRecipient['status'] === 'blocked' && $invalidRecipient['last_error_code'] === 'recipient_not_allowed', 'Ungültiger Empfänger wurde nicht blockiert.');
    phase3b2Assert($externalRecipient['status'] === 'blocked' && $externalRecipient['last_error_code'] === 'recipient_not_allowed', 'Empfänger außerhalb example.test wurde nicht blockiert.');
    phase3b2Assert($recipientTransport->calls === 0, 'Mailer wurde bei fehlendem/ungültigem Empfänger aufgerufen.');

    $store->updateDocument($temporaryDocumentId, ['pdf_relative_path' => 'test/' . strtolower($prefix) . '-missing.pdf']);
    $missingPdf = $realMailer->requestSend(
        $temporaryDocumentId,
        'missing-pdf@example.test',
        'de',
        phase3b2TestToken('missing-pdf'),
        0
    );
    phase3b2Assert($missingPdf['status'] === 'blocked' && $missingPdf['last_error_code'] === 'pdf_integrity_failed', 'Fehlendes PDF wurde nicht blockiert.');

    $store->updateDocument($temporaryDocumentId, ['pdf_relative_path' => $archiveCopy]);
    $corruptBytes = file_get_contents($temporaryFile);
    if (!is_string($corruptBytes) || file_put_contents($temporaryFile, $corruptBytes . "\nTAMPERED") === false) {
        throw new RuntimeException('Manipulierte PDF-Testkopie konnte nicht erzeugt werden.');
    }
    $manipulatedPdf = $realMailer->requestSend(
        $temporaryDocumentId,
        'tampered-pdf@example.test',
        'de',
        phase3b2TestToken('manipulated-pdf'),
        0,
        true
    );
    phase3b2Assert($manipulatedPdf['status'] === 'blocked' && $manipulatedPdf['last_error_code'] === 'pdf_integrity_failed', 'Manipuliertes PDF wurde nicht blockiert.');
    if (file_put_contents($temporaryFile, $originalTestPdf) === false) {
        throw new RuntimeException('Test-PDF konnte nach dem Manipulationstest nicht wiederhergestellt werden.');
    }

    $unissuedPrefix = $prefix . '-PENDING';
    $unissued = phase3b2AddTestDocument($testDocument, $unissuedPrefix, null);
    $store->updateDocument($unissued, ['status' => 'number_reserved']);
    $unissuedResult = $realMailer->requestSend(
        $unissued,
        'unissued@example.test',
        'de',
        phase3b2TestToken('unissued'),
        0
    );
    phase3b2Assert($unissuedResult['status'] === 'blocked' && $unissuedResult['last_error_code'] === 'document_not_test_issued', 'Nicht ausgestellter Beleg wurde nicht blockiert.');
    phase3b2CleanupDocument($unissued);

    $failureTransport = new Krone_Phase3b2_Test_Transport([
        ['status' => 'failed', 'error_code' => 'smtp_rejected', 'message' => 'Eindeutige SMTP-Ablehnung.', 'response' => 'SMTP 550'],
        ['status' => 'accepted_by_mailer', 'message_id' => '<retry@example.test>', 'response' => 'SMTP 250', 'message' => 'Angenommen.'],
    ]);
    $retryMailer = new Krone_Invoice_Mailer($store, $integrity, $failureTransport);
    $failed = $retryMailer->requestSend(
        (int) $testDocument['id'],
        'retry@example.test',
        'de',
        phase3b2TestToken('controlled-retry'),
        0,
        true
    );
    phase3b2Assert($failed['status'] === 'failed', 'Eindeutiger Mailerfehler ergab nicht failed.');
    $retryAttempts = $store->mailAttemptsForJob((int) $failed['id']);
    $wpdb->query($wpdb->prepare(
        "UPDATE {$wpdb->prefix}krone_invoice_mail_attempts SET finished_at=DATE_SUB(UTC_TIMESTAMP(), INTERVAL 61 SECOND) WHERE id=%d",
        (int) $retryAttempts[0]['id']
    ));
    $retried = $retryMailer->retryFailed((int) $failed['id'], 0);
    phase3b2Assert($retried['status'] === 'accepted_by_mailer', 'Kontrollierter Wiederholungsversuch wurde nicht angenommen.');
    phase3b2Assert(count($store->mailAttemptsForJob((int) $failed['id'])) === 2, 'Retry hat keinen separaten Versuchseintrag erzeugt.');

    $unknownTransport = new Krone_Phase3b2_Test_Transport([
        ['status' => 'unknown', 'error_code' => 'smtp_result_unknown', 'message' => 'Unklarer Ausgang.'],
        ['status' => 'accepted_by_mailer', 'message_id' => '<deliberate@example.test>', 'response' => 'SMTP 250', 'message' => 'Angenommen.'],
    ]);
    $unknownMailer = new Krone_Invoice_Mailer($store, $integrity, $unknownTransport);
    $unknownToken = phase3b2TestToken('unknown-result');
    $unknown = $unknownMailer->requestSend((int) $testDocument['id'], 'unknown@example.test', 'de', $unknownToken, 0, true);
    phase3b2Assert($unknown['status'] === 'unknown', 'Unklarer Mailerzustand wurde nicht als unknown gespeichert.');
    $sameUnknown = $unknownMailer->requestSend((int) $testDocument['id'], 'unknown@example.test', 'de', $unknownToken, 0, true);
    phase3b2Assert($sameUnknown['status'] === 'unknown' && $unknownTransport->calls === 1, 'Unklarer Zustand wurde automatisch wiederholt.');
    $deliberate = $unknownMailer->requestSend(
        (int) $testDocument['id'],
        'unknown@example.test',
        'en',
        phase3b2TestToken('deliberate-resend'),
        0,
        true
    );
    phase3b2Assert($deliberate['status'] === 'accepted_by_mailer' && $unknownTransport->calls === 2, 'Bewusst angeforderter Neuversand ist fehlgeschlagen.');

    $abortTransport = new Krone_Phase3b2_Test_Transport([], true);
    $abortMailer = new Krone_Invoice_Mailer($store, $integrity, $abortTransport);
    $abortToken = phase3b2TestToken('process-abort');
    try {
        $abortMailer->requestSend((int) $testDocument['id'], 'abort@example.test', 'de', $abortToken, 0, true);
        throw new RuntimeException('Simulierter Prozessabbruch wurde nicht ausgelöst.');
    } catch (RuntimeException $exception) {
        phase3b2Assert(strpos($exception->getMessage(), 'Simulierter Prozessabbruch') !== false, 'Unerwarteter Fehler beim Abbruchtest.');
    }
    $abortedJob = $store->mailJobByRequest((int) $testDocument['id'], 'manual_resend', hash('sha256', $abortToken));
    phase3b2Assert($abortedJob && $abortedJob['status'] === 'sending', 'Abbruch hat keinen aktiven Lease hinterlassen.');
    $wpdb->update($wpdb->prefix . 'krone_invoice_mail_jobs', ['lease_expires_at' => gmdate('Y-m-d H:i:s', time() - 1)], ['id' => (int) $abortedJob['id']]);
    phase3b2Assert($abortMailer->recoverExpiredLeases() === 1, 'Abgelaufener Versand-Lease wurde nicht erkannt.');
    $recoveredUnknown = $store->mailJobById((int) $abortedJob['id']);
    phase3b2Assert($recoveredUnknown['status'] === 'unknown', 'Abbruch während des Versands wurde nicht zu unknown.');
    $sameAborted = $abortMailer->requestSend((int) $testDocument['id'], 'abort@example.test', 'de', $abortToken, 0, true);
    phase3b2Assert($sameAborted['status'] === 'unknown' && $abortTransport->calls === 1, 'Abgebrochener Versuch wurde automatisch wiederholt.');

    $smtpAcceptedAfter = (int) (phase3b2ApiJson('/api/v1/info')['RuntimeStats']['SMTPAccepted'] ?? -1);
    phase3b2Assert($smtpAcceptedAfter === $mailpitAcceptedBefore + 2, 'Mailpit nahm nicht exakt eine Einzel- und eine Parallel-Nachricht an.');
    $messages = phase3b2ApiJson('/api/v1/messages?limit=100');
    phase3b2Assert((int) ($messages['total'] ?? 0) >= 2, 'Mailpit zeigt die beiden Testnachrichten nicht an.');
    $messageRows = $messages['messages'] ?? [];
    foreach ($messageRows as $messageRow) {
        if (isset($mailpitBaselineIds[(string) ($messageRow['ID'] ?? '')])) {
            continue;
        }
        foreach ((array) ($messageRow['To'] ?? []) as $address) {
            phase3b2Assert(preg_match('/@example\.test$/i', (string) ($address['Address'] ?? '')) === 1, 'Ein während des Tests neu angenommener Mailpit-Empfänger liegt außerhalb der lokalen Test-Domain.');
        }
    }
    $newMessageRows = array_values(array_filter($messageRows, static function (array $messageRow) use ($mailpitBaselineIds): bool {
        return !isset($mailpitBaselineIds[(string) ($messageRow['ID'] ?? '')]);
    }));
    phase3b2Assert(count($newMessageRows) >= 2, 'Die während des Tests neu angenommenen Mailpit-Nachrichten fehlen.');
    $singleEvidence = phase3b2VerifyMail(
        $newMessageRows,
        'single@example.test',
        'Ihre Rechnung ' . $testDocument['invoice_number'] . ' – Hotel Krone',
        $testDocument
    );
    $parallelEvidence = phase3b2VerifyMail(
        $newMessageRows,
        'parallel@example.test',
        'Your invoice ' . $testDocument['invoice_number'] . ' – Hotel Krone',
        $testDocument
    );
    $unauthorizedRejected = false;
    wp_set_current_user(0);
    add_filter('wp_die_handler', static function () {
        return static function ($message) {
            throw new RuntimeException((string) $message);
        };
    });
    try {
        $admin->render();
    } catch (RuntimeException $exception) {
        $unauthorizedRejected = strpos($exception->getMessage(), 'Keine Berechtigung') !== false;
    }
    phase3b2Assert($unauthorizedRejected, 'Nicht berechtigter Archiv-/Versandzugriff wurde nicht blockiert.');

    if ($temporaryDocumentId > 0) {
        phase3b2CleanupDocument($temporaryDocumentId);
        $temporaryDocumentId = 0;
    }
    if ($temporaryFile !== '' && is_file($temporaryFile) && !unlink($temporaryFile)) {
        throw new RuntimeException('Temporäre manipulierte Test-PDF konnte nicht entfernt werden.');
    }
    $temporaryFile = '';

    $afterSnapshot = phase3b2Snapshot();
    phase3b2Assert($afterSnapshot === $baselineSnapshot, 'Testversand hat Rechnungsnummer, Snapshot oder PDF-Hash eines bestehenden Belegs verändert.');
    $afterCounters = (array) $wpdb->get_results("SELECT invoice_prefix,last_value FROM {$counterTable} ORDER BY invoice_prefix", ARRAY_A);
    phase3b2Assert($afterCounters === $baselineCounters, 'Testversand hat Rechnungsnummern-Counter verändert.');
    echo "Mailpit evidence: " . wp_json_encode([$singleEvidence, $parallelEvidence]) . PHP_EOL;
    echo "Phase 3b.2 tests passed: single send, idempotency, 8-way concurrency, local-only recipient validation, PDF integrity, explicit retry/resend, unknown/abort recovery, Mailpit content and attachment hash.\n";
} finally {
    if ($temporaryDocumentId > 0) {
        phase3b2CleanupDocument($temporaryDocumentId);
    }
    if ($temporaryFile !== '' && is_file($temporaryFile)) {
        unlink($temporaryFile);
    }
    if ($originalTemplates === false) {
        delete_option('krone_invoice_mail_templates');
    } else {
        update_option('krone_invoice_mail_templates', $originalTemplates, false);
    }
}
