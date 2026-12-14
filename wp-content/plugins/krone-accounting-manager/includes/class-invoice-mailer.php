<?php

declare(strict_types=1);

require_once __DIR__ . '/class-invoice-integrity.php';
require_once __DIR__ . '/class-invoice-mail-template.php';
require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';
require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
require_once ABSPATH . WPINC . '/PHPMailer/SMTP.php';

interface Krone_Invoice_Mail_Transport
{
    public function send(array $message, string $pdfPath, string $expectedHash, int $expectedBytes): array;
}

require_once __DIR__.'/class-production-mail.php';
require_once __DIR__.'/class-mail-recipient.php';

final class Krone_Invoice_Mailer
{
    private $store;
    private $integrity;
    private $transport;

    public function __construct(
        Krone_Invoice_Store $store,
        ?Krone_Invoice_Integrity $integrity = null,
        ?Krone_Invoice_Mail_Transport $transport = null
    ) {
        $this->store = $store;
        $this->integrity = $integrity ?: new Krone_Invoice_Integrity($store);
        $this->transport = Krone_Accounting_Profile::mode()==='production'
            ? new Krone_Production_Mail() : ($transport ?: new Krone_Mailpit_Transport());
        if (Krone_Accounting_Profile::mode()==='local' && Krone_Accounting_Profile::cliTest() && defined('KRONE_TEST_MAIL_PREFIX')) {
            $this->transport=apply_filters('krone_test_transport',$this->transport);
        }
    }

    public function settings(): array
    {
        $saved = get_option('krone_invoice_mail_templates', []);
        if (!is_array($saved)) {
            $saved = [];
        }

        return [
            'subject_de' => $this->setting($saved, 'subject_de', 'Ihre Rechnung {invoice_number} – Hotel Krone'),
            'body_de' => $this->setting($saved, 'body_de', "Guten Tag {customer_name},\n\nanbei erhalten Sie Ihre Rechnung {invoice_number}.\n\nFreundliche Grüße\nHotel Krone"),
            'subject_en' => $this->setting($saved, 'subject_en', 'Your invoice {invoice_number} – Hotel Krone'),
            'body_en' => $this->setting($saved, 'body_en', "Hello {customer_name},\n\nplease find your invoice {invoice_number} attached.\n\nKind regards,\nHotel Krone"),
        ];
    }

    public function sanitizeSettings(array $values): array
    {
        $settings = [];
        foreach (['subject_de', 'subject_en'] as $key) {
            $value = sanitize_text_field((string) ($values[$key] ?? ''));
            if ($value === '' || strlen($value) > 200) {
                throw new DomainException('Betreffzeilen dürfen nicht leer sein und höchstens 200 Zeichen enthalten.');
            }
            $settings[$key] = $value;
        }
        foreach (['body_de', 'body_en'] as $key) {
            $value = sanitize_textarea_field((string) ($values[$key] ?? ''));
            if ($value === '' || strlen($value) > 4000) {
                throw new DomainException('Nachrichtentexte dürfen nicht leer sein und höchstens 4.000 Zeichen enthalten.');
            }
            $settings[$key] = $value;
        }
        foreach ($settings as $value) {
            if (preg_match('/\{(?!customer_name\}|invoice_number\}|issue_date\})[^{}]*\}/', $value)) {
                throw new DomainException('Es ist ein nicht unterstützter E-Mail-Platzhalter enthalten.');
            }
        }

        return $settings;
    }

    public static function token(string $hash, ?string $token=null): string
    {
        $prefix=$token===null ? time().'.'.wp_generate_uuid4() : substr($token,0,47);
        $signed=$prefix.'.'.hash_hmac('sha256',$prefix.'|'.get_current_user_id().'|'.$hash,wp_salt('nonce'));
        $created=(int)explode('.',$prefix,2)[0];
        if ($token!==null && (!hash_equals($signed,$token) || time()-$created>900 || $created>time())) {
            throw new DomainException('Bitte die Versandvorschau nach 15 Minuten erneuern.');
        }
        return $signed;
    }

    private function approval(array $document,int $review): string
    {
        global $wpdb;
        $note=json_decode((string)$wpdb->get_var($wpdb->prepare(
            "SELECT event_message FROM {$wpdb->prefix}krone_invoice_audit WHERE id=%d AND booking_id=%d AND event_type='payment_review'",
            $review,$document['booking_id'])),true);
        if (empty($note['hash']) || ($note['expires'] ?? 0)<=Krone_Payment_Review::now()) throw new DomainException('Quellenabgleich erneuern.');
        unset($note['expires']);
        return hash('sha256',serialize([$note,Krone_Invoice_Store::dataHash($document)]));
    }

    private function review(array $document,array $message): int
    {
        if (Krone_Payment_Review::active() && empty($message['approval'])) {
            throw new DomainException('Altauftrag ohne Freigabe. Neue Vorschau erforderlich.');
        }
        Krone_Mail_Recipient::check($document,$message['recipient'] ?? '');
        $review=Krone_Payment_Review::mail($document);
        if ($review && !hash_equals($this->approval($document,$review),$message['approval'] ?? '')) {
            throw new DomainException('Versandfreigabe veraltet. Beleg und Nachweise prüfen.');
        }
        return $review;
    }

    public function resume(int $id,int $actor): array
    {
        Krone_Accounting_Profile::check('mail');
        $job=$this->store->mailJobById($id);
        if (!current_user_can('manage_options') || !$job || $job['status']!=='blocked' || $job['last_error_code']!=='payment_review') {
            throw new DomainException('Freigabe nicht möglich.');
        }
        $document=$this->store->byId((int)$job['document_id']);
        Krone_Accounting_Profile::document($document ?? []);
        $message=json_decode($job['message_snapshot'],true);
        if (!is_array($message) || !hash_equals($job['message_hash'],Krone_Invoice_Mail_Template::hash($message))
            || $message['recipient']!==$job['recipient_email'] || $this->integrity->check($document)['result']!=='ok') {
            throw new DomainException('Auftrag oder PDF geändert.');
        }
        $this->review($document,$message);
        $job['previous_id']=$id;
        $job['idempotency_key']=hash('sha256','resume|'.$id);
        $job['created_by']=$actor;
        $job['recipient_source']='review_resume';
        $next=$this->store->createMailJob($job);
        return $this->dispatch((int)$next['id'],$actor);
    }

    public function preview(array $document, string $recipient, string $language): array
    {
        Krone_Accounting_Profile::check('mail');
        Krone_Mail_Recipient::check($document,$recipient);
        $templates = new Krone_Invoice_Mail_Template();
        $review = Krone_Payment_Review::mail($document);
        $preview = $templates->render($document, $recipient, $templates->language($document, $language));
        if ($review) {
            $preview['payment_review_id'] = $review;
            $preview['approval']=$this->approval($document,$review);
            $preview['content_hash'] = Krone_Invoice_Mail_Template::hash($preview);
        }
        return $preview;
    }

    private function legacyPreview(array $document, string $recipient, string $language): array
    {
        $language = $language === 'en' ? 'en' : 'de';
        $settings = $this->settings();
        $customer = json_decode((string) ($document['customer_snapshot'] ?? ''), true);
        $customerName = is_array($customer) ? trim((string) ($customer['name'] ?? $customer['company'] ?? '')) : '';
        if ($customerName === '') {
            $customerName = $language === 'en' ? 'Guest' : 'Gast';
        }

        $values = [
            'customer_name' => $customerName,
            'invoice_number' => (string) ($document['invoice_number'] ?? ''),
            'issue_date' => (string) ($document['issue_date'] ?? ''),
        ];
        $subject = strtr($settings['subject_' . $language], $this->tokens($values));
        $body = strtr($settings['body_' . $language], $this->tokens($values));
        $html = '<!doctype html><html lang="' . esc_attr($language) . '"><body style="margin:0;background:#f4f1eb;color:#28231f;font-family:Arial,sans-serif">'
            . '<div style="max-width:640px;margin:24px auto;background:#fff;border:1px solid #ded8ce">'
            . '<div style="padding:20px 28px;background:#563b2d;color:#fff;font-size:20px;font-weight:bold">Hotel Krone</div>'
            . '<div style="padding:26px 28px;font-size:15px;line-height:1.6">' . wpautop(esc_html($body)) . '</div>'
            . '<div style="padding:14px 28px;background:#f8f6f2;color:#6b6259;font-size:12px">Hotel Krone · Waldaschaff</div>'
            . '</div></body></html>';
        $hashInput = wp_json_encode([
            'recipient' => trim($recipient),
            'language' => $language,
            'subject' => $subject,
            'body' => $body,
            'html' => $html,
            'from_name' => 'Hotel Krone',
            'from_email' => 'rechnung@example.test',
            'filename' => sanitize_file_name((string) ($document['invoice_number'] ?? 'invoice') . '.pdf'),
            'pdf_sha256' => $document['pdf_sha256'] ?? '',
            'pdf_bytes' => $document['pdf_bytes'] ?? 0,
        ]);
        if (!is_string($hashInput)) {
            throw new RuntimeException('E-Mail-Vorschau konnte nicht sicher serialisiert werden.');
        }

        return [
            'recipient' => trim($recipient),
            'language' => $language,
            'subject' => $subject,
            'body' => $body,
            'html' => $html,
            'from_name' => 'Hotel Krone',
            'from_email' => 'rechnung@example.test',
            'filename' => sanitize_file_name((string) ($document['invoice_number'] ?? 'invoice') . '.pdf'),
            'content_hash' => hash('sha256', $hashInput),
        ];
    }

    public function requestSend(
        int $documentId,
        string $recipient,
        string $language,
        string $requestToken,
        int $actorId,
        bool $deliberateResend = false,
        ?string $expectedHash = null
    ): array {
        Krone_Accounting_Profile::check('mail');
        $token = trim($requestToken);
        if ($documentId <= 0 || !preg_match('/^[A-Za-z0-9._-]{16,128}$/D', $token)) {
            throw new DomainException('Ungültige Versandanforderung.');
        }
        $target = $this->store->byId($documentId) ?? [];
        Krone_Accounting_Profile::document($target);
        $language = (new Krone_Invoice_Mail_Template())->language($target, $language);
        $purpose = $deliberateResend ? 'manual_resend' : (Krone_Accounting_Profile::mode()==='production'?'invoice_send':'test_send');
        $key = hash('sha256', $token);
        if ($deliberateResend && !current_user_can('manage_options') && !Krone_Accounting_Profile::cliTest()) throw new DomainException('Neuversand gesperrt.');
        $recipient = trim($recipient);
        Krone_Mail_Recipient::check($target,$recipient);
        $existing = $this->store->mailJobByRequest($documentId, $purpose, $key);
        if ($existing) {
            if ($existing['recipient_email'] !== $recipient || $existing['language'] !== $language) {
                throw new DomainException('Der Idempotenzschlüssel wurde bereits mit anderen Versanddaten verwendet.');
            }
            if ($existing['status'] === 'queued') {
                if ($expectedHash !== null && !hash_equals((string) $existing['message_hash'], $expectedHash)) {
                    throw new DomainException('Der bereits eingereihte Auftrag enthält eine andere eingefrorene Vorschau.');
                }
                return $this->dispatch((int) $existing['id'], $actorId);
            }
            return $existing;
        }
        $latest = $this->store->latestMailJob($documentId);
        if ($latest && $latest['status'] === 'queued') {
            if ($latest['recipient_email'] !== $recipient || $latest['language'] !== $language) {
                throw new DomainException('Für diesen Beleg ist bereits ein Versandauftrag mit anderen Versanddaten eingereiht.');
            }
            if ($expectedHash !== null && !hash_equals((string) $latest['message_hash'], $expectedHash)) {
                throw new DomainException('Der bereits eingereihte Auftrag enthält eine andere eingefrorene Vorschau.');
            }
            return $this->dispatch((int) $latest['id'], $actorId);
        }
        if ($latest && $latest['status'] === 'sending') {
            throw new DomainException('Für diesen Beleg läuft bereits ein einzelner Versandversuch.');
        }
        if ($latest && in_array($latest['status'], ['accepted_by_mailer', 'unknown'], true) && !$deliberateResend) {
            throw new DomainException('Ein vorheriger Versand wurde angenommen oder ist unklar. Ein Neuversand muss ausdrücklich bestätigt werden.');
        }
        if ($latest && $latest['status'] === 'failed' && !$deliberateResend) {
            if ((int) $latest['attempt_count'] < 3) {
                throw new DomainException('Für diesen Fehler ist zuerst der kontrollierte Wiederholungsversuch zu verwenden.');
            }
            throw new DomainException('Die Retry-Grenze ist erreicht. Ein weiterer Versand muss ausdrücklich als Neuversand bestätigt werden.');
        }

        $document = $this->store->byId($documentId);
        $preview = $document ? $this->preview($document, $recipient, $language) : null;
        if ($expectedHash !== null && (!$preview || !hash_equals($preview['content_hash'], $expectedHash))) {
            throw new DomainException('Die Vorlage hat sich seit der Vorschau geändert.');
        }
        $job = $this->store->createMailJob([
            'document_id' => $documentId,
            'purpose' => $purpose,
            'idempotency_key' => $key,
            'recipient_email' => $recipient,
            'recipient_source' => Krone_Accounting_Profile::mode()==='regression' ? 'manual_test_override' : 'vbo',
            'previous_id'=>(int)($latest['id'] ?? 0),
            'language' => $language,
            'subject' => $preview ? $preview['subject'] : '',
            'message_hash' => $preview ? $preview['content_hash'] : '',
            'message_snapshot' => $preview ? wp_json_encode($preview, JSON_THROW_ON_ERROR) : null,
            'created_by' => max(0, $actorId),
        ]);
        if ($job['recipient_email'] !== $recipient || $job['language'] !== $language) {
            throw new DomainException('Der Idempotenzschlüssel wurde bereits mit anderen Versanddaten verwendet.');
        }
        if ($job['status'] !== 'queued') {
            return $job;
        }

        if ($document) {
            $event = $deliberateResend ? 'mail_resend_requested' : 'mail_queued';
            $description = $deliberateResend ? 'Bewusster Neuversand an ' : 'Versand an ';
            $this->store->audit($documentId, (int) $document['booking_id'], $event, $description . $recipient . ' angefordert.', $actorId);
        }

        return $this->dispatch((int) $job['id'], $actorId);
    }

    public function queueOnly(
        int $documentId,
        string $recipient,
        string $language,
        string $requestToken,
        int $actorId
    ): array {
        Krone_Accounting_Profile::check('mail');
        $local=Krone_Accounting_Profile::mode()!=='production';
        $purpose=$local?'test_send':'invoice_send';
        $token = trim($requestToken);
        $recipient = trim($recipient);

        if ($documentId <= 0 || !preg_match('/^[A-Za-z0-9._-]{16,128}$/D', $token)
            || !is_email($recipient) || (Krone_Accounting_Profile::mode()!=='local' && $local!==(bool)preg_match('/@example\.test$/iD', $recipient))) {
            throw new DomainException('Ungültige lokale Versandübergabe.');
        }

        $document = $this->store->byId($documentId);
        if (!$document || $document['status'] !== 'issued'
            || $local!==(bool)preg_match('/^TST-[A-Z0-9._-]+$/D', (string) $document['invoice_number'])) {
            throw new DomainException('Nur ausgestellte lokale Testbelege dürfen in die Warteschlange übernommen werden.');
        }
        Krone_Accounting_Profile::document($document);
        $integrity = $this->integrity->check($document);
        if (($integrity['result'] ?? '') !== 'ok') {
            throw new DomainException('Die Versandübergabe wurde wegen fehlgeschlagener PDF-Integrität blockiert.');
        }

        $language = (new Krone_Invoice_Mail_Template())->language($document, $language);
        $key = hash('sha256', $token);
        $existing = $this->store->mailJobByRequest($documentId, $purpose, $key);
        if ($existing) {
            if ($existing['recipient_email'] !== $recipient || $existing['language'] !== $language) {
                throw new DomainException('Der Queue-Idempotenzschlüssel wurde bereits mit anderen Versanddaten verwendet.');
            }
            return $existing;
        }
        $preview = $this->preview($document, $recipient, $language);
        $job = $this->store->createMailJob([
            'document_id' => $documentId,
            'purpose' => $purpose,
            'idempotency_key' => $key,
            'recipient_email' => $recipient,
            'recipient_source' => 'generator_handoff',
            'language' => $language,
            'subject' => $preview['subject'],
            'message_hash' => $preview['content_hash'],
            'message_snapshot' => wp_json_encode($preview, JSON_THROW_ON_ERROR),
            'created_by' => max(0, $actorId),
        ]);
        if ($job['recipient_email'] !== $recipient || $job['language'] !== $language
            || $job['message_hash'] !== $preview['content_hash']) {
            throw new DomainException('Der Queue-Idempotenzschlüssel wurde bereits mit anderen Versanddaten verwendet.');
        }
        if (!$existing && $job['status'] === 'queued') {
            $this->store->audit(
                $documentId,
                (int) $document['booking_id'],
                'mail_queued',
                'Generatorübergabe an Versandwarteschlange ohne Maileraufruf.',
                $actorId
            );
        }
        return $job;
    }

    public function retryFailed(int $jobId, int $actorId, int $maximumRetries = 2, int $minimumDelaySeconds = 60): array
    {
        Krone_Accounting_Profile::check('mail');
        $job = $this->store->mailJobById($jobId);
        if ($maximumRetries < 0 || $maximumRetries > 5
            || $minimumDelaySeconds < 60 || $minimumDelaySeconds > 604800
            || !$job || $job['status'] !== 'failed'
            || (int) $job['attempt_count'] >= 1 + $maximumRetries) {
            throw new DomainException('Nur eindeutige Fehler innerhalb des konfigurierten Wiederholungslimits können kontrolliert wiederholt werden.');
        }
        $document = $this->store->byId((int) $job['document_id']) ?? [];
        Krone_Accounting_Profile::document($document);
        $message = json_decode($job['message_snapshot'] ?? '{}', true);
        // For automatic retries dispatch records a stale review as blocked, removing it from the retry pool.
        if (!Krone_Invoice_Automation::sending()) $this->review($document,$message ?: []);
        if (!$this->store->requeueFailedMailJob($jobId, $minimumDelaySeconds, $maximumRetries)) {
            throw new DomainException('Der Mindestabstand seit dem letzten eindeutigen Fehler ist noch nicht erreicht.');
        }
        $this->store->audit((int) $job['document_id'], null, 'mail_retry_requested', 'Kontrollierter Versandwiederholungsversuch.', $actorId);

        return $this->dispatch($jobId, $actorId);
    }

    public function recoverExpiredLeases(): int
    {
        Krone_Accounting_Profile::check('mail');
        return $this->store->markExpiredMailJobsUnknown();
    }

    public function processQueuedBatch(
        int $batchLimit,
        bool $testMode,
        int $maximumRetries,
        int $minimumDelaySeconds
    ): array {
        Krone_Accounting_Profile::check('mail');
        Krone_Invoice_Automation::allowed('send');
        if (Krone_Payment_Review::active() && !Krone_Invoice_Automation::sending()) throw new DomainException('Versandlauf außerhalb des Dispatchers gesperrt.');
        if (Krone_Payment_Review::active() && ($batchLimit>3 || $maximumRetries>2 || $minimumDelaySeconds<900)) {
            throw new DomainException('Versandgrenzen überschritten.');
        }
        if ($batchLimit < 1 || $batchLimit > 50 || $maximumRetries < 0 || $maximumRetries > 5
            || $minimumDelaySeconds < 60 || $minimumDelaySeconds > 604800) {
            throw new DomainException('Ungültige Batch- oder Retry-Parameter für den Versandjob.');
        }

        $queued = $this->store->mailJobsByStatus('queued', $batchLimit);
        $failed = $maximumRetries > 0
            ? $this->store->retryableFailedMailJobs($batchLimit, $maximumRetries, $minimumDelaySeconds)
            : [];
        if ($testMode) {
            return [
                'mode' => 'dry_run',
                'queued' => count($queued),
                'retryable_failed' => count($failed),
                'processed' => 0,
                'results' => [],
            ];
        }

        $expired=$this->recoverExpiredLeases();
        $results = [];
        foreach ($queued as $job) {
            if (!Krone_Invoice_Automation::canStart()) break;
            $results[] = $this->processOneQueuedJob((int) $job['id']);
        }

        $remaining = max(0, $batchLimit - count($queued));
        if ($remaining > 0 && $maximumRetries > 0) {
            foreach ($failed as $job) {
                if ($remaining <= 0 || !Krone_Invoice_Automation::canStart()) {
                    break;
                }
                try {
                    $result = $this->retryFailed((int) $job['id'], 0, $maximumRetries, $minimumDelaySeconds);
                    $results[] = ['job_id' => (int) $job['id'], 'status' => (string) ($result['status'] ?? 'unknown')];
                } catch (Throwable $exception) {
                    $current = $this->store->mailJobById((int) $job['id']);
                    $results[] = [
                        'job_id' => (int) $job['id'],
                        'status' => (string) ($current['status'] ?? 'failed'),
                        'error' => $exception->getMessage(),
                    ];
                }
                $remaining--;
            }
        }

        $counts = ['accepted_by_mailer' => 0, 'failed' => 0, 'unknown' => 0, 'blocked' => 0, 'queued' => 0];
        $counts['unknown']+=$expired;
        $reasons=$expired ? ['Lease abgelaufen. Annahme prüfen.'] : [];
        foreach ($results as $result) {
            $status = (string) ($result['status'] ?? 'unknown');
            $counts[$status] = ($counts[$status] ?? 0) + 1;
            if ($status!=='accepted_by_mailer') {
                $row=$this->store->mailJobById((int)$result['job_id']);
                $reasons[]='Auftrag '.(int)$result['job_id'].' · '.($row['last_error_code'] ?? 'Historie prüfen');
            }
        }

        return [
            'mode' => 'send',
            'reasons'=>$reasons,
            'queued' => count($queued),
            'processed' => count($results),
            'counts' => $counts,
            'results' => $results,
        ];
    }

    private function processOneQueuedJob(int $jobId): array
    {
        try {
            $result = $this->dispatch($jobId, 0);
            return ['job_id' => $jobId, 'status' => (string) ($result['status'] ?? 'unknown')];
        } catch (Throwable $exception) {
            $job=$this->store->mailJobById($jobId);
            return ['job_id'=>$jobId,'status'=>($job['status'] ?? '')==='sending'?'unknown':'failed','error'=>'Versuchshistorie prüfen.'];
        }
    }

    private function dispatch(int $jobId, int $actorId): array
    {
        Krone_Accounting_Profile::check('mail');
        if (Krone_Invoice_Automation::generating()) throw new DomainException('Transport im Generatorlauf gesperrt.');
        Krone_Invoice_Automation::acquire(10);
        try {
            return $this->dispatchLocked($jobId,$actorId);
        } finally {
            Krone_Invoice_Automation::release();
        }
    }

    private function dispatchLocked(int $jobId,int $actorId): array
    {
        Krone_Accounting_Profile::check('mail');
        $this->recoverExpiredLeases();
        $job = $this->store->mailJobById($jobId);
        if (!$job || $job['status'] !== 'queued') {
            return $job ?: ['id' => $jobId, 'status' => 'blocked', 'last_error_code' => 'job_missing'];
        }

        $lease = wp_generate_uuid4();
        $documentId = (int) $job['document_id'];
        $document = $this->store->byId($documentId);
        if ($document) Krone_Accounting_Profile::document($document);
        $claimed = $this->store->claimMailJob($jobId, $lease, $documentId, $document);
        if (!$claimed) {
            return $this->store->mailJobById($jobId);
        }
        try {
            $attemptId = (int) $claimed['attempt_id'];
            $local=Krone_Accounting_Profile::mode()!=='production';
            if (!$document || $document['status'] !== 'issued' || $local !== str_starts_with((string)$document['invoice_number'],'TST-')) {
                return $this->finish($claimed, $attemptId, 'blocked', 'document_not_test_issued', 'Nur ausgestellte lokale Testbelege dürfen versendet werden.', [], $actorId);
            }
            $correction = $this->store->correctionCase((int) $document['booking_id']);
            if ($correction && (int) $correction['original_id'] === $documentId) {
                return $this->finish($claimed, $attemptId, 'blocked', 'original_under_correction',
                    'Die aktive Korrektur sperrt den Versand der ursprünglichen Rechnung.', [], $actorId);
            }
            if ($local && (wp_get_environment_type() !== 'local'
                || !defined('KRONE_ACCOUNTING_ISOLATED_TEST') || KRONE_ACCOUNTING_ISOLATED_TEST !== true)) {
                return $this->finish($claimed, $attemptId, 'blocked', 'non_local_environment', 'Versand ist ausschließlich in der isolierten lokalen Umgebung verfügbar.', [], $actorId);
            }
            if (!is_email((string) $claimed['recipient_email'])
                || (Krone_Accounting_Profile::mode()!=='local' && $local !== (bool)preg_match('/^[^@\s]+@example\.test$/iD', (string) $claimed['recipient_email']))) {
                return $this->finish($claimed, $attemptId, 'blocked', 'recipient_not_allowed', 'Empfängeradresse für diesen Betrieb nicht zulässig.', [], $actorId);
            }

            $check = $this->integrity->check($document);
            if (($check['result'] ?? '') !== 'ok' || empty($check['path'])) {
                return $this->finish($claimed, $attemptId, 'blocked', 'pdf_integrity_failed', 'Archiv-PDF fehlt oder Hash/Dateigröße stimmen nicht überein.', [], $actorId);
            }
            if (!$this->store->ownsMailJobLease($jobId, $lease)) {
                return $this->finish($claimed, $attemptId, 'unknown', 'lease_lost', 'Versand-Lease ging vor dem Maileraufruf verloren.', [], $actorId);
            }

            if (!empty($claimed['message_snapshot'])) {
                $message = json_decode($claimed['message_snapshot'], true);
                if (!is_array($message) || ($message['profile'] ?? '') !== Krone_Accounting_Profile::name()
                    || ($message['recipient'] ?? null) !== $claimed['recipient_email']
                    || ($message['language'] ?? null) !== $claimed['language'] || ($message['pdf_sha256'] ?? null) !== $document['pdf_sha256']
                    || ($message['pdf_bytes'] ?? null) !== (int) $document['pdf_bytes']) {
                    return $this->finish($claimed, $attemptId, 'blocked', 'invalid_message_snapshot',
                        'Versandinhalt oder PDF stimmt nicht mit dem eingefrorenen Auftrag überein.', [], $actorId);
                }
                $hash=Krone_Invoice_Mail_Template::hash($message);
                if (!hash_equals($hash,(string)($message['content_hash'] ?? ''))) {
                    return $this->finish($claimed,$attemptId,'blocked','message_changed_after_preview','Nachricht seit der Vorschau geändert.',[],$actorId);
                }
            } else {
                $message = $this->legacyPreview($document, (string) $claimed['recipient_email'], (string) $claimed['language']);
            }
            if (empty($claimed['message_hash']) || !hash_equals((string) $claimed['message_hash'], $message['content_hash'])) {
                return $this->finish($claimed, $attemptId, 'blocked', 'message_changed_after_preview', 'E-Mail-Inhalt oder PDF änderte sich nach der Vorschau; bitte erneut prüfen.', [], $actorId);
            }
            Krone_Accounting_Profile::document($document);
            try {
                $result = (new Krone_Invoice_Issuer($this->store))->withBookingLock((int) $document['booking_id'], function () use ($document, $message, $jobId,$lease,$claimed,$actorId) {
                    $current=$this->store->byId((int)$document['id']);
                    if (Krone_Payment_Review::active() && Krone_Production::nativeConflict((int)$document['booking_id'],$document['invoice_number'])) {
                        throw new DomainException('Native Rechnung vorhanden.');
                    }
                    $case=$this->store->correctionCase((int)$document['booking_id']);
                    if ($case && (int)$case['original_id']===(int)$document['id']) throw new DomainException('Original in Korrektur.');
                    if ($current!==$document || $message['subject']!==$claimed['subject']) throw new DomainException('Beleg oder Betreff geändert.');
                    $review=$this->review($document,$message);
                    $check=$this->integrity->check($document);
                    if ($check['result']!=='ok' || !$this->store->ownsMailJobLease($jobId,$lease)) throw new DomainException('PDF oder Versandsperre prüfen.');
                    if ($review && $review!==$message['payment_review_id']) {
                        $this->store->audit((int)$document['id'],(int)$document['booking_id'],'mail_review_rebound',
                            $jobId.'|'.$message['payment_review_id'].'|'.$review,$actorId);
                    }
                    return $this->transport->send($message, $check['path'], (string) $document['pdf_sha256'], (int) $document['pdf_bytes']);
                });
            } catch (DomainException $error) {
                return $this->finish($claimed, $attemptId, 'blocked', 'payment_review', $error->getMessage(), [], $actorId);
            }
            $outcome = (string) ($result['status'] ?? 'unknown');
            if (!in_array($outcome, ['accepted_by_mailer', 'failed', 'unknown', 'blocked'], true)) {
                $outcome = 'unknown';
            }
            $code = $outcome === 'accepted_by_mailer' ? '' : (string) ($result['error_code'] ?? 'transport_unknown');
            $details = $outcome === 'accepted_by_mailer' ? 'Vom Mailtransport angenommen. Zustellung unbestätigt.' : (string) ($result['message'] ?? 'Transportergebnis nicht bestätigt.');

            return $this->finish($claimed, $attemptId, $outcome, $code, $details, $result, $actorId);
        } finally {
            $this->store->releaseMailDocumentLock($documentId);
        }
    }

    private function finish(
        array $job,
        int $attemptId,
        string $status,
        string $errorCode,
        string $details,
        array $transportResult,
        int $actorId
    ): array {
        $updated = $this->store->finishMailJob(
            (int) $job['id'],
            $attemptId,
            (string) $job['lease_token'],
            $status,
            $errorCode,
            $details,
            (string) ($transportResult['message_id'] ?? ''),
            (string) ($transportResult['response'] ?? '')
        );
        if (!$updated) {
            throw new RuntimeException('Versandstatus konnte nicht sicher mit dem Lease-Besitzer abgeschlossen werden.');
        }
        $this->store->audit(
            (int) $job['document_id'],
            null,
            'mail_' . $status,
            $status === 'accepted_by_mailer' ? 'Transportannahme ohne Zustellbestätigung.' : $errorCode . ': ' . $details,
            $actorId
        );

        return $this->store->mailJobById((int) $job['id']);
    }

    private function setting(array $saved, string $key, string $default): string
    {
        return isset($saved[$key]) && is_string($saved[$key]) ? $saved[$key] : $default;
    }

    private function tokens(array $values): array
    {
        $tokens = [];
        foreach ($values as $key => $value) {
            $tokens['{' . $key . '}'] = $value;
        }
        return $tokens;
    }
}

final class Krone_Tracked_SMTP extends PHPMailer\PHPMailer\SMTP
{
    private $deadline;

    public function __construct()
    {
        $this->deadline=hrtime(true)+20000000000;
        $this->Timelimit=8;
    }
    private $finalDataAttempted = false;
    private $finalDataAccepted = false;
    private $finalDataCode = 0;

    protected function sendCommand($command, $commandstring, $expect)
    {
        $remaining=(int)(($this->deadline-hrtime(true))/1e9);
        if ($remaining<1) return false;
        $this->Timelimit=min(8,$remaining);
        $this->Timeout=min(8,$remaining);
        if ($command === 'DATA END') {
            $this->finalDataAttempted = true;
        }
        $result = parent::sendCommand($command, $commandstring, $expect);
        if ($command === 'DATA END') {
            $this->finalDataAccepted = $result;
            $error = $this->getError();
            $this->finalDataCode = (int) ($error['smtp_code'] ?? 0);
        }

        return $result;
    }

    public function outcome(): string
    {
        if ($this->finalDataAccepted) {
            return 'accepted_by_mailer';
        }
        if ($this->finalDataAttempted && $this->finalDataCode >= 400 && $this->finalDataCode <= 599) {
            return 'failed';
        }
        if ($this->finalDataAttempted) {
            return 'unknown';
        }

        return 'failed';
    }

    public function responseCode(): int
    {
        return $this->finalDataCode;
    }

    public function failureCode(): string
    {
        if ($this->outcome()==='unknown') return 'smtp_result_unknown';
        return $this->finalDataCode>=400 && $this->finalDataCode<500 ? 'smtp_temporary' : 'smtp_rejected';
    }
}

final class Krone_Mailpit_Transport implements Krone_Invoice_Mail_Transport
{
    private const API_PORT = 10000;
    private const SMTP_PORT = 10001;

    public function send(array $message, string $pdfPath, string $expectedHash, int $expectedBytes): array
    {
        Krone_Accounting_Profile::check('mail');
        if (($message['profile'] ?? '') !== Krone_Accounting_Profile::name() || Krone_Accounting_Profile::mode()==='production'
            || !str_starts_with($message['invoice_number'] ?? '','TST-') || !is_email($message['recipient'] ?? '')
            || (Krone_Accounting_Profile::mode()!=='local' && !preg_match('/@example\.test$/iD',$message['recipient']))) {
            return $this->failure('profile_mismatch', 'Aktuelle Versandvorschau erforderlich.', 'blocked');
        }
        if (!function_exists('wp_get_environment_type') || wp_get_environment_type() !== 'local') {
            return $this->failure('non_local_environment', 'Nicht lokale Umgebung.', 'blocked');
        }
        if (!is_file($pdfPath) || filesize($pdfPath) !== $expectedBytes
            || !hash_equals(strtolower($expectedHash), strtolower((string) hash_file('sha256', $pdfPath)))
            || file_get_contents($pdfPath, false, null, 0, 5) !== '%PDF-') {
            return $this->failure('pdf_changed_before_send', 'Archiv-PDF hat sich unmittelbar vor Versand geändert.', 'blocked');
        }

        $identity = $this->verifyMailpitApi();
        if (($identity['status'] ?? '') !== 'ok') {
            return $this->failure('mailpit_unverified', 'Lokaler Mail-Catcher konnte nicht verifiziert werden.', 'failed');
        }
        $greeting = $this->verifySmtpGreeting();
        if (!$greeting) {
            return $this->failure('mailpit_smtp_unverified', 'Lokaler SMTP-Endpunkt ist nicht als Mailpit verifiziert.', 'failed');
        }

        require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';
        require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
        require_once ABSPATH . WPINC . '/PHPMailer/SMTP.php';

        $smtp = new Krone_Tracked_SMTP();
        try {
            $mailer = new PHPMailer\PHPMailer\PHPMailer(true);
            $mailer->setSMTPInstance($smtp);
            $mailer->isSMTP();
            $mailer->Host = '127.0.0.1';
            $mailer->Port = self::SMTP_PORT;
            $mailer->SMTPAuth = false;
            $mailer->SMTPSecure = '';
            $mailer->SMTPAutoTLS = false;
            $mailer->Timeout = 8;
            $mailer->SMTPDebug = 0;
            $mailer->CharSet = 'UTF-8';
            $mailer->isHTML(true);
            $mailer->setFrom('rechnung@example.test', 'Hotel Krone', false);
            $mailer->addAddress((string) $message['recipient']);
            $mailer->Subject = (string) $message['subject'];
            $mailer->Body = (string) $message['html'];
            $mailer->AltBody = (string) $message['body'];
            if (!empty($message['logo'])) {
                $logo = base64_decode($message['logo'], true);
                if (!$logo || substr($logo, 0, 8) !== "\x89PNG\r\n\x1a\n" || strlen($logo) > 262144) {
                    return $this->failure('invalid_logo', 'Eingefrorenes Logo ist ungültig.', 'blocked');
                }
                $mailer->addStringEmbeddedImage($logo, 'krone-hotel-logo', 'krone-logo.png', 'base64', 'image/png');
            }
            $bytes=(string)file_get_contents($pdfPath);
            if (strlen($bytes)!==$expectedBytes || !hash_equals($expectedHash,hash('sha256',$bytes))) return $this->failure('pdf_changed_before_send','PDF geändert.','blocked');
            $mailer->addStringAttachment($bytes, (string) $message['filename'], 'base64', 'application/pdf');
            if (!is_file($pdfPath) || filesize($pdfPath) !== $expectedBytes
                || !hash_equals(strtolower($expectedHash), strtolower((string) hash_file('sha256', $pdfPath)))
                || file_get_contents($pdfPath, false, null, 0, 5) !== '%PDF-') {
                return $this->failure('pdf_changed_before_send', 'Archiv-PDF hat sich unmittelbar vor Versand geändert.', 'blocked');
            }

            $sent = $mailer->send();
            if ($sent && $smtp->outcome() === 'accepted_by_mailer') {
                return [
                    'status' => 'accepted_by_mailer',
                    'message_id' => (string) $mailer->getLastMessageID(),
                    'response' => 'SMTP 250',
                    'message' => 'Mailpit hat die Nachricht angenommen.',
                ];
            }
        } catch (Throwable $exception) {
            $outcome = $smtp->outcome();
            return $this->failure(
                $smtp->failureCode(),
                $outcome === 'unknown' ? 'SMTP-Annahme konnte nicht festgestellt werden.' : 'Mailpit hat die Nachricht eindeutig abgelehnt.',
                $outcome,
                $smtp->responseCode() > 0 ? 'SMTP ' . $smtp->responseCode() : ''
            );
        }

        $outcome = $smtp->outcome();
        return $this->failure(
            $smtp->failureCode(),
            $outcome === 'unknown' ? 'SMTP-Annahme konnte nicht festgestellt werden.' : 'Mailpit hat die Nachricht eindeutig abgelehnt.',
            $outcome,
            $smtp->responseCode() > 0 ? 'SMTP ' . $smtp->responseCode() : ''
        );
    }

    // VBO sends confirmations through wp_mail. Short-circuit before any SMTP plugin can select another host.
    public static function capture($previous,array $args): bool
    {
        if (wp_get_environment_type()!=='local' || !defined('KRONE_ACCOUNTING_ISOLATED_TEST') || KRONE_ACCOUNTING_ISOLATED_TEST!==true) return false;
        $transport=new self();
        if ($transport->verifyMailpitApi()['status']!=='ok' || !$transport->verifySmtpGreeting()) return false;
        try {
            $mail=new PHPMailer\PHPMailer\PHPMailer(true);
            $mail->isSMTP();
            $mail->Host='127.0.0.1';
            $mail->Port=self::SMTP_PORT;
            $mail->Timeout=8;
            $mail->SMTPAutoTLS=false;
            $mail->CharSet='UTF-8';
            $mail->setFrom('hotel@example.test','Hotel Krone');
            $mail->Subject=$args['subject'];
            $mail->Body=$args['message'];
            $addresses=static function($raw,$method)use($mail) {
                foreach ((array)$raw as $line) {
                    foreach ($mail::parseAddresses($line,false,'UTF-8') as $address) $mail->$method($address['address'],$address['name']);
                }
            };
            $addresses($args['to'],'addAddress');
            $headers=$args['headers'] ?? [];
            foreach (is_array($headers)?$headers:preg_split('/\r?\n/',$headers) as $line) {
                [$key,$value]=array_pad(explode(':',$line,2),2,'');
                $key=strtolower(trim($key));
                if ($key==='content-type') $mail->isHTML(stripos($value,'text/html')!==false);
                $method=['from'=>'setFrom','reply-to'=>'addReplyTo','cc'=>'addCC','bcc'=>'addBCC'][$key] ?? '';
                if ($method) $addresses(trim($value),$method);
            }
            $files=$args['attachments'] ?? [];
            foreach (is_array($files)?$files:preg_split('/\r?\n/',$files) as $file) if ($file!=='') $mail->addAttachment($file);
            foreach ((array)($args['embeds'] ?? []) as $cid=>$file) $mail->addEmbeddedImage($file,is_string($cid)?$cid:basename($file));
            return $mail->send();
        } catch (Throwable $e) { return false; }
    }

    private function verifyMailpitApi(): array
    {
        $socket = @stream_socket_client('tcp://127.0.0.1:' . self::API_PORT, $errno, $error, 2, STREAM_CLIENT_CONNECT);
        if (!$socket) {
            return ['status' => 'unavailable'];
        }
        stream_set_timeout($socket, 2);
        fwrite($socket, "GET /api/v1/info HTTP/1.1\r\nHost: 127.0.0.1\r\nConnection: close\r\nAccept: application/json\r\n\r\n");
        $response = stream_get_contents($socket, 32768);
        fclose($socket);
        if (!is_string($response) || strpos($response, "HTTP/1.1 200") !== 0) {
            return ['status' => 'unavailable'];
        }
        $parts = preg_split("/\r\n\r\n/", $response, 2);
        $info = json_decode((string) ($parts[1] ?? ''), true);
        if (!is_array($info) || !preg_match('/^v\d+\.\d+\.\d+$/', (string) ($info['Version'] ?? ''))) {
            return ['status' => 'unverified'];
        }

        return ['status' => 'ok', 'version' => $info['Version']];
    }

    private function verifySmtpGreeting(): bool
    {
        $socket = @stream_socket_client('tcp://127.0.0.1:' . self::SMTP_PORT, $errno, $error, 2, STREAM_CLIENT_CONNECT);
        if (!$socket) {
            return false;
        }
        stream_set_timeout($socket, 2);
        $greeting = fgets($socket, 512);
        fwrite($socket, "QUIT\r\n");
        fclose($socket);

        return is_string($greeting) && preg_match('/^220 .*Mailpit ESMTP Service ready\r?\n$/', $greeting) === 1;
    }

    private function failure(string $code, string $message, string $status, string $response = ''): array
    {
        return [
            'status' => $status,
            'error_code' => $code,
            'message' => $message,
            'response' => $response,
        ];
    }
}
