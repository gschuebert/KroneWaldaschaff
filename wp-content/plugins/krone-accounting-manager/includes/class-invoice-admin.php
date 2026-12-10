<?php

declare(strict_types=1);

require_once __DIR__ . '/class-invoice-integrity.php';
require_once __DIR__ . '/class-invoice-issuer.php';

final class Krone_Invoice_Admin
{
    private $store;
    private $integrity;

    public function __construct(Krone_Invoice_Store $store)
    {
        $this->store = $store;
        $this->integrity = new Krone_Invoice_Integrity($store);
    }

    public function register(): void
    {
        $this->store->ensureTables();
        add_submenu_page('krone-accounting', 'Rechnungen', 'Rechnungen', 'manage_options', 'krone-invoices', [$this, 'render']);
        add_action('admin_post_krone_invoice_download', [$this, 'download']);
    }

    public function download(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die('Keine Berechtigung.', '', ['response' => 403]);
        }
        $nonce = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';
        if (!wp_verify_nonce($nonce, 'krone_invoice_download')) {
            wp_die('Ungültiger Sicherheitsnonce.', '', ['response' => 403]);
        }

        $documentId = (int) ($_GET['document_id'] ?? 0);
        $document = $this->store->byId($documentId);
        if (!$document || $document['status'] !== 'issued') {
            wp_die('Nur festgeschriebene Rechnungen können heruntergeladen werden.', '', ['response' => 409]);
        }

        $check = $this->integrity->check($document);
        if (($check['result'] ?? '') !== 'ok' || empty($check['path']) || !is_file($check['path'])) {
            wp_die('PDF-Integritätsprüfung fehlgeschlagen. Download gesperrt.', '', ['response' => 409]);
        }

        while (ob_get_level()) {
            ob_end_clean();
        }
        nocache_headers();
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . sanitize_file_name($document['invoice_number'] . '.pdf') . '"');
        header('Content-Length: ' . (string) $document['pdf_bytes']);
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store, no-cache, must-revalidate');
        readfile($check['path']);
        exit;
    }

    public function render(): void
    {
        if (!current_user_can('manage_options')) wp_die('Keine Berechtigung.', '', ['response' => 403]);
        $message = '';
        $error = '';

        if (isset($_POST['krone_invoice_issue'], $_POST['_wpnonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'])), 'krone_invoice_issue')) {
            try {
                $bookingId = (int) ($_POST['booking_id'] ?? 0);
                $result = (new Krone_Invoice_Issuer($this->store))->issueBooking($bookingId);
                $message = $result['repeated'] ? 'Bestehende Rechnung unverändert zurückgegeben.' : 'Rechnung lokal festgeschrieben: ' . $result['document']['invoice_number'];
            } catch (Throwable $exception) {
                $error = $exception->getMessage();
            }
        }

        if (isset($_GET['krone_invoice_action'], $_GET['_wpnonce'])) {
            if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'krone_invoice_admin')) {
                wp_die('Ungültiger Sicherheitsnonce.', '', ['response' => 403]);
            }
            $action = sanitize_key(wp_unslash($_GET['krone_invoice_action']));
            $id = (int) ($_GET['document_id'] ?? 0);
            try {
                if ($action === 'integrity') {
                    $document = $this->store->byId($id);
                    if (!$document) throw new DomainException('Beleg nicht gefunden.');
                    $check = $this->integrity->check($document);
                    $message = $check['result'] === 'ok' ? 'Integrität bestätigt.' : 'Integrität fehlgeschlagen.';
                } elseif ($action === 'retry') {
                    $result = (new Krone_Invoice_Issuer($this->store))->retry($id);
                    $message = 'Wiederanlauf abgeschlossen: ' . $result['status'];
                }
            } catch (Throwable $exception) {
                $error = $exception->getMessage();
            }
        }

        echo '<div class="wrap"><h1>Krone Rechnungsarchiv</h1>';
        if ($error !== '') echo '<div class="notice notice-error"><p>' . esc_html($error) . '</p></div>';
        if ($message !== '') echo '<div class="notice notice-success"><p>' . esc_html($message) . '</p></div>';
        echo '<p><strong>Phase 3a:</strong> lokale Testausstellung. Kein Versand und keine native VikBooking-Rechnungsausgabe.</p>';
        echo '<form method="post" style="margin:12px 0"><input type="hidden" name="_wpnonce" value="' . esc_attr(wp_create_nonce('krone_invoice_issue')) . '"><input type="hidden" name="krone_invoice_issue" value="1"><label>Buchungs-ID <input name="booking_id" type="number" min="1" required></label> <button class="button button-primary">Testrechnung festschreiben</button></form>';
        echo '<table class="widefat striped"><thead><tr><th>ID</th><th>Buchung</th><th>Nummer</th><th>Status</th><th>Brutto</th><th>Datum</th><th>Aktionen</th></tr></thead><tbody>';
        foreach ($this->store->listDocuments(200) as $document) {
            $nonce = wp_create_nonce('krone_invoice_admin');
            $integrityUrl = add_query_arg(['page' => 'krone-invoices', 'krone_invoice_action' => 'integrity', 'document_id' => $document['id'], '_wpnonce' => $nonce]);
            $retryUrl = add_query_arg(['page' => 'krone-invoices', 'krone_invoice_action' => 'retry', 'document_id' => $document['id'], '_wpnonce' => $nonce]);
            $downloadNonce = wp_create_nonce('krone_invoice_download');
            $downloadUrl = admin_url('admin-post.php?action=krone_invoice_download&document_id=' . (int) $document['id'] . '&_wpnonce=' . urlencode($downloadNonce));
            echo '<tr><td>' . (int) $document['id'] . '</td><td>' . (int) $document['booking_id'] . '</td><td>' . esc_html($document['invoice_number']) . '</td><td>' . esc_html($document['status']) . '</td><td>' . esc_html($this->amount((int) $document['original_gross_cents'])) . '</td><td>' . esc_html($document['issue_date']) . '</td><td>';
            echo '<a class="button button-small" href="' . esc_url($integrityUrl) . '">Integrität</a> ';
            if ($document['status'] === 'failed') echo '<a class="button button-small" href="' . esc_url($retryUrl) . '">Wiederholen</a> ';
            if ($document['status'] === 'issued') echo '<a class="button button-small" href="' . esc_url($downloadUrl) . '">Download</a> ';
            echo '</td></tr>';
        }
        echo '</tbody></table></div>';
    }

    private function amount(int $cents): string
    {
        return intdiv($cents, 100) . ',' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT) . ' EUR';
    }
}
