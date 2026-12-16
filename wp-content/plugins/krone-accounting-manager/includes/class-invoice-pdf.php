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

        if (isset($design['logo_base64'])) {
            $bytes=base64_decode($design['logo_base64'],true);
            if (!$bytes) throw new RuntimeException('Logo im Snapshot unlesbar.');
            $logoHash=hash('sha256',$bytes);
            $logoPath='@'.$design['logo_base64'];
        } else {
            $pluginRoot = realpath(WP_PLUGIN_DIR);
            $logoPath = realpath(WP_PLUGIN_DIR . '/' . (string) ($design['logo_relative_path'] ?? ''));
            if ($pluginRoot === false || $logoPath === false
                || strpos($logoPath, $pluginRoot . DIRECTORY_SEPARATOR) !== 0
                || !is_file($logoPath) || !is_readable($logoPath)) {
                throw new RuntimeException('Das im Rechnungs-Snapshot festgeschriebene Logo ist nicht verfügbar.');
            }
            $logoHash = hash_file('sha256', $logoPath);
        }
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
        $pdf->SetAuthor($design['identity']['legal'] ?? 'Gasthaus Zur Krone');
        $cancellation = ($document['document_type'] ?? 'invoice') === 'cancellation' ? ($snapshot['cancellation'] ?? null) : null;
        if (($document['document_type'] ?? 'invoice') === 'cancellation' && !is_array($cancellation)) {
            throw new RuntimeException('Die eingefrorenen Stornodaten fehlen.');
        }
        $replacement = $cancellation ? null : ($snapshot['correction'] ?? null);
        $advance = $snapshot['advance'] ?? null;
        $title = $advance ? ($document['document_type'] === 'final' ? 'Schlussrechnung' : 'Anzahlungsrechnung')
            : ($cancellation ? 'Stornorechnung' : ($replacement ? 'Ersatzrechnung' : 'Rechnung'));
        if (!empty($snapshot['stripe_sandbox'])) $title='TEST · '.$title;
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

        if (!empty($snapshot['stripe_sandbox'])) $html.='<h3>TESTBELEG · Stripe-Sandbox · Kein echter Zahlungseingang</h3>';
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
        $html .= $this->cells(self::POSITION_WIDTHS, [
            __('Leistung', 'krone-accounting-manager'),
            __('Menge', 'krone-accounting-manager'),
            __($advance ? 'Brutto-Einzelpreis' : 'Einzelpreis', 'krone-accounting-manager'),
            __('Netto', 'krone-accounting-manager'),
            __('USt-Satz', 'krone-accounting-manager'),
            __('Steuer', 'krone-accounting-manager'),
            __('Brutto', 'krone-accounting-manager'),
        ], true);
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
            $currency = (string) $document['currency'];
            $html .= '<tr>' . $this->cells(self::POSITION_WIDTHS, [
                $name, '1', $this->money($gross, $currency), $this->money($net, $currency),
                $this->rate($rate), $this->money($tax, $currency), $this->money($gross, $currency),
            ]) . '</tr>';
        }
        $html .= '</tbody></table><br />';

        $html .= '<table width="100%" bgcolor="' . $panel . '" border="0" cellspacing="1" cellpadding="3">';
        $html .= '<thead><tr bgcolor="' . $tableHeader . '">';
        $html .= $this->cells(self::TAX_WIDTHS, [
            __('Steuerzusammenfassung', 'krone-accounting-manager'),
            __('Steuersatz', 'krone-accounting-manager'),
            __('Netto', 'krone-accounting-manager'),
            __('Steuer', 'krone-accounting-manager'),
            __('Brutto', 'krone-accounting-manager'),
        ], true);
        $html .= '</tr></thead><tbody>';
        foreach ($taxGroups as $group) {
            $html .= $this->taxRow('', $this->rate((int) $group['tax_rate_basis_points']), [
                'net' => (int) $group['net_cents'], 'tax' => (int) $group['tax_cents'], 'gross' => (int) $group['gross_cents'],
            ], $document['currency']);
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
        if (!$replacement && $document['document_type'] === 'invoice' && isset($snapshot['payment_review'])) {
            $review = $snapshot['payment_review'];
            $label=($review['ota']['model']??'')==='ota'?'Bezahlt über Booking.com':'Bezahlt';
            $html .= '<tr><td>'.$label.'</td><td align="right">' . $this->money($review['confirmed'], 'EUR') . '</td></tr>'
                . '<tr><td>Offen</td><td align="right">' . $this->money($review['due'], 'EUR') . '</td></tr>'
                . '<tr><td colspan="2">Stand ' . esc_html($review['checked_at']) . ' UTC</td></tr>';
        }
        $html .= '</table></td></tr></table>';

        if (!empty($design['identity']) && !$cancellation && ($replacement['payment']['due'] ?? $snapshot['payment_review']['due'] ?? 0)>0) {
            $identity=$design['identity'];
            $html.='<p>'.esc_html($identity['terms']).($identity['transfer'] ? '<br />'.esc_html($identity['bank']) : '').'</p>';
        }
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
            . $this->cells(self::TAX_WIDTHS, [
                'Anzahlungsbeleg und Zahlungseingang', 'Steuersatz', 'Netto', 'Steuer', 'Brutto',
            ], true) . '</tr></thead><tbody>';
        foreach ($advance['deductions'] as $entry) {
            $negative = array_map(static function (int $value): int { return -$value; }, $entry['amounts']);
            $html .= $this->taxRow($entry['number'] . ' · ' . $this->date($entry['date']), $this->rate($entry['rate']), $negative, $currency);
        }
        foreach ($advance['rest_rates'] as $rate => $group) {
            $html .= $this->taxRow('Steuerlicher Rest', $this->rate((int) $rate), $group, $currency);
        }
        $html .= $this->taxRow('Steuerlicher Rest gesamt', '', $advance['residual'], $currency) . '</tbody></table>';
        $html .= '<p>Bereits geleistete Zahlungen: ' . $this->money($advance['paid'], $currency)
            . '<br />Davon bereits steuerlich abgesetzt: ' . $this->money($advance['paid'] - $advance['other'], $currency)
            . '<br />Weitere bestätigte Zahlungen: ' . $this->money($advance['other'], $currency)
            . '<br /><strong>Verbleibender Zahlbetrag: ' . $this->money($advance['due'], $currency) . '</strong>';
        if ($advance['excess'] > 0) {
            $html .= '<br />Überzahlung · manuelle Klärung erforderlich: ' . $this->money($advance['excess'], $currency);
        }
        return $html . '</p>';
    }

    private const POSITION_WIDTHS = [31, 7, 15, 14, 9, 11, 13];
    private const TAX_WIDTHS = [40, 20, 14, 13, 13];

    // TCPDF does not reliably inherit cell widths from a separate thead.
    private function cells(array $widths, array $values, bool $heading = false): string
    {
        $html = '';
        foreach ($widths as $column => $width) {
            $value = esc_html($values[$column]);
            $html .= '<td width="' . $width . '%" align="' . ($column ? 'right' : 'left') . '">'
                . ($heading ? '<strong>' . $value . '</strong>' : $value) . '</td>';
        }
        return $html;
    }

    private function taxRow(string $label, string $rate, array $amounts, string $currency): string
    {
        return '<tr>' . $this->cells(self::TAX_WIDTHS, [
            $label, $rate, $this->money($amounts['net'], $currency),
            $this->money($amounts['tax'], $currency), $this->money($amounts['gross'], $currency),
        ]) . '</tr>';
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
