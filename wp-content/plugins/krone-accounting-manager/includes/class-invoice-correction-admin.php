<?php

declare(strict_types=1);

final class Krone_Invoice_Correction_Admin
{
    private $store;
    private $preview;
    private $formDocumentId;
    private $formInputs = [];

    public function __construct(Krone_Invoice_Store $store)
    {
        $this->store = $store;
    }

    public function handle(array $get, array $post): string
    {
        if (!isset($post['krone_case_action'])) {
            return '';
        }
        $action = Krone_Invoice_Archive::input($post, 'krone_case_action');
        if (!in_array($action, ['payment', 'preview', 'issue', 'resume'], true)
            || !current_user_can('manage_options')
            || !wp_verify_nonce(Krone_Invoice_Archive::input($post, '_wpnonce'), 'krone_case_' . $action)) {
            wp_die('Keine Berechtigung oder ungültiger Sicherheitsnonce.', '', ['response' => 403]);
        }
        Krone_Invoice_Correction_Case::authorize();
        $id = Krone_Invoice_Archive::id(Krone_Invoice_Archive::input($get, 'document_id'));
        $document = $this->store->byId($id);
        if (!$document) {
            throw new DomainException('Der gewählte Beleg fehlt.');
        }
        $service = new Krone_Invoice_Correction_Case($this->store);
        $issuer = new Krone_Invoice_Issuer($this->store);
        if ($action === 'payment') {
            if (Krone_Invoice_Archive::input($post, 'confirmed') !== '1') {
                throw new DomainException('Bitte das synthetische Zahlungsereignis bestätigen.');
            }
            $service->recordPayment(
                $document, Krone_Invoice_Archive::input($post, 'reference'),
                Krone_Invoice_Archive::id(Krone_Invoice_Archive::input($post, 'amount_cents')),
                Krone_Invoice_Archive::input($post, 'paid_on')
            );
            return 'Synthetische Zahlung erfasst.';
        }
        if ($action === 'resume') {
            $case = $issuer->resumeCorrectionCase((int) $document['booking_id']);
            return 'Korrekturvorgang abgeschlossen. Vorgangs-ID ' . (int) $case['id'];
        }

        $inputs = [];
        foreach (['type', 'reason', 'evidence', 'claim_cancelled', 'same_recipient', 'street', 'house', 'zip', 'city', 'country',
            'no_fee', 'position', 'gross_cents', 'label', 'service_on', 'not_billed'] as $field) {
            $value = Krone_Invoice_Archive::input($post, $field);
            $inputs[$field] = $field === 'reason' ? sanitize_textarea_field($value) : sanitize_text_field($value);
        }
        $this->formDocumentId = $id;
        $this->formInputs = $inputs;
        if ($action === 'preview') {
            if ($this->store->correctionBlockReason((int) $document['booking_id']) !== '') {
                throw new DomainException('Für die Buchung ist bereits ein Storno- oder Korrekturvorgang vorhanden.');
            }
            $this->preview = $service->preview($document, $inputs['type'], $inputs['reason'], $inputs['evidence'], $inputs);
            $this->preview['inputs'] = $inputs;
            return '';
        }
        if (Krone_Invoice_Archive::input($post, 'confirmed') !== '1') {
            throw new DomainException('Bitte die gemeinsame Ausstellung ausdrücklich bestätigen.');
        }
        $case = $issuer->issueCorrectionCase($id, $inputs['type'], $inputs['reason'], $inputs['evidence'], $inputs,
            Krone_Invoice_Archive::input($post, 'preview_hash'));
        return 'Korrekturvorgang abgeschlossen. Vorgangs-ID ' . (int) $case['id'];
    }

    public function render(array $document): void
    {
        if (Krone_Accounting_Profile::live() && !Krone_Accounting_Profile::sandboxDocument($document) && str_starts_with($document['invoice_number'],'TST-')) return;
        if ((!Krone_Accounting_Profile::live() && (!Krone_Accounting_Profile::testSite() || !defined('DISABLE_WP_CRON') || !DISABLE_WP_CRON))
            || !current_user_can('manage_options')) {
            return;
        }
        $case = $this->store->correctionCase((int) $document['booking_id']);
        if (Krone_Payment_Review::active()) Krone_Refund_Review::archive((int) $document['booking_id']);
        if ($case) {
            $this->renderCase($case, (int) $document['id']);
            return;
        }
        $draft = json_decode($document['draft_snapshot'], true);
        if ($document['status'] !== 'issued' || $document['document_type'] !== 'invoice' || !empty($document['original_document_id'])
            || !Krone_Invoice_Correction_Case::channel($draft)
            || ($draft['invoice_design']['version'] ?? '') !== 'krone-native-v1.0'
            || $this->store->correctionBlockReason((int) $document['booking_id']) !== '') {
            return;
        }

        echo '<h3>Korrekturvorgang</h3>';
        if (Krone_Payment_Review::active() && !$this->preview) {
            try {
                $state=Krone_Refund_Review::state((int)$document['booking_id']);
                if ($state['automatic_refund'] && $state['approved'] && $state['rule']==='free') {
                    $inputs=array_fill_keys(['same_recipient','street','house','zip','city','country','no_fee','position',
                        'gross_cents','label','service_on','not_billed'],'');
                    $inputs+=['type'=>'paid','claim_cancelled'=>'1','reason'=>'Vollständige Stornierung der Buchung',
                        'evidence'=>$state['rows'][0]['reference']];
                    $preview=(new Krone_Invoice_Correction_Case($this->store))->preview($document,'paid',$inputs['reason'],$inputs['evidence'],$inputs);
                    $preview['inputs']=$inputs;
                    echo '<p>Stripe hat den Gesamtbetrag erstattet. Bitte die Stornorechnung vor der Ausstellung prüfen.</p>';
                    $this->renderPreview($preview);
                    return;
                }
            } catch (DomainException $e) {
                echo '<p>'.esc_html($e->getMessage()).'</p>';
            }
        }
        if (!Krone_Payment_Review::active()) {
            $this->openForm('payment', (int) $document['id']);
            $this->field('reference', 'Synthetische Zahlungsreferenz (TST-)', 'text', true);
            $this->field('amount_cents', 'Betrag in Cent', 'number', true);
            $this->field('paid_on', 'Zahlungsdatum', 'date', true);
            echo '<p><label><input type="checkbox" name="confirmed" value="1" required> Bestätigtes synthetisches Zahlungsereignis</label> ';
            echo '<button class="button">Zahlung erfassen</button></p></form>';
        }

        $inputs = $this->formDocumentId === (int) $document['id'] ? $this->formInputs : [];
        $this->openForm('preview', (int) $document['id']);
        echo '<p><label>Fallart <select name="type">';
        foreach (Krone_Invoice_Correction_Case::TYPES as $key => $label) {
            echo '<option value="' . esc_attr($key) . '"' . selected($inputs['type'] ?? '', $key, false) . '>'
                . esc_html($label) . '</option>';
        }
        echo '</select></label></p>';
        $this->field('reason', 'Korrekturgrund', 'text', true, $inputs);
        $this->field('evidence', 'Nachweisreferenz für Anspruchsaufhebung oder genehmigte Änderung', 'text', true, $inputs);
        $this->checkbox('claim_cancelled', 'Bei Vollstorno ohne Ersatz ist der gesamte Anspruch aufgehoben', $inputs);
        $showDetails = $inputs && !in_array($inputs['type'], ['paid', 'part_paid'], true);
        echo '<details' . ($showDetails ? ' open' : '') . '><summary>Angaben je Ersatzfall</summary>';
        foreach (['street' => 'Straße', 'house' => 'Hausnummer', 'zip' => 'Postleitzahl', 'city' => 'Ort', 'country' => 'Land'] as $key => $label) {
            $this->field($key, $label, 'text', false, $inputs);
        }
        $this->checkbox('same_recipient', 'Unveränderter Leistungsempfänger geprüft', $inputs);
        $this->checkbox('no_fee', 'Keine Restvergütung für die entfallene Nacht', $inputs);
        $this->field('position', 'Positionsindex für Nachlass, beginnend bei 0', 'number', false, $inputs);
        $this->field('gross_cents', 'Bruttocent für Nachlass, zusätzliche Nacht oder Zusatzleistung', 'number', false, $inputs);
        $this->field('label', 'Bezeichnung der Zusatzleistung', 'text', false, $inputs);
        $this->field('service_on', 'Datum der erbrachten Zusatzleistung', 'date', false, $inputs);
        $this->checkbox('not_billed', 'Zusatzleistung wurde noch nicht abgerechnet', $inputs);
        echo '</details>';
        echo '<p><button class="button">Korrektur prüfen</button></p></form>';

        if ($this->preview && $this->preview['original_id'] === (int) $document['id']) {
            $this->renderPreview($this->preview);
        }
    }

    private function renderPreview(array $preview): void
    {
        echo '<h4>Korrekturvorschau · ' . esc_html($preview['original_number']) . '</h4>';
        echo '<p>' . esc_html(Krone_Invoice_Correction_Case::TYPES[$preview['type']] . ' · ' . $preview['reason'] . ' · ' . $preview['evidence']) . '</p>';
        $rows = ['Original' => $preview['reversal']['original'], 'Gegenbuchung' => $preview['reversal']['totals']];
        if ($preview['replacement']) {
            $rows['Ersatzrechnung'] = $preview['replacement']['totals'];
        }
        echo '<table class="widefat striped"><thead><tr><th>Beleg</th><th>Netto</th><th>Umsatzsteuer</th><th>Brutto</th></tr></thead><tbody>';
        foreach ($rows as $name => $amounts) {
            $this->amountRow($name, $amounts, $preview['currency']);
        }
        echo '</tbody></table>';
        $sections = ['Gegenbuchung' => $preview['reversal']];
        if ($preview['replacement']) {
            $sections['Ersatzrechnung'] = $preview['replacement'];
        }
        foreach ($sections as $name => $section) {
            echo '<h4>' . esc_html($name) . '</h4><table class="widefat striped"><thead><tr><th>Position oder Steuersatz</th><th>Netto</th><th>Umsatzsteuer</th><th>Brutto</th></tr></thead><tbody>';
            foreach ($section['positions'] as $position) {
                $label = $position['name'] . ' · ' . ($position['rate'] / 100) . ' %';
                if (isset($position['service_from'], $position['service_to'])) {
                    $label .= ' · ' . $position['service_from'] . ' bis ' . $position['service_to'];
                }
                $this->amountRow($label, $position, $preview['currency']);
            }
            foreach ($section['taxes'] ?? $section['totals']['rates'] as $rate => $tax) {
                $this->amountRow('Steuergruppe ' . ($rate / 100) . ' %', $tax, $preview['currency']);
            }
            echo '</tbody></table>';
        }
        if ($preview['replacement']) {
            $customer = $preview['replacement']['customer'];
            echo '<p>Empfänger ' . esc_html(implode(', ', array_filter(array_intersect_key($customer,
                array_flip(['name', 'company', 'address', 'zip', 'city', 'country']))))) . '</p>';
        }
        $this->paymentSummary($preview);
        $this->openForm('issue', $preview['original_id']);
        foreach ($preview['inputs'] + ['preview_hash' => $preview['hash']] as $name => $value) {
            echo '<input type="hidden" name="' . esc_attr($name) . '" value="' . esc_attr($value) . '">';
        }
        echo '<p><label><input type="checkbox" name="confirmed" value="1" required> Vorschau und gemeinsame Ausstellung bestätigen</label> ';
        echo '<button class="button button-primary">Korrektur ausstellen</button></p></form>';
    }

    private function renderCase(array $case, int $documentId): void
    {
        $snapshot = json_decode($case['snapshot'], true, 512, JSON_THROW_ON_ERROR);
        echo '<h3>Korrekturvorgang ' . (int) $case['id'] . '</h3>';
        echo '<p>' . esc_html(($case['state'] === 'issued' ? 'Ausgestellt' : 'Reserviert') . ' · '
            . Krone_Invoice_Correction_Case::TYPES[$snapshot['type']] . ' · ' . $snapshot['reason']) . '</p>';
        echo '<details><summary>Technische Freigabedaten</summary>' . esc_html('Benutzer ' . $case['approved_by'] . ' · ' . $case['approved_at'] . ' UTC · Vorschauhash ' . $case['preview_hash']) . '</details>';
        if ($case['state'] !== 'issued') {
            if (!empty($case['last_error'])) {
                echo '<p>' . esc_html($case['last_error']) . '</p>';
            }
            $this->openForm('resume', $documentId);
            echo '<p><button class="button">Korrekturvorgang wiederaufnehmen</button></p></form>';
            return;
        }
        $this->paymentSummary($snapshot);
    }

    private function paymentSummary(array $preview): void
    {
        foreach (['paid' => 'Zahlungssaldo bei Korrektur', 'allocated' => 'Dem Ersatz zugeordnet', 'due' => 'Verbleibender Zahlbetrag',
            'excess' => 'Überzahlung zur manuellen Klärung'] as $key => $label) {
            echo '<p>' . esc_html($label . ' · ' . $this->money($preview[$key], $preview['currency'])) . '</p>';
        }
        foreach ($preview['assignments'] as $assignment) {
            echo '<p>' . esc_html($assignment['reference'] . ' · angerechnet ' . $this->money($assignment['credited'], $preview['currency'])
                . ' · ungeklärt ' . $this->money($assignment['unassigned'], $preview['currency'])) . '</p>';
        }
    }

    private function amountRow(string $name, array $amounts, string $currency): void
    {
        echo '<tr><th scope="row">' . esc_html($name) . '</th>';
        foreach (['net', 'tax', 'gross'] as $field) {
            echo '<td>' . esc_html($this->money($amounts[$field], $currency)) . '</td>';
        }
        echo '</tr>';
    }

    private function money(int $value, string $currency): string
    {
        return number_format($value / 100, 2, ',', '.') . ' ' . $currency;
    }

    private function openForm(string $action, int $documentId): void
    {
        echo '<form method="post" action="' . esc_url(admin_url('admin.php?page=krone-invoices&document_id=' . $documentId)) . '">';
        wp_nonce_field('krone_case_' . $action);
        echo '<input type="hidden" name="krone_case_action" value="' . esc_attr($action) . '">';
    }

    private function field(string $key, string $label, string $type = 'text', bool $required = false, array $inputs = []): void
    {
        echo '<p><label>' . esc_html($label) . ' <input name="' . esc_attr($key) . '" type="' . esc_attr($type) . '"'
            . ' value="' . esc_attr($inputs[$key] ?? '') . '"' . ($required ? ' required' : '') . '></label></p>';
    }

    private function checkbox(string $key, string $label, array $inputs): void
    {
        echo '<p><label><input type="checkbox" name="' . esc_attr($key) . '" value="1"'
            . checked($inputs[$key] ?? '', '1', false) . '> ' . esc_html($label) . '</label></p>';
    }
}
