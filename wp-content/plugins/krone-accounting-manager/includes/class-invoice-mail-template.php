<?php

declare(strict_types=1);

final class Krone_Invoice_Mail_Template
{
    public const OPTION = 'krone_invoice_mail_profiles';
    public const TYPES = [
        'invoice' => ['Rechnung', 'Invoice'], 'cancellation' => ['Stornorechnung', 'Cancellation invoice'],
        'replacement' => ['Ersatzrechnung', 'Replacement invoice'], 'deposit' => ['Anzahlungsrechnung', 'Deposit invoice'],
        'final' => ['Schlussrechnung', 'Final invoice'],
    ];
    public const TOKENS = [
        'salutation', 'anrede', 'first_name', 'last_name', 'customer_name', 'company_name', 'booking_id', 'invoice_number',
        'issue_date', 'document_type', 'checkin_date', 'checkout_date', 'rooms_booked', 'num_nights', 'total', 'total_paid',
        'remaining_balance', 'hotel_name', 'hotel_address', 'hotel_phone', 'hotel_email', 'hotel_logo',
    ];

    public static function kind(array $document): string
    {
        $type = $document['document_type'] ?? 'invoice';
        return $type === 'invoice' && !empty($document['original_document_id']) ? 'replacement' : $type;
    }

    public function language(array $document, string $requested): string
    {
        if (in_array($requested, ['de', 'en'], true)) {
            return $requested;
        }
        $customer = json_decode($document['customer_snapshot'] ?? '{}', true);
        $language = strtolower(substr((string) ($customer['language'] ?? ''), 0, 2));
        if (in_array($language, ['de', 'en'], true)) {
            return $language;
        }
        return $this->profiles()['default'] ?? 'de';
    }

    public function profiles(): array
    {
        $profiles = get_option(Krone_Accounting_Profile::live()?'krone_live_mail_profiles':self::OPTION, []);
        return is_array($profiles) ? $profiles : [];
    }

    public function profile(string $type, string $lang): array
    {
        $title = self::TYPES[$type][$lang === 'en' ? 1 : 0];
        $saved = $this->profiles()[$lang][$type] ?? null;
        if ($saved && empty($saved['standard'])) {
            return $saved;
        }
        $legacy = Krone_Accounting_Profile::live()?[]:get_option('krone_invoice_mail_templates', []);
        if (!$saved && $type === 'invoice' && !empty($legacy['subject_' . $lang]) && !empty($legacy['body_' . $lang])) {
            $subject = $legacy['subject_' . $lang];
            $body = wpautop(esc_html($legacy['body_' . $lang]));
            return ['subject' => $subject, 'body' => $body, 'version' => 'legacy-text-v1', 'plain' => $legacy['body_' . $lang]];
        }
        if ($lang === 'en') {
            $subject = $title . ' {invoice_number} – Hotel Krone';
            $body = '<h4>{salutation},</h4><p>Please find your {document_type} for your reservation attached.</p>'
                . '<p>Thank you for choosing our hotel. We look forward to welcoming you again.</p><p>Kind regards,<br>Your Krone team</p>';
        } else {
            $subject = $type === 'invoice' ? 'Rechnung für deine Reservierung' : $title . ' {invoice_number} – Hotel Krone';
            $body = '<h4>{salutation},</h4><p>Anbei finden Sie Ihre {document_type} für Ihre Reservierung.</p>'
                . '<p>Vielen Dank, dass Sie sich für unser Haus entschieden haben. Wir freuen uns, Sie wieder begrüßen zu dürfen.</p>'
                . '<p>Mit besten Grüßen<br>Ihr Krone-Team</p>';
        }
        return ['subject' => $subject, 'body' => $body, 'version' => 'krone-native-mail-v1'];
    }

    public function sanitize(string $subject, string $body): array
    {
        $subject = sanitize_text_field($subject);
        if ($subject === '' || strlen($subject) > 200 || strlen($body) > 24000 || trim($body) === ''
            || preg_match('/<\s*\?|<\s*\/?\s*(script|style|iframe|object|embed)\b/i', $body)) {
            throw new DomainException('Betreff oder HTML-Inhalt ungültig. Ausführbarer Code ist gesperrt.');
        }
        $this->validateTokens($subject, false);
        $this->validateTokens($body, true);
        $tags = array_fill_keys(['p', 'br', 'b', 'strong', 'i', 'em', 'u', 'h2', 'h3', 'h4', 'ul', 'ol', 'li', 'blockquote', 'hr'], []);
        $body = wp_kses($body, $tags);
        if (trim(wp_strip_all_tags($body)) === '') {
            throw new DomainException('Der Nachrichtentext ist leer.');
        }
        return ['subject' => $subject, 'body' => $body, 'version' => 'krone-mail-' . hash('sha256', $subject . "\n" . $body)];
    }

    private function validateTokens(string $content, bool $html): void
    {
        if ($html && preg_match('/<[^>]*[{}][^>]*>/s', $content)) {
            throw new DomainException('Platzhalter sind nur als Text im HTML zulässig.');
        }
        preg_match_all('/\{([^{}]*)\}/', $content, $matches);
        foreach ($matches[1] as $token) {
            if (!in_array($token, self::TOKENS, true) || (!$html && $token === 'hotel_logo')) {
                throw new DomainException('Nicht unterstützter E-Mail-Platzhalter {' . $token . '}.');
            }
        }
        if (preg_match('/[{}]/', preg_replace('/\{[^{}]*\}/', '', $content))) {
            throw new DomainException('Ein E-Mail-Platzhalter ist unvollständig.');
        }
    }

    public function render(array $document, string $recipient, string $lang): array
    {
        Krone_Accounting_Profile::document($document);
        $type = self::kind($document);
        if (!isset(self::TYPES[$type])) {
            throw new DomainException('Für diese Belegart fehlt eine E-Mail-Vorlage.');
        }
        $profile = $this->profile($type, $lang);
        $safe = $this->sanitize($profile['subject'], $profile['body']);
        $c = json_decode($document['customer_snapshot'] ?? '{}', true) ?: [];
        $draft = json_decode($document['draft_snapshot'] ?? '{}', true) ?: [];
        $details = $draft['invoice_details'] ?? [];
        $en = $lang === 'en';
        $name = trim((string) ($c['name'] ?? '')) ?: (trim((string) ($c['company'] ?? '')) ?: ($en ? 'Guest' : 'Gast'));
        $title = $c['salutation'] ?? '';
        $native = $title === 'Herr' ? 'geehrter Herr' : ($title === 'Frau' ? 'geehrte Frau' : 'geehrte Damen und Herren');
        $salutation = $en ? 'Hello ' . $name : (in_array($title, ['Herr', 'Frau'], true) ? 'Sehr ' . $native . ' ' . (trim((string) ($c['last_name'] ?? '')) ?: $name) : 'Guten Tag ' . $name);
        $payment = $type === 'final' ? ($draft['advance'] ?? []) : ($draft['correction']['payment'] ?? []);
        $paid = $draft['payment_review']['ota']['guest'] ?? $payment['paid'] ?? ($type === 'invoice' ? ($draft['paid_observed'] ?? null) : null);
        $gross = isset($document['original_gross_cents']) ? (int) $document['original_gross_cents'] : null;
        $due = $payment['due'] ?? ($type === 'invoice' && isset($paid, $gross) ? max(0, $gross - $paid) : null);
        $currency = $document['currency'] ?? 'EUR';
        $amount = static function ($value) use ($en, $currency): ?string {
            return is_int($value) ? number_format($value / 100, 2, $en ? '.' : ',', $en ? ',' : '.') . ' ' . $currency : null;
        };
        $path = WP_PLUGIN_DIR . '/vikbooking/admin/resources/16.png';
        $logo = is_readable($path) && filesize($path) <= 262144 ? file_get_contents($path) : false;
        $identity=$draft['invoice_design']['identity'] ?? [];
        if (Krone_Payment_Review::active()) {
            $logo=base64_decode($draft['invoice_design']['logo_base64'] ?? '',true);
            if (!$logo || strlen($logo)>262144 || !hash_equals($draft['invoice_design']['logo_sha256'] ?? '',hash('sha256',$logo))) {
                throw new DomainException('Archiviertes Logo prüfen.');
            }
        }
        if (!$logo || substr($logo, 0, 8) !== "\x89PNG\r\n\x1a\n") {
            throw new DomainException('Das lokale Krone-Logo ist nicht verfügbar.');
        }
        $img = '<img src="cid:krone-hotel-logo" alt="Hotel zur Krone" width="160" style="display:block;width:160px;max-width:100%;height:auto;margin:0 auto">';
        $values = [
            'salutation' => $salutation, 'anrede' => $en ? 'guest' : $native,
            'first_name' => $c['first_name'] ?? null, 'last_name' => $c['last_name'] ?? null, 'customer_name' => $name,
            'company_name' => $c['company'] ?? null, 'booking_id' => $document['booking_id'] ?? null,
            'invoice_number' => $document['invoice_number'] ?? null, 'issue_date' => $document['issue_date'] ?? null,
            'document_type' => self::TYPES[$type][$en ? 1 : 0], 'checkin_date' => $document['service_from'] ?? null,
            'checkout_date' => $document['service_to'] ?? null, 'rooms_booked' => implode(', ', array_column($details['rooms'] ?? [], 'name')),
            'num_nights' => $details['nights'] ?? null, 'total' => $amount($gross), 'total_paid' => $amount($paid),
            'remaining_balance' => $amount($due), 'hotel_name' => 'Hotel Gasthaus Zur Krone',
            'hotel_address' => 'Aschaffenburger Str. 33 · 63857 Waldaschaff', 'hotel_phone' => '06095/9939951',
            'hotel_email' => 'hotel@zur-krone-waldaschaff.de',
        ];
        foreach (['hotel','address','phone','email'] as $field) {
            if (isset($identity[$field])) $values[$field==='hotel'?'hotel_name':'hotel_'.$field]=$identity[$field];
        }
        $subject = $this->replace($safe['subject'], $values, false, $img);
        $bodyHtml = $this->replace($safe['body'], $values, true, $img);
        if (in_array($type,['cancellation','replacement'],true) && Krone_Payment_Review::active()
            && preg_match('/erstatt|rückzahl|refund|reimburs|zurückgezahlt/iu', $subject.' '.wp_strip_all_tags($bodyHtml).' '.($profile['plain'] ?? ''))) {
            throw new DomainException('Korrekturmail ohne Rückzahlungsaussage erforderlich.');
        }
        $paymentLocked = Krone_Payment_Review::active() || isset($draft['payment_review']) || $type === 'cancellation' || ($type === 'final' && ($due === 0 || !empty($payment['excess'])));
        if (Krone_Payment_Review::active()) {
            $text=html_entity_decode(wp_strip_all_tags($subject.' '.$bodyHtml.' '.($profile['plain'] ?? '')));
            if (preg_match('/überweis|begleich|zahlungsaufforder|zahlen sie|bitte\s+zahl|\bpay\b|payment (required|due)|transfer (the|your)|erstattet|refunded/iu',$text)) {
                throw new DomainException('Bitte eine neutrale Versandvorlage verwenden.');
            }
            $summary=$values['document_type'].' '.$document['invoice_number'].' · '.$document['service_from'].' – '.$document['service_to']
                .' · '.$amount($gross);
            if ($type!=='cancellation') {
                $balance=$draft['payment_review']['due'] ?? $due;
                if (($draft['payment_review']['ota']['model']??'')==='ota')
                    $summary.=($en?' · Paid via Booking.com ':' · Bezahlt über Booking.com ').$amount($paid);
                if (!is_int($balance)) throw new DomainException('Offener Betrag ungeklärt.');
                $summary.=' · '.($en?'As of ':'Stand ').$document['issue_date'].' · ';
                $summary.=(!empty($payment['excess']) ? ($en?'Credit ':'Guthaben ').$amount($payment['excess'])
                    : ($en?'Outstanding ':'Offen ').$amount($balance));
            }
            $bodyHtml.='<p>'.esc_html($summary).'</p>';
            if (isset($profile['plain'])) $profile['plain'].="\n".$summary;
        }
        if ($paymentLocked && preg_match('/\b(überweisen|zahlungsaufforderung|zahlen\s+sie|bitte\s+zahl\w*|pay\s+now|please\s+pay|payment\s+(required|due))\b/iu', $subject . ' ' . html_entity_decode(wp_strip_all_tags($bodyHtml)))) {
            throw new DomainException('Diese Belegkonstellation erlaubt keine Zahlungsaufforderung.');
        }
        if ($type === 'final' && !empty($payment['excess'])) {
            if (preg_match('/\b(?:erstatt\w*|rückzahl\w*|refund\w*)\b/iu', $subject . ' ' . html_entity_decode(wp_strip_all_tags($bodyHtml)))) {
                throw new DomainException('Bei Überzahlung darf die Vorlage keine Rückerstattung ausweisen.');
            }
            $bodyHtml .= '<p>' . ($en ? 'Overpayment requires manual review.' : 'Überzahlung zur manuellen Klärung.') . '</p>';
        }
        $body = isset($profile['plain']) ? $this->replace($profile['plain'], $values, false, $img)
            : trim(html_entity_decode(wp_strip_all_tags(str_replace(['</p>', '</h4>', '<br>', '<br />'], "\n", $bodyHtml)), ENT_QUOTES, 'UTF-8'));
        $html = '<!doctype html><html lang="' . esc_attr($lang) . '"><body style="margin:0;background:#f6f3eb">'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0"><tr><td align="center">'
            . '<table role="presentation" width="600" cellspacing="0" cellpadding="0" style="width:100%;max-width:600px;background:#fff;color:#2d271f;font-family:Verdana,Arial,sans-serif">'
            . '<tr><td align="center" style="padding:24px;border-bottom:2px solid #d5c49c">'
            . (strpos($bodyHtml, 'cid:krone-hotel-logo') === false ? $img : '')
            . '<h1 style="font-size:22px;margin:12px 0 0">Hotel zur Krone</h1></td></tr>'
            . '<tr><td style="padding:24px;font-size:15px;line-height:1.55">' . $bodyHtml . '</td></tr>'
            . '<tr><td style="padding:20px;background:#f1ebdb;font-size:12px;line-height:1.55"><strong>Hotel Gasthaus Zur Krone</strong><br>'
            . 'Aschaffenburger Str. 33 · 63857 Waldaschaff<br>06095/9939951 · hotel@zur-krone-waldaschaff.de<br>'
            . 'BZ Bau und Gastro GmbH</td></tr></table></td></tr></table></body></html>';
        $message = [
            'recipient' => trim($recipient), 'language' => $lang, 'subject' => $subject, 'body' => $body, 'html' => $html,
            'from_name' => 'Hotel Krone', 'from_email' => 'rechnung@example.test', 'version' => $profile['version'],
            'filename' => sanitize_file_name($document['invoice_number'] . '.pdf'), 'logo' => base64_encode($logo),
            'document_type' => self::TYPES[$type][$en ? 1 : 0], 'invoice_number' => $document['invoice_number'],
            'pdf_sha256' => (string) ($document['pdf_sha256'] ?? ''), 'pdf_bytes' => (int) ($document['pdf_bytes'] ?? 0),
        ];
        $message['profile'] = Krone_Accounting_Profile::name();
        if (Krone_Accounting_Profile::mode()==='production') {
            $message['from_name']=$identity['hotel'] ?? '';
            $message['from_email']=$identity['email'] ?? '';
            $message['html']=strtr($html,[
                'Hotel zur Krone'=>esc_html($message['from_name']),
                'Hotel Gasthaus Zur Krone'=>esc_html($message['from_name']),
                'Aschaffenburger Str. 33 · 63857 Waldaschaff'=>esc_html($identity['address']),
                '06095/9939951'=>esc_html($identity['phone']),
                'hotel@zur-krone-waldaschaff.de'=>esc_html($message['from_email']),
                'BZ Bau und Gastro GmbH'=>esc_html($identity['legal']),
            ]);
        }
        if (Krone_Accounting_Profile::staging()) {
            if (!defined('KRONE_TEST_FROM') || !is_email(KRONE_TEST_FROM)) throw new DomainException('Testabsender konfigurieren.');
            $message['from_email']=KRONE_TEST_FROM;
            $message['subject']='[TEST] '.$message['subject'];
        }
        if (Krone_Accounting_Profile::sandboxDocument($document)) {
            $message['subject']='[TEST] '.$message['subject'];
            $message['body']="Stripe-Sandbox · Testbeleg\n".$message['body'];
            $message['html']=str_replace('<h1 ', '<p>Stripe-Sandbox · Testbeleg</p><h1 ', $message['html']);
        }
        $message['content_hash'] = self::hash($message);
        return $message;
    }

    public static function hash(array $message): string
    {
        unset($message['content_hash']);
        return hash('sha256', wp_json_encode($message, JSON_THROW_ON_ERROR));
    }

    public static function previewFrame(array $message): string
    {
        $html = str_replace('src="cid:krone-hotel-logo"', 'src="data:image/png;base64,' . ($message['logo'] ?? '') . '"', $message['html']);
        return '<iframe title="E-Mail-Vorschau" sandbox srcdoc="' . esc_attr($html) . '" style="width:100%;max-width:650px;height:420px;border:1px solid #ccc"></iframe>';
    }

    private function replace(string $template, array $values, bool $html, string $img): string
    {
        return preg_replace_callback('/\{([a-z_]+)\}/', static function (array $match) use ($values, $html, $img): string {
            if ($match[1] === 'hotel_logo' && $html) {
                return $img;
            }
            $value = $values[$match[1]] ?? null;
            if ($value === null || (string) $value === '') {
                throw new DomainException('Erforderlicher E-Mail-Wert fehlt: ' . $match[0]);
            }
            return $html ? esc_html((string) $value) : sanitize_text_field((string) $value);
        }, $template);
    }
}
