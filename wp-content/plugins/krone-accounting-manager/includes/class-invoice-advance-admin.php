<?php

declare(strict_types=1);

final class Krone_Invoice_Advance_Admin
{
    private $store;
    private $preview;
    private $blocked;
    private $inputs = [];
    private $action = '';

    public function __construct(Krone_Invoice_Store $store)
    {
        $this->store = $store;
    }

    public function handle(int $booking, array $post): string
    {
        $action = Krone_Invoice_Archive::input($post, 'krone_advance_action');
        if ($action === '') {
            return '';
        }
        if (!in_array($action, ['deposit', 'final', 'payment', 'issue', 'cancel', 'resume'], true)
            || !current_user_can('manage_options')
            || !wp_verify_nonce(Krone_Invoice_Archive::input($post, '_wpnonce'), 'krone_advance_' . $action)) {
            wp_die('Keine Berechtigung oder ungültiger Sicherheitsnonce.', '', ['response' => 403]);
        }
        Krone_Accounting_Profile::check('deposit');
        Krone_Invoice_Correction_Case::authorize();
        $this->action = $action;
        foreach (['rate_id', 'mode', 'cents', 'basis', 'tax_rate', 'performed', 'extension', 'evidence', 'payment',
            'reference', 'amount', 'paid_on', 'target', 'allocated'] as $name) {
            $this->inputs[$name] = sanitize_text_field(Krone_Invoice_Archive::input($post, $name));
        }
        $issuer = new Krone_Invoice_Issuer($this->store);
        if ($action === 'cancel') {
            $this->blocked = (new Krone_Invoice_Advance($this->store))->blockedCancellation($booking);
            return '';
        }
        if ($action === 'resume') {
            $id = Krone_Invoice_Archive::id(Krone_Invoice_Archive::input($post, 'document_id'));
            $doc = $this->store->byId($id);
            if (!$doc || (int) $doc['booking_id'] !== $booking || !in_array($doc['document_type'], ['deposit', 'final'], true)) {
                throw new DomainException('Der gewählte Beleg gehört nicht zu diesem Anzahlungsablauf.');
            }
            return 'Ausgestellt · ' . $issuer->retry($id)['document']['invoice_number'];
        }
        if ($action === 'payment') {
            $this->confirm($post);
            $payment = array_filter($this->inputs, static function (string $value): bool { return $value !== ''; });
            $issuer->advancePayment($booking, $payment);
            $this->inputs = [];
            return 'Synthetische Zahlungszuordnung gespeichert.';
        }
        $kind = $action === 'issue' ? Krone_Invoice_Archive::input($post, 'kind') : $action;
        if (!in_array($kind, ['deposit', 'final'], true)) {
            throw new DomainException('Unbekannte Belegart.');
        }
        $fields = $kind === 'deposit' ? ['rate_id', 'mode', 'cents', 'basis', 'tax_rate'] : ['performed', 'extension', 'evidence'];
        $request = array_intersect_key($this->inputs, array_flip($fields));
        if ($action === 'issue') {
            $this->action = $kind;
            $this->confirm($post);
            $issued = $issuer->issueAdvance($booking, $kind, $request, Krone_Invoice_Archive::input($post, 'preview_hash'));
            $this->inputs = [];
            return 'Ausgestellt · ' . $issued['invoice_number'];
        }
        $this->preview = $issuer->previewAdvance($booking, $kind, $request);
        return '';
    }

    public function render(int $booking): void
    {
        Krone_Accounting_Profile::check('deposit');
        $service = new Krone_Invoice_Advance($this->store);
        try {
            $source = $service->source($booking);
            $docs = $this->store->advanceDocuments($booking);
        } catch (DomainException $error) {
            echo '<p>' . esc_html($error->getMessage()) . '</p>';
            return;
        }
        echo '<h2>Anzahlungen und Schlussrechnung · Buchung ' . $booking . '</h2>';
        $pending = $final = null;
        $paymentRows = $service->active($source['revisions']);
        foreach ($docs as $doc) {
            $issued = $doc['status'] === 'issued';
            $snapshot = $service->snapshot($doc);
            $paid = array_sum(array_map('intval', array_column(array_filter($paymentRows, static function (array $row) use ($doc): bool {
                return (int) $row['target_id'] === (int) $doc['id'];
            }), 'amount_cents')));
            $status = $issued ? 'Ausgestellt' : 'Reserviert';
            if ($doc['document_type'] === 'deposit' && $issued) {
                $status = $paid === 0 ? 'Unbezahlt' : ($paid < (int) $doc['original_gross_cents'] ? 'Teilbezahlt' : 'Vollständig bezahlt');
                $status .= ' · Zahlung ' . $this->money($paid);
            }
            echo '<p><a href="' . esc_url(admin_url('admin.php?page=krone-invoices&document_id=' . (int) $doc['id'])) . '">'
                . esc_html($doc['invoice_number']) . '</a> · ' . esc_html($status . ' · ' . $this->money((int) $doc['original_gross_cents'])) . '</p>';
            if (!$issued) $pending = $doc;
            if ($doc['document_type'] === 'final' && $issued) $final = $snapshot;
        }
        if ($final) {
            echo '<p>Offene Anzahlungsforderungen sind durch die Schlussrechnung abgelöst.</p>';
            $this->summary($final);
            return;
        }
        if ($pending) {
            echo '<p>' . esc_html($pending['failure_message'] ?? '') . '</p>';
            $this->form($booking, 'resume');
            echo '<input type="hidden" name="document_id" value="' . (int) $pending['id'] . '">';
            $this->button('Reservierten Beleg wiederaufnehmen');
            return;
        }
        if ($this->preview) {
            $this->summary($this->preview);
            $this->form($booking, 'issue');
            foreach ($this->preview['request'] + ['kind' => $this->preview['kind'], 'preview_hash' => $this->preview['hash']] as $name => $value) {
                echo '<input type="hidden" name="' . esc_attr($name) . '" value="' . esc_attr($value) . '">';
            }
            $this->checkbox('confirmed', 'Vorschau geprüft und Ausstellung bestätigen', []);
            $this->button('Beleg ausstellen');
        }
        if ($docs) {
            $this->form($booking, 'payment');
            echo '<h3>Zahlung zuordnen</h3>';
            $this->select('payment', 'Zahlung', [0 => 'Neues synthetisches Ereignis'] + array_map(function (array $event): string {
                return $event['reference'] . ' · ' . $this->money((int) $event['amount_cents']);
            }, $source['payments']), 'payment');
            echo '<details' . ($this->action === 'payment' ? ' open' : '') . '><summary>Angaben für einen neuen Zahlungseingang</summary>';
            $this->input('reference', 'Synthetische TST-Referenz', 'payment');
            $this->input('amount', 'Bestätigter Eingang in Cent', 'payment', 'number');
            $this->input('paid_on', 'Tatsächliches Zahlungsdatum', 'payment', 'date');
            echo '</details>';
            $this->select('target', 'Ziel', [0 => 'Weitere Zahlung nach Leistung'] + array_column($docs, 'invoice_number', 'id'), 'payment');
            $this->input('tax_rate', 'Steuersatz in Basispunkten, falls der Beleg mehrere Sätze enthält', 'payment', 'number');
            $this->input('allocated', 'Zuordnungsbetrag in Cent, leer für den gesamten Eingang', 'payment', 'number');
            $this->checkbox('confirmed', 'Synthetisches Zahlungsereignis und Zuordnung bestätigt', []);
            $this->button('Zuordnung speichern');

            $this->form($booking, 'final');
            echo '<h3>Schlussrechnung vorbereiten</h3>';
            $this->checkbox('performed', 'Die Leistungen wurden wie in der Buchung dokumentiert erbracht', $this->values('final'));
            echo '<details' . ($this->action === 'final' && $this->inputs['extension'] === '1' ? ' open' : '') . '><summary>Genehmigte Aufenthaltsverlängerung</summary>';
            $this->checkbox('extension', 'Zusatznacht bei unverändertem Empfänger bestätigen', $this->values('final'));
            $this->input('evidence', 'Referenz des Leistungsnachweises', 'final');
            echo '</details>';
            $this->button('Schlussrechnung prüfen');

            $this->form($booking, 'cancel');
            $this->button('Stornofall nach Zahlung prüfen');
            if ($this->blocked) {
                echo '<p><strong>Storno gesperrt.</strong> Vereinnahmt ' . esc_html($this->money($this->blocked['paid']))
                    . '. Die steuerliche Behandlung und ein möglicher Rückfluss erfordern eine gesonderte Freigabe.</p>';
                foreach ($this->blocked['reversals'] as $entry) {
                    $amounts = $entry['amounts'];
                    echo '<p>' . esc_html($entry['number'] . ' · ' . ($entry['rate'] / 100) . ' % · Rechnerische Gegenbuchung netto '
                        . $this->money($amounts['net']) . ' · USt ' . $this->money($amounts['tax'])
                        . ' · Brutto ' . $this->money($amounts['gross'])) . '</p>';
                }
            }
        }
        if (wp_date('Y-m-d') >= wp_date('Y-m-d', (int) $source['booking']['checkout'])) {
            if (!$docs) {
                echo '<p>Der Aufenthalt ist abgeschlossen. Eine Anzahlungsrechnung kann nur vor dem Abreisetag vorbereitet werden.</p>';
            }
            return;
        }
        $this->form($booking, 'deposit');
        echo '<h3>Anzahlungsrechnung vorbereiten</h3>';
        $this->input('rate_id', 'Ratenreferenz, z. B. A1', 'deposit');
        $this->select('mode', 'Berechnung', ['fixed' => 'Festbetrag', 'percent' => 'Prozentsatz'], 'deposit');
        $this->input('cents', 'Festbetrag in Cent', 'deposit', 'number');
        $this->input('basis', 'Prozentsatz in Basispunkten, z. B. 2500 für 25 %', 'deposit', 'number');
        $this->input('tax_rate', 'Steuersatz in Basispunkten, nur bei Festbetrag und mehreren Sätzen', 'deposit', 'number');
        $this->button('Anzahlung prüfen');
    }

    private function summary(array $snapshot): void
    {
        echo '<h3>' . ($snapshot['kind'] === 'deposit' ? 'Vorschau der Anzahlung' : 'Abrechnung der Leistungen') . '</h3>';
        if (!empty($snapshot['positions'])) {
            echo '<table class="widefat striped"><thead><tr><th>Leistung</th><th>Netto</th><th>USt</th><th>Brutto</th></tr></thead><tbody>';
            foreach ($snapshot['positions'] as $position) {
                echo '<tr><th scope="row">' . esc_html($position['name']) . '</th>';
                foreach (['net', 'tax', 'gross'] as $key) {
                    echo '<td>' . esc_html($this->money($position[$key])) . '</td>';
                }
                echo '</tr>';
            }
            echo '</tbody></table>';
        }
        foreach ($snapshot['totals']['rates'] as $rate => $group) {
            echo '<p>' . esc_html(($rate / 100) . ' % · Netto ' . $this->money($group['net']) . ' · USt '
                . $this->money($group['tax']) . ' · Brutto ' . $this->money($group['gross'])) . '</p>';
        }
        foreach ($snapshot['deductions'] ?? [] as $deduction) {
            echo '<p>' . esc_html($deduction['number'] . ' · ' . $deduction['date'] . ' · ' . ($deduction['rate'] / 100) . ' % · Netto '
                . $this->money($deduction['amounts']['net']) . ' · USt ' . $this->money($deduction['amounts']['tax'])
                . ' · Verrechnet ' . $this->money($deduction['amounts']['gross'])) . '</p>';
        }
        if ($snapshot['kind'] === 'final') {
            echo '<p>' . esc_html('Steuerlicher Restbetrag ' . $this->money($snapshot['residual']['gross'])
                . ' · Bestätigte Zahlungen ' . $this->money($snapshot['paid'])
                . ' · Weitere Zahlungen ' . $this->money($snapshot['other'])
                . ' · Verbleibender Zahlbetrag ' . $this->money($snapshot['due'])
                . ' · Überzahlung zur manuellen Klärung ' . $this->money($snapshot['excess'])) . '</p>';
        }
    }

    private function values(string $action): array
    {
        return $this->action === $action ? $this->inputs : [];
    }

    private function confirm(array $post): void
    {
        if (Krone_Invoice_Archive::input($post, 'confirmed') !== '1') {
            throw new DomainException('Bitte den Vorgang ausdrücklich bestätigen.');
        }
    }

    private function form(int $booking, string $action): void
    {
        echo '<form method="post" action="' . esc_url(admin_url('admin.php?page=krone-invoices&advance_booking=' . $booking)) . '">';
        wp_nonce_field('krone_advance_' . $action);
        echo '<input type="hidden" name="krone_advance_action" value="' . esc_attr($action) . '">';
    }

    private function checkbox(string $key, string $label, array $values): void
    {
        echo '<p><label><input type="checkbox" name="' . esc_attr($key) . '" value="1"'
            . checked($values[$key] ?? '', '1', false) . '> ' . esc_html($label) . '</label></p>';
    }

    private function input(string $key, string $label, string $action, string $type = 'text'): void
    {
        echo '<p><label>' . esc_html($label) . ' <input name="' . esc_attr($key) . '" type="' . esc_attr($type)
            . '" value="' . esc_attr($this->values($action)[$key] ?? '') . '"></label></p>';
    }

    private function select(string $key, string $label, array $options, string $action): void
    {
        echo '<p><label>' . esc_html($label) . ' <select name="' . esc_attr($key) . '">';
        foreach ($options as $value => $text) {
            echo '<option value="' . esc_attr((string) $value) . '"' . selected($this->values($action)[$key] ?? '', $value, false)
                . '>' . esc_html($text) . '</option>';
        }
        echo '</select></label></p>';
    }

    private function button(string $label): void
    {
        echo '<p><button class="button">' . esc_html($label) . '</button></p></form>';
    }

    private function money(int $value): string
    {
        return number_format($value / 100, 2, ',', '.') . ' €';
    }
}
