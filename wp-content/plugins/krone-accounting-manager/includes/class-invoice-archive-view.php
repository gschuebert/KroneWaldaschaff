<?php

declare(strict_types=1);

final class Krone_Invoice_Archive_View
{
    private $archive;

    public function __construct(Krone_Invoice_Archive $archive)
    {
        $this->archive = $archive;
    }

    public function url(array $query = []): string
    {
        return add_query_arg(urlencode_deep($query), admin_url('admin.php?page=krone-invoices'));
    }

    public static function downloadUrl(array $document): string
    {
        return wp_nonce_url(add_query_arg([
            'action' => 'krone_invoice_download', 'document_id' => (int) $document['id'],
        ], admin_url('admin-post.php')), 'krone_invoice_download');
    }

    public function overview(array $request): void
    {
        $filters = $this->archive->filters($request);
        $this->filterForm($filters);
        try {
            $result = $this->archive->page($filters);
        } catch (RuntimeException $exception) {
            echo '<div class="notice notice-error"><p>' . esc_html($exception->getMessage()) . '</p></div>';
            return;
        }

        $this->metrics($result['totals'], $filters['scope']);
        if (!$result['rows']) {
            echo '<p>Keine Belege für diese Filter gefunden.</p>';
            return;
        }

        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="krone_invoice_zip">';
        echo '<input type="hidden" name="scope" value="' . esc_attr($filters['scope']) . '">';
        wp_nonce_field('krone_invoice_zip');
        echo '<p><button class="button">Ausgewählte Original-PDFs als ZIP laden</button></p>';
        echo '<table class="widefat striped"><thead><tr><td class="check-column"><input type="checkbox" aria-label="Alle verfügbaren PDFs dieser Seite auswählen" onchange="Array.from(this.form.elements).filter(item =&gt; item.name === &quot;documents[]&quot;).forEach(item =&gt; item.checked = this.checked)"></td>';
        foreach ([
            'number' => 'Rechnungsnummer', 'date' => 'Rechnungsdatum', 'booking' => 'Buchung',
            'customer' => 'Kunde / Firma', 'type' => 'Belegart', 'gross' => 'Brutto',
            'status' => 'Dokumentstatus', 'mail' => 'Versand', 'integrity' => 'PDF-Integrität', 'pdf' => 'PDF',
        ] as $key => $label) {
            if (!isset(Krone_Invoice_Archive::SORT[$key])) {
                echo '<th scope="col">' . esc_html($label) . '</th>';
                continue;
            }
            $active = $filters['sort'] === $key;
            $ascending = $filters['direction'] === 'asc';
            $sort = array_merge($filters, ['sort' => $key, 'direction' => $active && $ascending ? 'desc' : 'asc', 'paged' => 1]);
            $sortAttribute = $active ? ($ascending ? 'ascending' : 'descending') : 'none';
            echo '<th scope="col" aria-sort="' . esc_attr($sortAttribute) . '"><a href="' . esc_url($this->url($sort)) . '">' . esc_html($label)
                . ($active ? ($ascending ? ' ↑' : ' ↓') : '') . '</a></th>';
        }
        echo '</tr></thead><tbody>';
        foreach ($result['rows'] as $row) {
            $issued = $row['status'] === 'issued';
            echo '<tr><th scope="row" class="check-column">';
            if ($issued) {
                echo '<input type="checkbox" name="documents[]" value="' . (int) $row['id'] . '" aria-label="' . esc_attr('PDF auswählen: ' . $row['invoice_number']) . '">';
            }
            echo '</th><td><strong><a href="' . esc_url($this->url(array_merge($filters, ['document_id' => (int) $row['id']]))) . '">'
                . esc_html($row['invoice_number']) . '</a></strong></td>';
            foreach ([
                $row['issue_date'], $row['booking_id'], $row['customer'] ?: '—',
                $this->documentType($row),
                $this->amount($row['original_gross_cents']) . ' ' . $row['currency'],
                Krone_Invoice_Archive::STATUSES[$row['status']] ?? $row['status'],
                Krone_Invoice_Archive::MAIL[$row['mail_status']] ?? $row['mail_status'],
                Krone_Invoice_Archive::INTEGRITY[$row['integrity_status']] ?? $row['integrity_status'],
            ] as $cell) {
                echo '<td>' . esc_html((string) $cell) . '</td>';
            }
            echo '<td>';
            if ($issued) {
                echo '<a href="' . esc_url(self::downloadUrl($row)) . '" aria-label="' . esc_attr('Original-PDF laden: ' . $row['invoice_number']) . '">Laden</a>';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table></form>';
        echo '<div class="tablenav"><div class="tablenav-pages"><span class="displaying-num">' . (int) $result['count'] . ' Belege</span> ';
        $page = $result['page'];
        $pages = $result['pages'];
        if ($page > 1) {
            echo '<a class="button" href="' . esc_url($this->url(array_merge($filters, ['paged' => $page - 1]))) . '">Zurück</a> ';
        }
        echo 'Seite ' . $page . ' von ' . $pages;
        if ($page < $pages) {
            echo ' <a class="button" href="' . esc_url($this->url(array_merge($filters, ['paged' => $page + 1]))) . '">Weiter</a>';
        }
        echo '</div></div>';
    }

    private function filterForm(array $filters): void
    {
        echo '<form method="get" action="' . esc_url(admin_url('admin.php')) . '">';
        echo '<input type="hidden" name="page" value="krone-invoices">';
        foreach (['sort', 'direction'] as $key) {
            echo '<input type="hidden" name="' . esc_attr($key) . '" value="' . esc_attr($filters[$key]) . '">';
        }
        echo '<p><label>Suche <input type="search" name="q" placeholder="Rechnung, Buchung, Kunde, Firma" size="35" value="' . esc_attr($filters['q']) . '"></label> ';
        $this->select('scope', 'Archivbereich', Krone_Invoice_Archive::SCOPES, $filters);
        $this->select('size', 'Einträge pro Seite', [20 => '20', 50 => '50', 100 => '100'], $filters);
        echo '</p><p>';
        foreach (['from' => 'Rechnungsdatum ab', 'to' => 'bis', 'service_from' => 'Leistungszeitraum ab', 'service_to' => 'bis'] as $key => $label) {
            echo '<label>' . esc_html($label) . ' <input type="date" name="' . esc_attr($key) . '" value="' . esc_attr($filters[$key]) . '"></label> ';
        }
        echo '</p><p>';
        $this->select('type', 'Belegart', Krone_Invoice_Archive::TYPES, $filters, true);
        $this->select('status', 'Dokumentstatus', Krone_Invoice_Archive::STATUSES, $filters, true);
        $this->select('mail', 'Versandstatus', Krone_Invoice_Archive::MAIL, $filters, true);
        $this->select('integrity', 'Letzte PDF-Prüfung', Krone_Invoice_Archive::INTEGRITY, $filters, true);
        echo '<label>Buchungskanal <input type="text" name="channel" size="12" value="' . esc_attr($filters['channel']) . '"></label> ';
        echo '<button class="button button-primary">Filtern</button> <a class="button" href="' . esc_url($this->url(['scope' => $filters['scope']])) . '">Zurücksetzen</a></p></form>';
    }

    private function select(string $key, string $label, array $choices, array $filters, bool $all = false): void
    {
        echo '<label>' . esc_html($label) . ' <select name="' . esc_attr($key) . '">';
        if ($all) {
            echo '<option value="">Alle</option>';
        }
        foreach ($choices as $value => $text) {
            echo '<option value="' . esc_attr((string) $value) . '"' . selected($filters[$key], $value, false) . '>' . esc_html($text) . '</option>';
        }
        echo '</select></label> ';
    }

    private function metrics(array $totals, string $scope): void
    {
        echo '<h2>Kennzahlen im Filterbereich · ' . esc_html(Krone_Invoice_Archive::SCOPES[$scope]) . '</h2>';
        echo '<p>Ausgestellte Rechnungsbelege <strong>' . array_sum(array_column($totals, 'issued'))
            . '</strong> · Offene Versandaufträge <strong>' . array_sum(array_column($totals, 'pending'))
            . '</strong> · Fehlgeschlagene Versandaufträge <strong>' . array_sum(array_column($totals, 'failed')) . '</strong></p>';
        foreach ($totals as $total) {
            echo '<p><strong>' . esc_html($total['currency']) . '</strong> · Netto ' . esc_html($this->amount($total['net']))
                . ' · Umsatzsteuer ' . esc_html($this->amount($total['tax']))
                . ' · Bruttosaldo ' . esc_html($this->amount($total['gross']))
                . ' · Ursprüngliches Brutto ' . esc_html($this->amount($total['invoice_gross']))
                . ' · Ersatzbrutto ' . esc_html($this->amount($total['replacement_gross']))
                . ' · Storno und Korrektur brutto ' . esc_html($this->amount($total['correction_gross'])) . '</p>';
            if ($total['advance_volume'] || $total['final_volume']) {
                echo '<p>' . esc_html('Anzahlungsbelegvolumen ' . $this->amount($total['advance_volume'])
                    . ' · Bestätigte Eingänge der gefundenen Anzahlungsbuchungen ' . $this->amount($total['advance_paid'])
                    . ' · Abgeschlossene Leistungen ' . $this->amount($total['final_volume'])
                    . ' · Offene Forderungen der gefundenen Anzahlungs-/Schlussbelege ' . $this->amount($total['advance_due'])
                    . ' · Überzahlungen ' . $this->amount($total['advance_excess'])
                    . ' · Steuerlich verrechnet ' . $this->amount($total['advance_settled']) . ' ' . $total['currency']) . '</p>';
            }
        }
        echo '<p class="description">Archivkennzahlen ohne steuerliche Auswertung. Der Versandfilter verwendet den letzten Auftrag je Beleg.</p>';
    }

    public function detail(array $document): void
    {
        $id = (int) $document['id'];
        $filters = $this->archive->filters($_GET);
        $filters['scope'] = Krone_Invoice_Archive::isTest($document) ? 'test' : 'other';
        $draft = json_decode($document['draft_snapshot'], true);
        $checks = $this->archive->history($id, true);
        $integrity = $checks[0]['result'] ?? 'unchecked';
        $bookingUrl = admin_url('admin.php?page=vikbooking&task=editorder&cid[]=' . (int) $document['booking_id']);
        echo '<p><a href="' . esc_url($this->url($filters)) . '">← Archivübersicht</a></p>';
        echo '<h2>' . esc_html($document['invoice_number']) . ' · ' . esc_html($this->documentType($document)) . '</h2>';
        echo '<p><a href="' . esc_url($bookingUrl) . '">VikBooking-Buchung ' . (int) $document['booking_id'] . ' öffnen</a></p>';
        $this->facts([
            'Archivbereich' => Krone_Invoice_Archive::SCOPES[$filters['scope']],
            'Dokumentstatus' => Krone_Invoice_Archive::STATUSES[$document['status']] ?? $document['status'],
            'Rechnungsdatum' => $document['issue_date'],
            'Leistungszeitraum' => $document['service_from'] . ' – ' . $document['service_to'],
            'Buchungskanal' => $draft['channel'] ?? 'unknown',
            'Regelversion' => $document['rule_version'] . ' (gültig ab ' . $document['rule_valid_from'] . ')',
            'Netto' => $this->amount($document['net_cents']) . ' ' . $document['currency'],
            'Umsatzsteuer' => $this->amount($document['tax_cents']) . ' ' . $document['currency'],
            'Brutto' => $this->amount($document['original_gross_cents']) . ' ' . $document['currency'],
            'PDF-Dateigröße' => $document['pdf_bytes'] !== null ? $document['pdf_bytes'] . ' Bytes' : '—',
            'Letzte PDF-Prüfung' => (Krone_Invoice_Archive::INTEGRITY[$integrity] ?? $integrity) . (isset($checks[0]) ? ' · ' . $checks[0]['checked_at'] . ' UTC' : ''),
        ]);
        echo '<details><summary>Technische Belegdaten</summary>';
        $this->facts(['Buchungsrevision'=>$document['booking_revision'],'SHA-256'=>$document['pdf_sha256'] ?? '—']);
        echo '</details>';
        $references = $this->archive->references($document);
        echo '<h3>Zusammengehörige Belege</h3>';
        if (!$references) {
            echo '<p>Keine Belegreferenzen vorhanden.</p>';
        }
        foreach ($references as $reference) {
            echo '<p><a href="' . esc_url($this->url(['document_id' => $reference['id']])) . '">' . esc_html($reference['invoice_number']) . '</a> · '
                . esc_html($this->documentType($reference)) . ' · '
                                . esc_html(Krone_Invoice_Archive::STATUSES[$reference['status']] ?? $reference['status']) . ' · '
                . esc_html($this->amount($reference['original_gross_cents']) . ' ' . $reference['currency']) . '</p>';
        }

        if ($references) {
            $balances = [];
            foreach (array_merge([$document], $references) as $member) {
                if ($member['status'] !== 'issued' || $member['document_type'] === 'deposit') {
                    continue;
                }
                $currency = $member['currency'];
                $balances[$currency] = ($balances[$currency] ?? 0) + (int) $member['original_gross_cents'];
            }
            foreach ($balances as $currency => $balance) {
                echo '<p>Bruttosaldo der ausgestellten Belegkette <strong>'
                    . esc_html($this->amount($balance) . ' ' . $currency) . '</strong></p>';
            }
        }
        if ($document['document_type'] === 'cancellation' && is_array($draft['cancellation'] ?? null)) {
            $this->facts([
                'Originalrechnung' => $draft['cancellation']['original_number'] . ' · ' . $draft['cancellation']['original_issue_date'],
                'Korrekturgrund' => $draft['cancellation']['reason'],
                'Freigegebene lokale Korrekturregel' => $draft['cancellation']['rule'],
            ]);
        }

        echo '<h3>Eingefrorene Rechnungsdaten</h3>';
        echo '<h4>Kunden- und Firmendaten</h4>';
        $customer = json_decode($document['customer_snapshot'], true);
        if (is_array($customer)) {
            $labels = [
                'name' => 'Name', 'company' => 'Firma', 'address' => 'Adresse', 'zip' => 'PLZ',
                'city' => 'Ort', 'country' => 'Land', 'vat_number' => 'Umsatzsteuer-ID', 'email' => 'E-Mail',
            ];
            $facts = [];
            foreach ($labels as $key => $label) {
                if (isset($customer[$key]) && is_scalar($customer[$key]) && $customer[$key] !== '') {
                    $facts[$label] = $customer[$key];
                }
            }
            $this->facts($facts);
        }
        $this->snapshot('Vollständiger Kunden-Snapshot', $document['customer_snapshot']);
        echo '<h4>Rechnungspositionen</h4>';
        $positions = json_decode($document['positions_snapshot'], true);
        $this->amountTable(is_array($positions) ? $positions : [], $document['currency'], true);
        $this->snapshot('Vollständiger Positions-Snapshot', $document['positions_snapshot']);
        echo '<h4>Steueraufschlüsselung</h4>';
        $taxes = json_decode($document['tax_snapshot'], true);
        $this->amountTable(is_array($taxes) ? $taxes : [], $document['currency'], false);
        $this->snapshot('Vollständiger Steuer-Snapshot', $document['tax_snapshot']);
        $this->snapshot('Design-Snapshot', $draft['invoice_design'] ?? []);
        $this->snapshot('Vollständiger Rechnungs- und Buchungssnapshot', $document['draft_snapshot']);
        echo '<details><summary>Technische Dokumenthistorie</summary>';
        $events = $this->archive->history($id);
        if (!$events) {
            echo '<p>Keine Ereignisse vorhanden.</p>';
        }
        foreach ($events as $event) {
            echo '<p>' . esc_html($event['created_at'] . ' UTC · ' . $event['event_type'] . ' · ' . $event['event_message'])
                . ' <small>' . esc_html('Benutzer-ID ' . $event['actor_id']) . '</small></p>';
        }
        echo '</details>';
        if (Krone_Accounting_Profile::name() !== 'krone') $this->correctionPreview($document, $references);
    }

    private function correctionPreview(array $document, array $references): void
    {
        if (wp_get_environment_type() !== 'local' || !defined('DISABLE_WP_CRON') || DISABLE_WP_CRON !== true
            || $document['status'] !== 'issued' || $document['document_type'] !== 'invoice'
            || !empty($document['original_document_id']) || !preg_match('/^TST-[A-Z0-9._-]+$/D', $document['invoice_number'])) {
            return;
        }

        echo '<h3>Storno und Korrektur</h3>';
        if ($references) {
            echo '<p>Eine weitere Stornoausstellung ist bei vorhandenen Folgebelegen gesperrt.</p>';
            return;
        }
        echo '<p>Die lokale Regel erlaubt das vollständige Storno unbezahlter synthetischer Rechnungen. Weitere Korrekturarten benötigen eine fachliche Freigabe.</p>';
        $reason = sanitize_textarea_field(Krone_Invoice_Archive::input($_POST, 'correction_reason'));
        echo '<form method="post" action="' . esc_url($this->url(['document_id' => (int) $document['id']])) . '">';
        wp_nonce_field('krone_cancellation_preview');
        echo '<p><label for="krone-correction-reason">Korrekturgrund</label><br><textarea id="krone-correction-reason" name="correction_reason" rows="2" cols="55" maxlength="1000" required>'
            . esc_textarea($reason) . '</textarea></p>';
        echo '<p><button class="button" name="krone_cancellation_preview" value="1">Vollständiges Storno prüfen</button></p></form>';
        if (!isset($_POST['krone_cancellation_preview'])) {
            return;
        }

        try {
            $service = new Krone_Invoice_Correction();
            $preview = $service->previewCancellation($document, $references, $reason);
        } catch (DomainException $exception) {
            echo '<div class="notice notice-error inline"><p>' . esc_html($exception->getMessage()) . '</p></div>';
            return;
        }

        echo '<h4>Stornovorschau · ' . esc_html($preview['invoice_number']) . '</h4>';
        $this->facts(['Korrekturgrund' => $preview['reason'], 'Ursprüngliche Regelversion' => $preview['rule_version']]);
        $this->amountTable([
            ['name' => 'Original'] + $preview['original'],
            ['name' => 'Vorhandene Korrekturen', 'net' => 0, 'tax' => 0, 'gross' => 0],
            ['name' => 'Geplante Gegenbuchung'] + $preview['totals'],
            ['name' => 'Rechnerischer Restsaldo'] + $preview['remaining'],
        ], $preview['currency'], true);
        echo '<h4>Geplante Gegenbuchung je Position</h4>';
        $this->amountTable($preview['positions'], $preview['currency'], true);
        echo '<h4>Geplante Gegenbuchung je Steuersatz</h4>';
        $this->amountTable($preview['taxes'], $preview['currency'], false);
        try {
            $approved = $service->approvedPreview($document, $references, $reason);
        } catch (DomainException $exception) {
            echo '<p>' . esc_html($exception->getMessage()) . '</p>';
            return;
        }

        echo '<form method="post" action="' . esc_url($this->url(['document_id' => (int) $document['id']])) . '">';
        wp_nonce_field('krone_cancellation_issue');
        echo '<textarea name="correction_reason" hidden>' . esc_textarea($reason) . '</textarea>';
        echo '<input type="hidden" name="preview_hash" value="' . esc_attr($approved['hash']) . '">';
        echo '<p><label><input type="checkbox" name="confirm_cancellation" value="1" required> Stornorechnung verbindlich ausstellen</label> ';
        echo '<button class="button button-primary" name="krone_cancellation_issue" value="1">Stornorechnung ausstellen</button></p></form>';
    }

    private function amountTable(array $rows, string $currency, bool $positions): void
    {
        if (!$rows) {
            echo '<p>Keine Einträge im Snapshot vorhanden.</p>';
            return;
        }
        echo '<table class="widefat striped" style="max-width:860px"><thead><tr>';
        if ($positions) {
            echo '<th scope="col">Position</th>';
        }
        echo '<th scope="col">Steuersatz</th>';
        foreach (['Netto', 'Umsatzsteuer', 'Brutto'] as $label) {
            echo '<th scope="col">' . esc_html($label . ' (' . $currency . ')') . '</th>';
        }
        echo '</tr></thead><tbody>';
        foreach ($rows as $key => $row) {
            if (!is_array($row)) {
                continue;
            }
            echo '<tr>';
            if ($positions) {
                echo '<th scope="row">' . esc_html((string) ($row['name'] ?? '—')) . '</th>';
            }
            $rate = $positions ? ($row['rate'] ?? null) : $key;
            echo '<td>' . esc_html(is_numeric($rate) ? $this->amount($rate) . ' %' : '—') . '</td>';
            foreach (['net', 'tax', 'gross'] as $field) {
                echo '<td>' . esc_html(isset($row[$field]) ? $this->amount($row[$field]) : '—') . '</td>';
            }
            echo '</tr>';
        }
        echo '</tbody></table>';
    }

    private function facts(array $facts): void
    {
        echo '<table class="widefat striped" style="max-width:860px"><tbody>';
        foreach ($facts as $label => $value) {
            echo '<tr><th scope="row">' . esc_html($label) . '</th><td>' . esc_html((string) $value) . '</td></tr>';
        }
        echo '</tbody></table>';
    }

    private function snapshot(string $label, $snapshot): void
    {
        if (is_string($snapshot)) {
            $snapshot = json_decode($snapshot, true) ?? $snapshot;
        }
        echo '<details><summary>' . esc_html($label) . '</summary><pre style="white-space:pre-wrap;overflow-wrap:anywhere">'
            . esc_html((string) wp_json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '</pre></details>';
    }

    private function documentType(array $document): string
    {
        $type = $document['document_type'];
        if ($type === 'invoice' && !empty($document['original_document_id'])) {
            return 'Ersatzrechnung';
        }
        return Krone_Invoice_Archive::TYPES[$type] ?? $type;
    }

    private function amount($cents): string
    {
        $value = (string) $cents;
        $negative = substr($value, 0, 1) === '-';
        $amount = str_pad($negative ? substr($value, 1) : $value, 3, '0', STR_PAD_LEFT);
        return ($negative ? '-' : '') . substr($amount, 0, -2) . ',' . substr($amount, -2);
    }
}
