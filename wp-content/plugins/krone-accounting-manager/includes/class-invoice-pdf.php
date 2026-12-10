<?php

declare(strict_types=1);

final class Krone_Invoice_Pdf
{
    public function render(array $document, array $positions, array $taxGroups, string $target): void
    {
        $tcpdf = defined('VBO_SITE_PATH') ? VBO_SITE_PATH . '/helpers/tcpdf/tcpdf.php' : '';
        if (!$tcpdf || !is_file($tcpdf)) {
            throw new RuntimeException('VikBooking-TCPDF-Bibliothek ist nicht verfügbar.');
        }
        if (!class_exists('TCPDF')) {
            require_once $tcpdf;
        }

        $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator('Krone Accounting Manager');
        $pdf->SetAuthor('Gasthaus Zur Krone');
        $pdf->SetTitle('Rechnung ' . $document['invoice_number']);
        $pdf->SetMargins(12, 12, 12);
        $pdf->SetHeaderMargin(0);
        $pdf->SetFooterMargin(8);
        $pdf->SetAutoPageBreak(true, 12);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetFont('helvetica', '', 9);
        $pdf->AddPage();

        $customer = json_decode((string) $document['customer_snapshot'], true);
        if (!is_array($customer)) $customer = [];
        $customerHtml = esc_html((string) ($customer['name'] ?? 'Testkunde'));
        if (!empty($customer['address'])) $customerHtml .= '<br>' . nl2br(esc_html((string) $customer['address']));

        $html = '<div style="border-bottom:2px solid #22485d;padding-bottom:8px;"><h1 style="color:#22485d">RECHNUNG</h1></div>';
        $html .= '<table width="100%" style="margin-top:12px"><tr>';
        $html .= '<td width="55%"><strong>Gasthaus Zur Krone</strong><br>Lokale Testrechnung<br>Buchung ' . (int) $document['booking_id'] . '</td>';
        $html .= '<td width="45%" align="right"><table border="0" cellpadding="3"><tr><td><strong>Rechnungsnummer</strong></td><td align="right">' . esc_html($document['invoice_number']) . '</td></tr><tr><td><strong>Datum</strong></td><td align="right">' . esc_html($document['issue_date']) . '</td></tr></table></td>';
        $html .= '</tr></table><br><br>';
        $html .= '<table width="100%" bgcolor="#fbfbfb" border="0" cellspacing="1" cellpadding="4">';
        $html .= '<tr bgcolor="#b2c1df"><td width="40%"><strong>Leistung</strong></td><td width="20%"><strong>Nettobetrag</strong></td><td width="20%"><strong>Steuer</strong></td><td width="20%"><strong>Bruttobetrag</strong></td></tr>';
        foreach ($positions as $position) {
            $html .= '<tr><td>' . esc_html((string) $position['name']) . '</td>';
            $html .= '<td>' . $this->money((int) ($position['net_cents'] ?? $position['net']), $document['currency']) . '</td>';
            $html .= '<td>' . $this->money((int) ($position['tax_cents'] ?? $position['tax']), $document['currency']) . '</td>';
            $html .= '<td>' . $this->money((int) ($position['gross_cents'] ?? $position['gross']), $document['currency']) . '</td></tr>';
        }
        $html .= '</table><br>';

        $html .= '<table width="100%"><tr><td width="55%" valign="top"><strong>Rechnungsempfänger</strong><br>' . $customerHtml . '</td><td width="45%">';
        $html .= '<table width="100%" bgcolor="#fbfbfb" cellpadding="4">';
        $html .= '<tr><td><strong>Netto gesamt</strong></td><td align="right">' . $this->money((int) $document['net_cents'], $document['currency']) . '</td></tr>';
        $html .= '<tr><td><strong>USt gesamt</strong></td><td align="right">' . $this->money((int) $document['tax_cents'], $document['currency']) . '</td></tr>';
        $html .= '<tr><td><strong><u>Brutto gesamt</u></strong></td><td align="right"><strong>' . $this->money((int) $document['original_gross_cents'], $document['currency']) . '</strong></td></tr>';
        $html .= '</table></td></tr></table><br>';

        $html .= '<strong>Steuersätze</strong><table width="100%" cellpadding="3"><tr><td><strong>Satz</strong></td><td><strong>Netto</strong></td><td><strong>USt</strong></td><td><strong>Brutto</strong></td></tr>';
        foreach ($taxGroups as $group) {
            $rate = number_format(((int) $group['tax_rate_basis_points']) / 100, 2, ',', '.') . ' %';
            $html .= '<tr><td>' . esc_html($rate) . '</td><td>' . $this->money((int) $group['net_cents'], $document['currency']) . '</td><td>' . $this->money((int) $group['tax_cents'], $document['currency']) . '</td><td>' . $this->money((int) $group['gross_cents'], $document['currency']) . '</td></tr>';
        }
        $html .= '</table><br><small>Leistungszeitraum: ' . esc_html($document['service_from'] . ' bis ' . $document['service_to']) . '<br>Regelversion: ' . esc_html($document['rule_version']) . ' (gültig ab ' . esc_html($document['rule_valid_from']) . ')</small>';

        $pdf->writeHTML($html, true, false, true, false, '');
        $pdf->Output($target, 'F');
        if (!is_file($target) || filesize($target) < 100) throw new RuntimeException('TCPDF hat keine gültige PDF-Datei erzeugt.');
    }

    private function money(int $cents, string $currency): string
    {
        $negative = $cents < 0;
        $cents = abs($cents);
        return ($negative ? '-' : '') . intdiv($cents, 100) . ',' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT) . ' ' . esc_html($currency);
    }
}
