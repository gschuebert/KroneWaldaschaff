<?php

declare(strict_types=1);

require_once __DIR__ . '/class-invoice-integrity.php';
require_once __DIR__ . '/class-invoice-archive.php';
require_once __DIR__ . '/class-invoice-correction.php';
require_once __DIR__ . '/class-invoice-correction-admin.php';
require_once __DIR__ . '/class-invoice-download.php';
require_once __DIR__ . '/class-invoice-archive-view.php';
require_once __DIR__ . '/class-invoice-issuer.php';
require_once __DIR__ . '/class-invoice-mailer.php';

require_once __DIR__ . '/class-invoice-advance-admin.php';

final class Krone_Invoice_Admin
{
    private $store;
    private $integrity;
    private $mailer;

    public function __construct(Krone_Invoice_Store $store)
    {
        $this->store = $store;
        $this->integrity = new Krone_Invoice_Integrity($store);
        $this->mailer = new Krone_Invoice_Mailer($store, $this->integrity);
    }

    public function register(): void
    {
        $this->store->ensureTables();
        add_submenu_page('krone-accounting', 'Rechnungen', 'Rechnungen', 'manage_options', 'krone-invoices', [$this, 'render']);
    }

    public function download(): void
    {
        (new Krone_Invoice_Download($this->store, $this->integrity))->single();
    }

    public function render(): void
    {
        if (!current_user_can('manage_options')) wp_die('Keine Berechtigung.', '', ['response' => 403]);
        $message = '';
        $error = '';
        $preview = null;
        $previewDocumentId = 0;

        if (isset($_POST['krone_invoice_issue'])) {
            if (!wp_verify_nonce(Krone_Invoice_Archive::input($_POST, '_wpnonce'), 'krone_invoice_issue')) {
                wp_die('Ungültiger Sicherheitsnonce.', '', ['response' => 403]);
            }
            try {
                $bookingId = Krone_Invoice_Archive::id(Krone_Invoice_Archive::input($_POST, 'booking_id'));
                $result = (new Krone_Invoice_Issuer($this->store))->issueBooking($bookingId);
                $message = $result['repeated'] ? 'Bestehende Rechnung unverändert zurückgegeben.' : 'Rechnung lokal festgeschrieben: ' . $result['document']['invoice_number'];
            } catch (Throwable $exception) {
                $error = $exception->getMessage();
            }
        }

        if (isset($_POST['krone_mail_action'])) {
            if (!isset($_POST['_wpnonce']) || !wp_verify_nonce(Krone_Invoice_Archive::input($_POST, '_wpnonce'), 'krone_invoice_mail')) {
                wp_die('Ungültiger Sicherheitsnonce.', '', ['response' => 403]);
            }
            try {
                $mailAction = Krone_Invoice_Archive::input($_POST, 'krone_mail_action');
                if ($mailAction === 'save_templates') {
                    $values = isset($_POST['templates']) && is_array($_POST['templates']) ? wp_unslash($_POST['templates']) : [];
                    update_option('krone_invoice_mail_templates', $this->mailer->sanitizeSettings($values), false);
                    $message = 'E-Mail-Texte wurden gespeichert.';
                } elseif ($mailAction === 'preview') {
                    $documentId = Krone_Invoice_Archive::id(Krone_Invoice_Archive::input($_POST, 'document_id'));
                    $document = $this->store->byId($documentId);
                    if (!$document || $document['status'] !== 'issued') throw new DomainException('Vorschau ist nur für ausgestellte Belege verfügbar.');
                    $recipient = sanitize_text_field(Krone_Invoice_Archive::input($_POST, 'recipient'));
                    $language = sanitize_key(Krone_Invoice_Archive::input($_POST, 'language') ?: 'de');
                    $preview = $this->mailer->preview($document, $recipient, $language);
                    $preview['request_token'] = sanitize_text_field(Krone_Invoice_Archive::input($_POST, 'request_token'));
                    if (!preg_match('/^[A-Za-z0-9._-]{16,128}$/D', $preview['request_token'])) {
                        $preview['request_token'] = wp_generate_uuid4();
                    }
                    $preview['pdf_sha256'] = (string) $document['pdf_sha256'];
                    $preview['pdf_bytes'] = (int) $document['pdf_bytes'];
                    $previewDocumentId = $documentId;
                } elseif (in_array($mailAction, ['send', 'resend'], true)) {
                    $confirmation = $mailAction === 'resend' ? 'resend_confirm' : 'send_confirm';
                    if (Krone_Invoice_Archive::input($_POST, $confirmation) !== '1') throw new DomainException('Versand wurde nicht ausdrücklich bestätigt.');
                    $documentId = Krone_Invoice_Archive::id(Krone_Invoice_Archive::input($_POST, 'document_id'));
                    $document = $this->store->byId($documentId);
                    if (!$document || $document['status'] !== 'issued') throw new DomainException('Versand ist nur für ausgestellte Belege verfügbar.');
                    $recipient = sanitize_text_field(Krone_Invoice_Archive::input($_POST, 'recipient'));
                    $language = sanitize_key(Krone_Invoice_Archive::input($_POST, 'language') ?: 'de');
                    $currentPreview = $this->mailer->preview($document, $recipient, $language);
                    $previewHash = sanitize_text_field(Krone_Invoice_Archive::input($_POST, 'preview_hash'));
                    if ($previewHash === '' || !hash_equals($currentPreview['content_hash'], $previewHash)) {
                        throw new DomainException('Die Nachricht hat sich seit der Vorschau geändert. Bitte Vorschau erneut anzeigen.');
                    }
                    $result = $this->mailer->requestSend(
                        $documentId,
                        $recipient,
                        $language,
                        sanitize_text_field(Krone_Invoice_Archive::input($_POST, 'request_token')),
                        get_current_user_id(),
                        $mailAction === 'resend'
                    );
                    $message = 'Versandstatus: ' . $result['status'];
                    if ($result['status'] === 'accepted_by_mailer') $message .= ' (Mailerannahme ist keine Zustellbestätigung).';
                    if (!empty($result['last_error_message'])) $message .= ' ' . $result['last_error_message'];
                } elseif ($mailAction === 'retry') {
                    $result = $this->mailer->retryFailed(Krone_Invoice_Archive::id(Krone_Invoice_Archive::input($_POST, 'job_id')), get_current_user_id());
                    $message = 'Kontrollierter Versandwiederholungsversuch: ' . $result['status'];
                }
            } catch (Throwable $exception) {
                $error = $exception->getMessage();
            }
        }

        if (isset($_POST['krone_invoice_retry'])) {
            if (!wp_verify_nonce(Krone_Invoice_Archive::input($_POST, '_wpnonce'), 'krone_invoice_admin')) {
                wp_die('Ungültiger Sicherheitsnonce.', '', ['response' => 403]);
            }
            try {
                $result = (new Krone_Invoice_Issuer($this->store))->retry(
                    Krone_Invoice_Archive::id(Krone_Invoice_Archive::input($_POST, 'document_id'))
                );
                $message = 'Wiederanlauf abgeschlossen: ' . $result['status'];
            } catch (Throwable $exception) {
                $error = $exception->getMessage();
            }
        }

        if (isset($_GET['krone_invoice_action'])) {
            if (!wp_verify_nonce(Krone_Invoice_Archive::input($_GET, '_wpnonce'), 'krone_invoice_admin')) {
                wp_die('Ungültiger Sicherheitsnonce.', '', ['response' => 403]);
            }
            $action = Krone_Invoice_Archive::input($_GET, 'krone_invoice_action');
            $id = Krone_Invoice_Archive::id(Krone_Invoice_Archive::input($_GET, 'document_id'));
            try {
                if ($action === 'integrity') {
                    $document = $this->store->byId($id);
                    if (!$document) throw new DomainException('Beleg nicht gefunden.');
                    $check = $this->integrity->check($document);
                    $message = $check['result'] === 'ok' ? 'Integrität bestätigt.' : 'Integrität fehlgeschlagen.';
                }
            } catch (Throwable $exception) {
                $error = $exception->getMessage();
            }
        }

        if (isset($_POST['krone_cancellation_preview'], $_POST['krone_cancellation_issue'])) {
            wp_die('Ungültige Stornoaktion.', '', ['response' => 400]);
        }
        if (isset($_POST['krone_cancellation_preview'])
            && !wp_verify_nonce(Krone_Invoice_Archive::input($_POST, '_wpnonce'), 'krone_cancellation_preview')) {
            wp_die('Ungültiger Sicherheitsnonce.', '', ['response' => 403]);
        }
        if (isset($_POST['krone_cancellation_issue'])) {
            if (!wp_verify_nonce(Krone_Invoice_Archive::input($_POST, '_wpnonce'), 'krone_cancellation_issue')) {
                wp_die('Ungültiger Sicherheitsnonce.', '', ['response' => 403]);
            }
            try {
                if (Krone_Invoice_Archive::input($_POST, 'confirm_cancellation') !== '1') {
                    throw new DomainException('Bitte die Stornoausstellung ausdrücklich bestätigen.');
                }
                $result = (new Krone_Invoice_Issuer($this->store))->issueCancellation(
                    Krone_Invoice_Archive::id(Krone_Invoice_Archive::input($_GET, 'document_id')),
                    sanitize_textarea_field(Krone_Invoice_Archive::input($_POST, 'correction_reason')),
                    Krone_Invoice_Archive::input($_POST, 'preview_hash')
                );
                $message = 'Stornorechnung ausgestellt: ' . $result['document']['invoice_number'];
            } catch (Throwable $exception) {
                $error = $exception->getMessage();
            }
        }

        $correctionAdmin = new Krone_Invoice_Correction_Admin($this->store);
        try {
            $correctionMessage = $correctionAdmin->handle($_GET, $_POST);
            if ($correctionMessage !== '') {
                $message = $correctionMessage;
            }
        } catch (DomainException $exception) {
            $error = $exception->getMessage();
        } catch (RuntimeException $exception) {
            $error = $exception->getMessage();
        }

        $advanceBooking = Krone_Invoice_Archive::id(Krone_Invoice_Archive::input($_GET, 'advance_booking'));
        $advance = new Krone_Invoice_Advance_Admin($this->store);
        if ($advanceBooking && isset($_POST['krone_advance_action'])) {
            try {
                $message = $advance->handle($advanceBooking, $_POST);
            } catch (DomainException | RuntimeException $exception) {
                $error = $exception->getMessage();
            }
        }

        echo '<div class="wrap"><h1>Krone Rechnungsarchiv</h1>';
        if ($error !== '') echo '<div class="notice notice-error"><p>' . esc_html($error) . '</p></div>';
        if ($message !== '') echo '<div class="notice notice-success"><p>' . esc_html($message) . '</p></div>';
        if (wp_get_environment_type() === 'local' && defined('DISABLE_WP_CRON') && DISABLE_WP_CRON) {
            echo '<form method="get" action="' . esc_url(admin_url('admin.php')) . '"><input type="hidden" name="page" value="krone-invoices">';
            echo '<p><label>Anzahlungen und Schlussrechnung für Buchung <input type="number" min="1" name="advance_booking" required value="'
                . ($advanceBooking ?: '') . '"></label> <button class="button">Buchung öffnen</button></p></form>';
            if ($advanceBooking) {
                $advance->render($advanceBooking);
                echo '</div>';
                return;
            }
        }
        echo '<details style="margin:12px 0"><summary>Lokale Testausstellung und Versandvorlagen</summary><p><strong>Lokaler Testversand:</strong> ausschließlich lokale Testzustellung an den verifizierten Mailpit-Catcher. Empfänger sind auf <code>@example.test</code> begrenzt; Mailerannahme ist keine Zustellbestätigung.</p>';
        echo '<form method="post" style="margin:12px 0"><input type="hidden" name="_wpnonce" value="' . esc_attr(wp_create_nonce('krone_invoice_issue')) . '"><input type="hidden" name="krone_invoice_issue" value="1"><label>Buchungs-ID <input name="booking_id" type="number" min="1" required></label> <button class="button button-primary">Testrechnung festschreiben</button></form>';
        $this->renderMailSettings();
        echo '</details>';
        if ($preview) {
            echo '<section class="notice notice-info" style="padding:12px"><h2>E-Mail-Vorschau</h2><p><strong>Absender:</strong> Hotel Krone &lt;rechnung@example.test&gt; · <strong>Empfänger:</strong> ' . esc_html($preview['recipient']) . '</p><p><strong>Betreff:</strong> ' . esc_html($preview['subject']) . '</p><div style="max-width:640px;border:1px solid #ded8ce">' . $preview['html'] . '</div><p>PDF-Anlage: ' . esc_html($preview['filename']) . '<br>SHA-256: <code>' . esc_html($preview['pdf_sha256']) . '</code> (' . (int) $preview['pdf_bytes'] . ' Bytes)</p>';
            echo '<form method="post"><input type="hidden" name="_wpnonce" value="' . esc_attr(wp_create_nonce('krone_invoice_mail')) . '"><input type="hidden" name="document_id" value="' . $previewDocumentId . '"><input type="hidden" name="recipient" value="' . esc_attr($preview['recipient']) . '"><input type="hidden" name="language" value="' . esc_attr($preview['language']) . '"><input type="hidden" name="request_token" value="' . esc_attr($preview['request_token']) . '"><input type="hidden" name="preview_hash" value="' . esc_attr($preview['content_hash']) . '"><p><label><input type="checkbox" name="send_confirm" value="1"> Einzelnen Testversand ausdrücklich anfordern</label> <button class="button button-primary" name="krone_mail_action" value="send">Testversand</button></p><p><label><input type="checkbox" name="resend_confirm" value="1"> Bewusster Neuversand (kann eine bereits angenommene Nachricht duplizieren)</label> <button class="button" name="krone_mail_action" value="resend">Neuversand anfordern</button></p></form></section>';
        }
        $view = new Krone_Invoice_Archive_View(new Krone_Invoice_Archive());
        $rawId = Krone_Invoice_Archive::input($_GET, 'document_id');
        if (isset($_GET['document_id'])) {
            $document = $this->store->byId(Krone_Invoice_Archive::id($rawId));
            if (!$document) {
                echo '<p>Beleg nicht gefunden.</p><p><a href="' . esc_url($view->url()) . '">Zur Archivübersicht</a></p>';
            } else {
                $view->detail($document);
                if (in_array($document['document_type'], ['deposit', 'final'], true)) {
                    $url = admin_url('admin.php?page=krone-invoices&advance_booking=' . (int) $document['booking_id']);
                    echo '<p><a class="button" href="' . esc_url($url) . '">Anzahlungen und Schlussrechnung öffnen</a></p>';
                }
                $correctionAdmin->render($document);
                $this->renderDocumentActions($document);
            }
        } else {
            $view->overview($_GET);
        }
        echo '</div>';
    }

    private function renderDocumentActions(array $document): void
    {
        $jobs = $this->store->mailJobsForDocument((int) $document['id']);
        echo '<h2>Versandhistorie</h2>';
        if (!$jobs) {
            echo '<p>Keine Versandaufträge vorhanden.</p>';
        } else {
            echo '<details><summary>Historie (' . count($jobs) . ')</summary>';
            foreach ($jobs as $job) {
                echo '<p><strong>' . esc_html($job['purpose'] . ' · ' . $job['status']) . '</strong><br>' . esc_html($job['recipient_email'] . ' · ' . $job['created_at']) . '</p>';
                foreach ($this->store->mailAttemptsForJob((int) $job['id']) as $attempt) {
                    echo '<p><small>Versuch ' . (int) $attempt['attempt_number'] . ': ' . esc_html($attempt['status'] . ' · ' . $attempt['started_at']);
                    if (!empty($attempt['finished_at'])) echo ' – ' . esc_html($attempt['finished_at']);
                    if (!empty($attempt['mailer_message_id'])) echo '<br>Mailer-ID: ' . esc_html($attempt['mailer_message_id']);
                    if (!empty($attempt['transport_response'])) echo '<br>Transportantwort: ' . esc_html($attempt['transport_response']);
                    if (!empty($attempt['attachment_sha256'])) echo '<br>PDF SHA-256 ' . esc_html($attempt['attachment_sha256']) . ' (' . (int) $attempt['attachment_bytes'] . ' Bytes)';
                    if (!empty($attempt['error_message'])) echo '<br>' . esc_html($attempt['error_code'] . ': ' . $attempt['error_message']);
                    echo '</small></p>';
                }
                if ($job['status'] === 'failed' && (int) $job['attempt_count'] < 3) {
                    echo '<form method="post"><input type="hidden" name="_wpnonce" value="' . esc_attr(wp_create_nonce('krone_invoice_mail')) . '"><input type="hidden" name="krone_mail_action" value="retry"><input type="hidden" name="job_id" value="' . (int) $job['id'] . '"><button class="button button-small">Kontrolliert wiederholen</button></form>';
                }
            }
            echo '</details>';
        }
        $nonce = wp_create_nonce('krone_invoice_admin');
        $url = admin_url('admin.php?page=krone-invoices&document_id=' . (int) $document['id']);
        $integrityUrl = add_query_arg(['krone_invoice_action' => 'integrity', '_wpnonce' => $nonce], $url);
        echo '<p><a class="button" href="' . esc_url($integrityUrl) . '">PDF-Integrität prüfen</a>';
        if ($document['status'] === 'issued') {
            echo ' <a class="button" href="' . esc_url(Krone_Invoice_Archive_View::downloadUrl($document)) . '">Original-PDF laden</a>';
        }
        echo '</p>';
        if ($document['status'] === 'failed' || ($document['document_type'] === 'cancellation'
            && in_array($document['status'], ['number_reserved', 'rendered_pending_archive'], true))) {
            echo '<form method="post"><input type="hidden" name="document_id" value="' . (int) $document['id'] . '">';
            wp_nonce_field('krone_invoice_admin');
            echo '<button class="button" name="krone_invoice_retry" value="1">Archivausstellung wiederaufnehmen</button></form>';
        }
        if ($document['status'] === 'issued') {
            echo '<details><summary>Versandvorschau und Testversand</summary>';
            echo '<form method="post"><input type="hidden" name="_wpnonce" value="' . esc_attr(wp_create_nonce('krone_invoice_mail')) . '"><input type="hidden" name="document_id" value="' . (int) $document['id'] . '"><p><label>Empfänger (nur @example.test)<br><input type="email" name="recipient" value="test@example.test" required></label></p><p><label>Sprache <select name="language"><option value="de">Deutsch</option><option value="en">English</option></select></label></p><input type="hidden" name="request_token" value="' . esc_attr(wp_generate_uuid4()) . '"><button class="button" name="krone_mail_action" value="preview">Vorschau anzeigen</button></form></details>';
        }
    }

    private function renderMailSettings(): void
    {
        $settings = $this->mailer->settings();
        echo '<details style="margin:12px 0"><summary>Deutsche und englische E-Mail-Texte konfigurieren</summary><form method="post"><input type="hidden" name="_wpnonce" value="' . esc_attr(wp_create_nonce('krone_invoice_mail')) . '"><input type="hidden" name="krone_mail_action" value="save_templates"><table class="form-table"><tbody>';
        foreach (['subject_de' => 'Betreff Deutsch', 'body_de' => 'Nachricht Deutsch', 'subject_en' => 'Subject English', 'body_en' => 'Message English'] as $key => $label) {
            echo '<tr><th><label for="' . esc_attr($key) . '">' . esc_html($label) . '</label></th><td>';
            if (strpos($key, 'subject_') === 0) {
                echo '<input type="text" id="' . esc_attr($key) . '" name="templates[' . esc_attr($key) . ']" class="large-text" value="' . esc_attr($settings[$key]) . '">';
            } else {
                echo '<textarea rows="4" id="' . esc_attr($key) . '" name="templates[' . esc_attr($key) . ']" class="large-text">' . esc_textarea($settings[$key]) . '</textarea>';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table><p>Platzhalter: <code>{customer_name}</code>, <code>{invoice_number}</code>, <code>{issue_date}</code>. HTML wird escaped und als einfaches Krone-Layout ausgegeben.</p><button class="button">Texte speichern</button></form></details>';
    }

}
