<?php

declare(strict_types=1);

final class Krone_Invoice_Mail_Admin
{
    private $store;
    private $screen;

    public function __construct(Krone_Invoice_Store $store)
    {
        $this->store = $store;
    }

    public function register(): void
    {
        if (Krone_Accounting_Profile::reason('settings') !== '') return;
        $page = add_submenu_page('krone-accounting', 'E-Mail-Vorlagen', 'E-Mail-Vorlagen', 'manage_options',
            'krone-email-templates', [$this, 'render']);
        if ($page) {
            add_action('load-' . $page, [$this, 'load']);
        }
    }

    public function load(): void
    {
        $this->screen = $this->prepare();
    }

    private function prepare(): array
    {
        if (!current_user_can('manage_options') || Krone_Accounting_Profile::reason('settings')!=='') {
            wp_die('Keine Berechtigung.', '', ['response' => 403]);
        }
        $templates = new Krone_Invoice_Mail_Template();
        $mailer = new Krone_Invoice_Mailer($this->store);
        $lang = Krone_Invoice_Archive::input($_GET, 'language') === 'en' ? 'en' : 'de';
        $type = Krone_Invoice_Archive::input($_GET, 'kind');
        if ($type === '' && !isset($_GET['kind'])) $type = 'invoice';
        $url = add_query_arg(['page' => 'krone-email-templates', 'language' => $lang, 'kind' => $type], admin_url('admin.php'));
        if (!isset(Krone_Invoice_Mail_Template::TYPES[$type]) || Krone_Accounting_Profile::reason('settings') !== ''
            || (in_array($type, ['deposit', 'final'], true) && Krone_Accounting_Profile::reason($type) !== '')) {
            wp_die('Vorlage im Profil gesperrt.', '', ['response' => 403]);
        }
        $action = Krone_Invoice_Archive::input($_POST, 'mail_template_action');
        $preview = null;
        $notice = '';
        $error = '';
        $recipient = Krone_Invoice_Archive::input($_POST, 'recipient');
        $id = Krone_Invoice_Archive::id(Krone_Invoice_Archive::input($_POST, 'document_id'));
        if (Krone_Accounting_Profile::live() && !in_array($action,['','save','reset'],true)) wp_die('Versand über das Rechnungsarchiv.');
        if ($action !== '') {
            if (!wp_verify_nonce(Krone_Invoice_Archive::input($_POST, '_wpnonce'), 'krone_mail_template_' . $lang . '_' . $type)) {
                wp_die('Ungültiger Sicherheitsnonce.', '', ['response' => 403]);
            }
            try {
                if (in_array($action, ['save', 'reset'], true)) {
                    $profiles = $templates->profiles();
                    $profiles['default'] = Krone_Invoice_Archive::input($_POST, 'default_language') === 'en' ? 'en' : 'de';
                    $profiles[$lang][$type] = $action === 'reset' ? ['standard' => true] : $templates->sanitize(
                        Krone_Invoice_Archive::input($_POST, 'subject'), Krone_Invoice_Archive::input($_POST, 'krone_mail_body')
                    );
                    update_option(Krone_Accounting_Profile::live()?'krone_live_mail_profiles':Krone_Invoice_Mail_Template::OPTION, $profiles, false);
                    $notice = $action === 'reset' ? 'Standardvorlage wiederhergestellt.' : 'Vorlage gespeichert.';
                } elseif (in_array($action, ['preview', 'send', 'resend'], true)) {
                    $document = $this->store->byId($id);
                    if ($document && $action==='preview' && Krone_Payment_Review::active()) {
                        $recipient=Krone_Mail_Recipient::address($document);
                    }
                    if (!$document || $document['status'] !== 'issued' || Krone_Invoice_Mail_Template::kind($document) !== $type
                        || !preg_match('/^TST-[A-Z0-9._-]+$/D', $document['invoice_number'])
                        || !is_email($recipient) || (Krone_Accounting_Profile::mode()!=='local' && !preg_match('/@example\.test$/iD', $recipient))) {
                        throw new DomainException('Bitte einen ausgestellten Testbeleg mit gültiger VBO-Adresse wählen.');
                    }
                    $preview = $mailer->preview($document, $recipient, $lang);
                    if ($action !== 'preview') {
                        if (Krone_Invoice_Archive::input($_POST, 'confirm') !== '1'
                            || !hash_equals($preview['content_hash'], Krone_Invoice_Archive::input($_POST, 'preview_hash'))) {
                            throw new DomainException('Bitte die aktuelle Vorschau erneut prüfen und den Testversand bestätigen.');
                        }
                        Krone_Invoice_Mailer::token($preview['content_hash'],Krone_Invoice_Archive::input($_POST,'request_token'));
                        $job = $mailer->requestSend($id, $recipient, $lang, Krone_Invoice_Archive::input($_POST, 'request_token'),
                            get_current_user_id(), $action === 'resend', $preview['content_hash']);
                        $notice = 'Versandstatus · ' . $job['status'] . (empty($job['last_error_message']) ? '' : ' · ' . $job['last_error_message']);
                    }
                }
            } catch (DomainException | RuntimeException $exception) {
                $error = $exception->getMessage();
            }
        }

        return compact('templates', 'lang', 'type', 'url', 'action', 'preview', 'notice', 'error', 'recipient', 'id');
    }

    public function render(): void
    {
        [
            'templates' => $templates, 'lang' => $lang, 'type' => $type, 'url' => $url, 'action' => $action,
            'preview' => $preview, 'notice' => $notice, 'error' => $error, 'recipient' => $recipient, 'id' => $id,
        ] = $this->screen ?? $this->prepare();
        $profile = $templates->profile($type, $lang);
        echo '<div class="wrap"><h1>E-Mail-Vorlagen</h1>';
        Krone_Accounting_Desk::nav();
        if ($notice !== '') echo '<div class="notice notice-info"><p>' . esc_html($notice) . '</p></div>';
        if ($error !== '') echo '<div class="notice notice-error"><p>' . esc_html($error) . '</p></div>';
        echo '<form method="get" action="' . esc_url(admin_url('admin.php')) . '"><input type="hidden" name="page" value="krone-email-templates">';
        $this->select('language', 'Sprache', ['de' => 'Deutsch', 'en' => 'English'], $lang);
        $this->select('kind', 'Belegart', array_map(static function (array $labels): string { return $labels[0]; }, array_filter(Krone_Invoice_Mail_Template::TYPES, static function ($kind) {
            return !in_array($kind, ['deposit', 'final'], true) || Krone_Accounting_Profile::reason($kind) === '';
        }, ARRAY_FILTER_USE_KEY)), $type);
        echo '<button class="button">Vorlage öffnen</button></form>';
        echo '<form method="post" action="' . esc_url($url) . '">';
        wp_nonce_field('krone_mail_template_' . $lang . '_' . $type);
        $this->select('default_language', 'Standardsprache', ['de' => 'Deutsch', 'en' => 'English'], $templates->profiles()['default'] ?? 'de');
        $subject = $error !== '' && $action === 'save' ? Krone_Invoice_Archive::input($_POST, 'subject') : $profile['subject'];
        $body = $profile['body'];
        echo '<p><label>Betreff <input class="regular-text" name="subject" id="krone-mail-subject" value="' . esc_attr($subject) . '" required></label></p>';
        echo '<h2>Nachrichtentext</h2>';
        wp_editor($body, 'krone_mail_body', ['media_buttons' => false, 'textarea_rows' => 10, 'teeny' => true, 'quicktags' => true]);
        echo '<details><summary>Platzhalter einfügen</summary><p>';
        foreach (Krone_Invoice_Mail_Template::TOKENS as $token) {
            echo '<button type="button" class="button krone-mail-token" data-token="{' . esc_attr($token) . '}">{' . esc_html($token) . '}</button> ';
        }
        echo '</p><label>Ziel <select id="krone-mail-token-target"><option value="body">Nachrichtentext</option><option value="subject">Betreff</option></select></label></details>';
        echo '<p><button class="button button-primary" name="mail_template_action" value="save">Speichern</button> ';
        echo '<button class="button" name="mail_template_action" value="reset" formnovalidate>Standardvorlage wiederherstellen</button></p></form>';
        if (Krone_Accounting_Profile::live()) { echo '<p>Vorschau und Versand im Rechnungsarchiv.</p></div>'; return; }
        echo '<h2>Gespeicherte Vorlage prüfen und lokal versenden</h2><form method="post" action="' . esc_url($url) . '">';
        wp_nonce_field('krone_mail_template_' . $lang . '_' . $type);
        global $wpdb;
        $table = $wpdb->prefix . 'krone_invoice_documents';
        $relation = $type === 'replacement' ? 'AND original_document_id IS NOT NULL'
            : ($type === 'invoice' ? 'AND original_document_id IS NULL' : '');
        $documents = $wpdb->get_results($wpdb->prepare(
            "SELECT id, invoice_number FROM {$table} WHERE status = 'issued' AND document_type = %s
             AND invoice_number LIKE %s {$relation} ORDER BY id DESC LIMIT 100",
            $type === 'replacement' ? 'invoice' : $type, 'TST-%'
        ), ARRAY_A);
        $choices = [0 => 'Bitte Testbeleg wählen'] + array_column($documents, 'invoice_number', 'id');
        if ($preview && !isset($choices[$id])) {
            $choices[$id] = $preview['invoice_number'];
        }
        echo '<p>';
        $this->select('document_id', 'Ausgestellter Testbeleg', $choices, (string) $id);
        echo '<label>Empfänger <input type="email" name="recipient" '.(Krone_Payment_Review::active()?'readonly placeholder="Aus VikBooking"':'required').' value="' . esc_attr($recipient) . '"></label> ';
        echo '<button class="button" name="mail_template_action" value="preview">Vorschau</button></p>';
        if ($preview) {
            echo '<p>' . esc_html($preview['recipient'] . ' · ' . strtoupper($lang) . ' · ' . $preview['document_type']
                . ' · ' . $preview['invoice_number']) . '</p><p><strong>' . esc_html($preview['subject']) . '</strong></p>';
            echo Krone_Invoice_Mail_Template::previewFrame($preview);
            echo '<p>PDF-Anhang ' . esc_html($preview['filename'] . ' · SHA-256 ' . $preview['pdf_sha256']) . '</p>';
            echo '<input type="hidden" name="preview_hash" value="' . esc_attr($preview['content_hash']) . '">';
            echo '<input type="hidden" name="request_token" value="' . esc_attr(Krone_Invoice_Mailer::token($preview['content_hash'])) . '">';
            echo '<p><label><input type="checkbox" name="confirm" value="1"> Testversand ausdrücklich bestätigen</label> ';
            echo '<button class="button" name="mail_template_action" value="send">Testversand</button> ';
            echo '<button class="button" name="mail_template_action" value="resend">Bewusster Neuversand</button></p>';
        }
        echo '</form></div>';
        echo '<script>
document.querySelectorAll(".krone-mail-token").forEach(function(button) {
    button.addEventListener("click", function() {
        var subject = document.getElementById("krone-mail-token-target").value === "subject";
        var token = button.dataset.token;
        if (subject && token === "{hotel_logo}") return;
        var editor = !subject && window.tinymce && window.tinymce.get("krone_mail_body");
        if (editor && !editor.isHidden()) {
            editor.execCommand("mceInsertContent", false, token);
        } else {
            var field = document.getElementById(subject ? "krone-mail-subject" : "krone_mail_body");
            field.setRangeText(token, field.selectionStart, field.selectionEnd, "end");
            field.focus();
        }
    });
});
</script>';
    }

    private function select(string $name, string $label, array $choices, string $current): void
    {
        echo '<label>' . esc_html($label) . ' <select name="' . esc_attr($name) . '">';
        foreach ($choices as $value => $text) {
            echo '<option value="' . esc_attr((string) $value) . '"' . selected($current, (string) $value, false) . '>'
                . esc_html($text) . '</option>';
        }
        echo '</select></label> ';
    }
}
