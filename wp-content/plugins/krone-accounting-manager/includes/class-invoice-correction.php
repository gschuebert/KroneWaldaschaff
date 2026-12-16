<?php

declare(strict_types=1);

final class Krone_Invoice_Correction
{
    public const RULE = 'local-unpaid-full-reversal-v1';
    public const PREFIX = 'TST-STORNO';
    private const AMOUNTS = ['net', 'tax', 'gross'];

    /**
     * Project an exact reversal of an uncorrected original for review.
     * This projection neither determines eligibility nor grants approval to issue.
     */
    public function previewCancellation(array $document, array $references, string $reason): array
    {
        if ($document['status'] !== 'issued' || $document['document_type'] !== 'invoice'
            || !empty($document['original_document_id']) || !preg_match(Krone_Accounting_Profile::live()?'/^(?:TST-SB-)?RE-202[67]-[0-9]{6}$/D':'/^TST-[A-Z0-9._-]+$/D', $document['invoice_number'])) {
            throw new DomainException('Die Stornovorschau benötigt eine ausgestellte lokale Test-Originalrechnung.');
        }
        if ($references) {
            throw new DomainException('Die Rechnung hat bereits Folgebelege. Der Umgang mit bestehenden Belegketten benötigt eine freigegebene Regel.');
        }
        if ($reason === '' || strlen($reason) > 1000) {
            throw new DomainException('Geben Sie einen Korrekturgrund mit höchstens 1.000 Bytes ein.');
        }

        $positions = json_decode($document['positions_snapshot'], true);
        $taxes = json_decode($document['tax_snapshot'], true);
        if (!is_array($positions) || !$positions || !is_array($taxes) || !$taxes) {
            throw new DomainException('Die eingefrorenen Positionen oder Steuergruppen fehlen.');
        }
        $empty = array_fill_keys(self::AMOUNTS, 0);
        $totals = $empty;
        $byRate = [];
        foreach ($positions as &$position) {
            if (!is_array($position) || !is_int($position['rate'] ?? null) || $position['rate'] < 0
                || !is_string($position['name'] ?? null)) {
                throw new DomainException('Eine eingefrorene Rechnungsposition ist unvollständig.');
            }
            $rate = $position['rate'];
            $byRate[$rate] = $byRate[$rate] ?? $empty;
            $this->reverseAmounts($position);
            foreach (self::AMOUNTS as $field) {
                $byRate[$rate][$field] += $position[$field];
                $totals[$field] += $position[$field];
            }
        }
        unset($position);
        foreach ($taxes as $rate => &$group) {
            if (!is_array($group) || !isset($byRate[$rate])) {
                throw new DomainException('Eine eingefrorene Steuergruppe lässt sich keiner Position zuordnen.');
            }
            $this->reverseAmounts($group);
            foreach (self::AMOUNTS as $field) {
                if ($byRate[$rate][$field] !== $group[$field]) {
                    throw new DomainException('Die eingefrorenen Positionen und Steuergruppen stimmen nicht überein.');
                }
            }
        }
        unset($group);
        $original = [
            'net' => (int) $document['net_cents'],
            'tax' => (int) $document['tax_cents'],
            'gross' => (int) $document['original_gross_cents'],
        ];
        if (count($taxes) !== count($byRate) || $totals !== array_map(static function (int $amount): int {
            return -$amount;
        }, $original)) {
            throw new DomainException('Die eingefrorenen Positionen, Steuergruppen und Belegsummen stimmen nicht überein.');
        }

        return [
            'status' => 'blocked',
            'blocking_reason' => 'Für die lokale Ausstellung fehlt eine schriftlich freigegebene Korrekturregelversion.',
            'invoice_number' => $document['invoice_number'],
            'currency' => $document['currency'],
            'rule_version' => $document['rule_version'],
            'reason' => $reason,
            'original' => $original,
            'positions' => $positions,
            'taxes' => $taxes,
            'totals' => $totals,
            'remaining' => $empty,
        ];
    }

    public function approvedPreview(array $document, array $references, string $reason, bool $lockBooking = false): array
    {
        Krone_Accounting_Profile::check('correction');
        $preview = $this->previewCancellation($document, $references, $reason);
        $this->assertUnpaidSyntheticOriginal($document, $lockBooking);
        $preview['status'] = 'ready_for_issue';
        $preview['issue_date'] = wp_date('Y-m-d');
        $preview['hash'] = hash('sha256', serialize([Krone_Accounting_Profile::name(), self::RULE, $preview['issue_date'], $document, $reason]));
        return $preview;
    }

    public function assertUnpaidSyntheticOriginal(array $document, bool $lockBooking): void
    {
        if (Krone_Payment_Review::active()) throw new DomainException('Vollstorno über den geprüften Korrekturvorgang ausstellen.');
        if (wp_get_environment_type() !== 'local' || !defined('DISABLE_WP_CRON') || DISABLE_WP_CRON !== true
            || !defined('KRONE_ACCOUNTING_ISOLATED_TEST') || KRONE_ACCOUNTING_ISOLATED_TEST !== true
            || !current_user_can('manage_options')) {
            throw new DomainException('Stornoausstellung ist nur in der isolierten lokalen Administration verfügbar.');
        }

        $draft = json_decode($document['draft_snapshot'], true);
        if (($draft['channel'] ?? '') !== 'synthetic-local-test'
            || ($draft['paid_observed'] ?? null) !== 0 || !isset($draft['payment_events'], $draft['adjustments'])
            || $draft['payment_events'] !== [] || $draft['adjustments'] !== []
            || ($draft['invoice_design']['version'] ?? '') !== 'krone-native-v1.0' || !is_array($draft['invoice_details'] ?? null)) {
            throw new DomainException('Das Original benötigt einen vollständigen Krone-Snapshot einer unbezahlten synthetischen Buchung ohne Anpassungen.');
        }

        global $wpdb;
        $tail = $lockBooking ? ' FOR UPDATE' : '';
        $booking = $wpdb->get_row($wpdb->prepare(
            "SELECT channel, totpaid, refund FROM {$wpdb->prefix}vikbooking_orders WHERE id = %d{$tail}",
            $document['booking_id']
        ), ARRAY_A);
        if (!$booking || $booking['channel'] !== 'synthetic-local-test' || !is_numeric($booking['totpaid'])
            || !is_numeric($booking['refund']) || (float) $booking['totpaid'] !== 0.0 || (float) $booking['refund'] !== 0.0) {
            throw new DomainException('VikBooking muss eine synthetische Buchung ohne Zahlung oder Rückerstattung ausweisen.');
        }

        $payment = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}".Krone_Payment_Review::registerName()." WHERE booking_id = %d LIMIT 1",
            $document['booking_id']
        ));
        if ($wpdb->last_error || $payment !== null) {
            throw new DomainException('Synthetische Zahlung vorhanden oder unklar. Bitte den Korrekturvorgang verwenden.');
        }

        $table = $wpdb->prefix . 'krone_invoice_documents';
        $other = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$table} WHERE booking_id = %d AND document_type IN ('deposit','refund_record','final') LIMIT 1",
            $document['booking_id']
        ));
        if ($wpdb->last_error || $other !== null) {
            throw new DomainException('Die Buchung darf keine Anzahlungs-, Rückerstattungs- oder Schlussbelege haben.');
        }
    }

    private function reverseAmounts(array &$row): void
    {
        foreach (self::AMOUNTS as $field) {
            if (!is_int($row[$field] ?? null) || $row[$field] < 0) {
                throw new DomainException('Im Original fehlt ein gültiger eingefrorener Centbetrag.');
            }
            $row[$field] = -$row[$field];
        }
        if ($row['net'] + $row['tax'] !== $row['gross']) {
            throw new DomainException('Netto, Steuer und Brutto stimmen im Original nicht überein.');
        }
    }
}
