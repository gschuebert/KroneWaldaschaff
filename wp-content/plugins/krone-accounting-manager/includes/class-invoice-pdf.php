<?php

declare(strict_types=1);

final class Krone_Invoice_Pdf
{
    public function render(array $document, array $positions, array $taxGroups, string $target): void
    {
        $tcpdf = WP_PLUGIN_DIR . '/vikbooking/site/helpers/tcpdf/tcpdf.php';
        if (!is_file($tcpdf)) {
            throw new RuntimeException('VikBooking-TCPDF-Bibliothek ist nicht verfügbar.');
        }
        if (!class_exists('TCPDF')) {
            require_once $tcpdf;
        }

        $snapshot = json_decode((string) ($document['draft_snapshot'] ?? ''), true);
        $design = is_array($snapshot) ? ($snapshot['invoice_design'] ?? null) : null;
        $details = is_array($snapshot) ? ($snapshot['invoice_details'] ?? null) : null;
        if (!is_array($design) || empty($design['version']) || !is_array($details)) {
            throw new RuntimeException('Der unveränderliche Rechnungsdesign-Snapshot fehlt.');
        }

        $pluginRoot = realpath(WP_PLUGIN_DIR);
        $logoPath = realpath(WP_PLUGIN_DIR . '/' . (string) ($design['logo_relative_path'] ?? ''));
        if ($pluginRoot === false || $logoPath === false
            || strpos($logoPath, $pluginRoot . DIRECTORY_SEPARATOR) !== 0
            || !is_file($logoPath) || !is_readable($logoPath)) {
            throw new RuntimeException('Das im Rechnungs-Snapshot festgeschriebene Logo ist nicht verfügbar.');
        }
        $logoHash = hash_file('sha256', $logoPath);
        if (!is_string($logoHash) || !hash_equals((string) ($design['logo_sha256'] ?? ''), $logoHash)) {
            throw new RuntimeException('Das VikBooking-Logo hat sich seit der Snapshot-Erstellung geändert.');
        }

        $page = $design['page'] ?? [];
        $pdf = new TCPDF(
            (string) ($page['orientation'] ?? 'P'),
            'mm',
            (string) ($page['format'] ?? 'A4'),
            true,
            'UTF-8',
            false
        );
        $pdf->SetCreator('Krone Accounting Manager');
        $pdf->SetAuthor('Gasthaus Zur Krone');
        $cancellation = ($document['document_type'] ?? 'invoice') === 'cancellation' ? ($snapshot['cancellation'] ?? null) : null;
        if (($document['document_type'] ?? 'invoice') === 'cancellation' && !is_array($cancellation)) {
            throw new RuntimeException('Die eingefrorenen Stornodaten fehlen.');
        }
        $replacement = $cancellation ? null : ($snapshot['correction'] ?? null);
        $advance = $snapshot['advance'] ?? null;
        $title = $advance ? ($document['document_type'] === 'final' ? 'Schlussrechnung' : 'Anzahlungsrechnung')
            : ($cancellation ? 'Stornorechnung' : ($replacement ? 'Ersatzrechnung' : 'Rechnung'));
        $pdf->SetTitle($title . ' ' . (string) $document['invoice_number']);
        $pdf->SetMargins(
            (float) ($page['margin_left_mm'] ?? 10),
            (float) ($page['margin_top_mm'] ?? 10),
            (float) ($page['margin_right_mm'] ?? 10)
        );
        $pdf->SetHeaderMargin(1);
        $pdf->SetFooterMargin(5);
        $pdf->SetAutoPageBreak(true, (float) ($page['margin_bottom_mm'] ?? 25));
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->setImageScale(1.25);
        $pdf->SetFont('helvetica', '', 8);
        $pdf->AddPage();

        $customer = json_decode((string) ($document['customer_snapshot'] ?? ''), true);
        if (!is_array($customer)) {
            throw new RuntimeException('Der Rechnungsempfänger-Snapshot ist ungültig.');
        }
        $customerHtml = $this->customerHtml($customer);
        $colors = $design['colors'] ?? [];
        $primary = esc_attr((string) ($colors['primary'] ?? '#22485d'));
        $tableHeader = esc_attr((string) ($colors['table_header'] ?? '#ece2c2'));
        $panel = esc_attr((string) ($colors['panel'] ?? '#fbfbfb'));
        $footerColor = esc_attr((string) ($colors['footer'] ?? '#eeeeee'));
        $logoHtml = '<img src="' . esc_attr($logoPath) . '" width="120" />';
        $companyInfo = nl2br(esc_html((string) ($design['company_info'] ?? '')));
        $issueDate = $this->date((string) ($document['issue_date'] ?? ''));
        $serviceFrom = $this->date((string) ($details['service_from'] ?? $document['service_from'] ?? ''));
        $serviceTo = $this->date((string) ($details['service_to'] ?? $document['service_to'] ?? ''));

        $html = '<div style="color:#444;">';
        $html .= '<table width="100%" border="0" cellspacing="1" cellpadding="2">';
        $html .= '<tr><td width="70%">' . $companyInfo . '</td><td width="30%" align="right">' . $logoHtml . '</td></tr>';
        $html .= '<tr><td width="60%" valign="top">' . $customerHtml . '</td><td width="40%" align="right" valign="bottom">';
        $html .= '<table width="100%" style="border:1px solid ' . $primary . ';" bgcolor="' . $panel . '" cellspacing="0" cellpadding="3">';
        $html .= '<tr><td align="right">' . esc_html__('Rechnungsnummer', 'krone-accounting-manager') . ': <strong>' . esc_html((string) $document['invoice_number']) . '</strong></td></tr>';
        $html .= '<tr><td align="right">' . esc_html__('Datum', 'krone-accounting-manager') . ': <strong>' . esc_html($issueDate) . '</strong></td></tr>';
        $html .= '</table></td></tr></table><br />';

        if ($cancellation) {
            $html .= '<h1>Stornorechnung</h1><p>Originalrechnung ' . esc_html($cancellation['original_number'])
                . ' vom ' . esc_html($this->date($cancellation['original_issue_date']))
                . '<br />Korrekturgrund: ' . nl2br(esc_html($cancellation['reason'])) . '</p>';
        }

        if ($replacement) {
            $currency = $document['currency'];
            $payment = $replacement['payment'];
            $html .= '<h1>Ersatzrechnung</h1><p>Originalrechnung ' . esc_html($replacement['original_number'])
                . ' · Stornorechnung ' . esc_html($replacement['cancellation_number'])
                . '<br />Korrekturgrund: ' . nl2br(esc_html($replacement['reason'])) . '</p>';
            $html .= '<p>Rechnungsbetrag: ' . $this->money((int) $document['original_gross_cents'], $currency)
                . '<br />Bereits geleistete Zahlungen: ' . $this->money($payment['paid'], $currency)
                . '<br />Verbleibender Zahlbetrag: ' . $this->money($payment['due'], $currency);
            if ($payment['excess'] > 0) {
                $html .= '<br />Überzahlung – manuelle Klärung erforderlich: ' . $this->money($payment['excess'], $currency);
            }
            $html .= '</p>';
        }

        if ($advance) {
            $html .= '<h1>' . esc_html($title) . '</h1>';
            if ($document['document_type'] === 'deposit') {
                $html .= '<p>Voraussichtlicher Leistungszeitraum · Anzahlung ' . esc_html($advance['request']['rate_id']) . '</p>';
            }
        }

        $html .= '<table width="100%" border="0" cellspacing="1" cellpadding="3">';
        $html .= '<tr bgcolor="' . $panel . '"><td colspan="2"><strong>' . esc_html__('Aufenthalt', 'krone-accounting-manager') . '</strong></td></tr>';
        $html .= '<tr bgcolor="' . $panel . '"><td width="35%">' . esc_html__('Zeitraum', 'krone-accounting-manager') . '</td><td width="65%">' . esc_html($serviceFrom . ' – ' . $serviceTo) . '</td></tr>';
        $html .= '<tr bgcolor="' . $panel . '"><td>' . esc_html__('Übernachtungen', 'krone-accounting-manager') . '</td><td>' . (int) ($details['nights'] ?? 0) . '</td></tr>';
        $html .= '<tr bgcolor="' . $panel . '"><td>' . esc_html__('Personen', 'krone-accounting-manager') . '</td><td>' . (int) ($details['guests'] ?? 0) . '</td></tr>';
        $html .= '</table><br />';

        $html .= '<table width="100%" bgcolor="' . $panel . '" border="0" cellspacing="1" cellpadding="3">';
        $html .= '<thead><tr bgcolor="' . $tableHeader . '">';
        $html .= '<td width="31%"><strong>' . esc_html__('Leistung', 'krone-accounting-manager') . '</strong></td>';
        $html .= '<td width="7%" align="right"><strong>' . esc_html__('Menge', 'krone-accounting-manager') . '</strong></td>';
        $html .= '<td width="15%" align="right"><strong>' . esc_html__($advance ? 'Brutto-Einzelpreis' : 'Einzelpreis', 'krone-accounting-manager') . '</strong></td>';
        $html .= '<td width="14%" align="right"><strong>' . esc_html__('Netto', 'krone-accounting-manager') . '</strong></td>';
        $html .= '<td width="9%" align="right"><strong>' . esc_html__('USt-Satz', 'krone-accounting-manager') . '</strong></td>';
        $html .= '<td width="11%" align="right"><strong>' . esc_html__('Steuer', 'krone-accounting-manager') . '</strong></td>';
        $html .= '<td width="13%" align="right"><strong>' . esc_html__('Brutto', 'krone-accounting-manager') . '</strong></td>';
        $html .= '</tr></thead><tbody>';
        foreach ($positions as $position) {
            $roomId = (string) ($position['room_id'] ?? '');
            $room = $details['rooms'][$roomId] ?? [];
            $name = trim((string) ($position['name'] ?? ''));
            if (!empty($room['name'])) {
                $name .= ' – ' . (string) $room['name'];
            }
            if ($replacement && isset($position['service_from'], $position['service_to'])) {
                $name .= ' · ' . $this->date($position['service_from']);
                if ($position['service_from'] !== $position['service_to']) {
                    $name .= ' – ' . $this->date($position['service_to']);
                }
            }
            $gross = (int) ($position['gross_cents'] ?? $position['gross'] ?? 0);
            $net = (int) ($position['net_cents'] ?? $position['net'] ?? 0);
            $tax = (int) ($position['tax_cents'] ?? $position['tax'] ?? 0);
            $rate = (int) ($position['tax_rate_basis_points'] ?? $position['rate'] ?? 0);
            $html .= '<tr>';
            if ($advance) {
                foreach ([
                    ['31%', $name], ['7%', '1'], ['15%', $this->money($gross, $document['currency'])],
                    ['14%', $this->money($net, $document['currency'])], ['9%', $this->rate($rate)],
                    ['11%', $this->money($tax, $document['currency'])], ['13%', $this->money($gross, $document['currency'])],
                ] as $column => [$width, $value]) {
                    $html .= '<td width="' . $width . '" align="' . ($column ? 'right' : 'left') . '">' . esc_html($value) . '</td>';
                }
            } else {
                $html .= '<td>' . esc_html($name) . '</td><td align="right">1</td>';
                $html .= '<td align="right">' . $this->money($gross, (string) $document['currency']) . '</td>';
                $html .= '<td align="right">' . $this->money($net, (string) $document['currency']) . '</td>';
                $html .= '<td align="right">' . esc_html($this->rate($rate)) . '</td>';
                $html .= '<td align="right">' . $this->money($tax, (string) $document['currency']) . '</td>';
                $html .= '<td align="right">' . $this->money($gross, (string) $document['currency']) . '</td>';
            }
            $html .= '</tr>';
        }
        $html .= '</tbody></table><br />';

        $html .= '<table width="100%" bgcolor="' . $panel . '" border="0" cellspacing="1" cellpadding="3">';
        $html .= '<thead><tr bgcolor="' . $tableHeader . '"><td width="40%"><strong>' . esc_html__('Steuerzusammenfassung', 'krone-accounting-manager') . '</strong></td>';
        $html .= '<td width="20%"><strong>' . esc_html__('Steuersatz', 'krone-accounting-manager') . '</strong></td>';
        $html .= '<td width="14%" align="right"><strong>' . esc_html__('Netto', 'krone-accounting-manager') . '</strong></td>';
        $html .= '<td width="13%" align="right"><strong>' . esc_html__('Steuer', 'krone-accounting-manager') . '</strong></td>';
        $html .= '<td width="13%" align="right"><strong>' . esc_html__('Brutto', 'krone-accounting-manager') . '</strong></td></tr></thead><tbody>';
        foreach ($taxGroups as $group) {
            if ($advance) {
                $html .= $this->advanceTaxRow('', $this->rate((int) $group['tax_rate_basis_points']), [
                    'net' => (int) $group['net_cents'], 'tax' => (int) $group['tax_cents'], 'gross' => (int) $group['gross_cents'],
                ], $document['currency']);
                continue;
            }
            $html .= '<tr><td></td><td>' . esc_html($this->rate((int) $group['tax_rate_basis_points'])) . '</td>';
            $html .= '<td align="right">' . $this->money((int) $group['net_cents'], (string) $document['currency']) . '</td>';
            $html .= '<td align="right">' . $this->money((int) $group['tax_cents'], (string) $document['currency']) . '</td>';
            $html .= '<td align="right">' . $this->money((int) $group['gross_cents'], (string) $document['currency']) . '</td></tr>';
        }
        $html .= '</tbody></table><br />';

        if ($advance && $document['document_type'] === 'final') {
            $html .= $this->advanceSettlement($advance, $document['currency']);
        }
        $html .= '<table width="100%" border="0" cellspacing="1" cellpadding="3"><tr>';
        $html .= '<td width="55%" valign="top"><strong>' . esc_html__('Zimmer', 'krone-accounting-manager') . '</strong><br />';
        foreach ($details['rooms'] ?? [] as $room) {
            $dates = $this->date((string) ($room['first_date'] ?? '')) . ' – ' . $this->date((string) ($room['last_date'] ?? ''));
            $nights = (int) $room['nights'];
            $guests = (int) $room['guests'];
            $html .= esc_html((string) $room['name']) . ': ' . $nights . ' '
                . esc_html($nights === 1 ? __('Nacht', 'krone-accounting-manager') : __('Nächte', 'krone-accounting-manager'))
                . ', ' . $guests . ' '
                . esc_html($guests === 1 ? __('Person', 'krone-accounting-manager') : __('Personen', 'krone-accounting-manager'))
                . ' (' . esc_html($dates) . ')<br />';
        }
        $html .= '</td><td width="45%"><table width="100%" bgcolor="' . $panel . '" cellpadding="3">';
        $html .= '<tr><td><strong>' . esc_html__('Nettobetrag', 'krone-accounting-manager') . '</strong></td><td align="right">' . $this->money((int) $document['net_cents'], (string) $document['currency']) . '</td></tr>';
        $html .= '<tr><td><strong>' . esc_html__('Umsatzsteuer', 'krone-accounting-manager') . '</strong></td><td align="right">' . $this->money((int) $document['tax_cents'], (string) $document['currency']) . '</td></tr>';
        $html .= '<tr><td><strong><u>' . esc_html__('Rechnungsbetrag', 'krone-accounting-manager') . '</u></strong></td><td align="right"><strong>' . $this->money((int) $document['original_gross_cents'], (string) $document['currency']) . '</strong></td></tr>';
        $html .= '</table></td></tr></table>';

        $footer = $design['footer'] ?? [];
        $html .= '<div style="position:fixed; bottom:10mm; width:100%;">';
        $html .= '<table width="100%" style="border-top:1px solid #999;font-size:7px;background-color:' . $footerColor . ';" cellpadding="4"><tr>';
        $html .= $this->footerCell($footer['business'] ?? []);
        $html .= $this->footerCell($footer['contact'] ?? []);
        $html .= $this->footerCell(array_merge(['Betreiber'], $footer['operator'] ?? []));
        $html .= '<td width="25%" valign="top"></td></tr></table></div></div>';

        $pdf->SetFont('helvetica', '', 8);
        $pdf->writeHTML($html, true, false, true, false, '');
        $pdf->Output($target, 'F');
        if (!is_file($target) || filesize($target) < 100) {
            throw new RuntimeException('TCPDF hat keine gültige PDF-Datei erzeugt.');
        }
        $header = file_get_contents($target, false, null, 0, 5);
        if ($header !== '%PDF-') {
            throw new RuntimeException('Die gerenderte Datei hat keinen gültigen PDF-Header.');
        }
    }

    private function advanceSettlement(array $advance, string $currency): string
    {
        $html = '<h3>Steuerlich verrechnete Anzahlungen</h3><table cellpadding="3"><thead><tr>'
            . '<th width="40%">Anzahlungsbeleg und Zahlungseingang</th><th width="20%">Steuersatz</th>'
            . '<th width="14%" align="right">Netto</th><th width="13%" align="right">Steuer</th>'
            . '<th width="13%" align="right">Brutto</th></tr></thead><tbody>';
        foreach ($advance['deductions'] as $entry) {
            $negative = array_map(static function (int $value): int { return -$value; }, $entry['amounts']);
            $html .= $this->advanceTaxRow($entry['number'] . ' · ' . $this->date($entry['date']), $this->rate($entry['rate']), $negative, $currency);
        }
        foreach ($advance['rest_rates'] as $rate => $group) {
            $html .= $this->advanceTaxRow('Steuerlicher Rest', $this->rate((int) $rate), $group, $currency);
        }
        $html .= $this->advanceTaxRow('Steuerlicher Rest gesamt', '', $advance['residual'], $currency) . '</tbody></table>';
        $html .= '<p>Bereits geleistete Zahlungen: ' . $this->money($advance['paid'], $currency)
            . '<br />Davon bereits steuerlich abgesetzt: ' . $this->money($advance['paid'] - $advance['other'], $currency)
            . '<br />Weitere bestätigte Zahlungen: ' . $this->money($advance['other'], $currency)
            . '<br /><strong>Verbleibender Zahlbetrag: ' . $this->money($advance['due'], $currency) . '</strong>';
        if ($advance['excess'] > 0) {
            $html .= '<br />Überzahlung · manuelle Klärung erforderlich: ' . $this->money($advance['excess'], $currency);
        }
        return $html . '</p>';
    }

    private function advanceTaxRow(string $label, string $rate, array $amounts, string $currency): string
    {
        return '<tr><td width="40%">' . esc_html($label) . '</td><td width="20%">' . esc_html($rate) . '</td>'
            . '<td width="14%" align="right">' . $this->money($amounts['net'], $currency) . '</td>'
            . '<td width="13%" align="right">' . $this->money($amounts['tax'], $currency) . '</td>'
            . '<td width="13%" align="right">' . $this->money($amounts['gross'], $currency) . '</td></tr>';
    }

    private function customerHtml(array $customer): string
    {
        $parts = [];
        foreach (['company', 'name'] as $field) {
            $value = trim((string) ($customer[$field] ?? ''));
            if ($value !== '') {
                $parts[] = $value;
            }
        }
        $address = trim((string) ($customer['address'] ?? ''));
        if ($address !== '') {
            $parts[] = $address;
        }
        $city = trim((string) ($customer['zip'] ?? '') . ' ' . (string) ($customer['city'] ?? ''));
        if ($city !== '') {
            $parts[] = $city;
        }
        $country = trim((string) ($customer['country'] ?? ''));
        if ($country !== '' && strtolower($country) !== 'deutschland') {
            $parts[] = $country;
        }
        $vatNumber = trim((string) ($customer['vat_number'] ?? ''));
        if ($vatNumber !== '') {
            $parts[] = 'USt-IdNr.: ' . $vatNumber;
        }

        return '<strong>' . esc_html__('Rechnungsempfänger', 'krone-accounting-manager') . '</strong><br />'
            . nl2br(esc_html(implode("\n", $parts)));
    }

    private function footerCell(array $lines): string
    {
        $html = '<td width="25%" valign="top">';
        foreach ($lines as $index => $line) {
            $html .= ($index === 0 ? '<strong>' : '') . esc_html((string) $line) . ($index === 0 ? '</strong>' : '') . '<br />';
        }
        return $html . '</td>';
    }

    private function date(string $date): string
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return $parsed && $parsed->format('Y-m-d') === $date ? $parsed->format('d.m.Y') : '';
    }

    private function rate(int $basisPoints): string
    {
        return number_format($basisPoints / 100, 2, ',', '.') . ' %';
    }

    private function money(int $cents, string $currency): string
    {
        $negative = $cents < 0;
        $cents = abs($cents);
        $whole = number_format(intdiv($cents, 100), 0, ',', '.');
        $fraction = str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
        return ($negative ? '-' : '') . $whole . ',' . $fraction . ' ' . esc_html($currency);
    }
}
