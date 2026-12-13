<?php

declare(strict_types=1);

require_once __DIR__ . '/class-breakfast-allocation.php';

/**
 * Builds a recalculable draft. This class never issues or persists a document.
 */
final class Krone_Accounting_Draft
{
    public function build(array $booking, array $rooms, array $rule): array
    {
        $allocation = new Krone_Accounting_Breakfast_Allocation();
        $original = $booking['gross'] ?? null;
        if (!is_int($original) || $original <= 0 || $original > 100000000
            || !preg_match('/^[A-Z]{3}$/D', $booking['currency'] ?? '')
            || empty($rule['version']) || empty($rule['valid_from']) || !$rooms) {
            throw new DomainException('Buchungswert, Währung, Zimmer oder Regelstand fehlen.');
        }

        $lines = $roomsById = [];
        $issues = $booking['issues'] ?? [];
        if (isset($rule['currency']) && $booking['currency'] !== $rule['currency']) {
            $issues[] = 'rule_currency_mismatch';
        }
        foreach ($rooms as $room) {
            $id = (string) ($room['id'] ?? '');
            $recognition = $room['breakfast'] ?? [];
            $included = $recognition['included'] ?? null;
            if ($id === '' || isset($roomsById[$id]) || !is_int($room['guests'] ?? null)
                || !is_int($room['nights'] ?? null) || !is_int($room['gross'] ?? null)
                || !is_string($room['first_date'] ?? null) || !is_string($room['last_date'] ?? null)) {
                throw new DomainException('Die Zimmerzuordnung oder der Leistungszeitraum ist ungültig.');
            }
            $first = DateTimeImmutable::createFromFormat('!Y-m-d', $room['first_date']);
            $last = DateTimeImmutable::createFromFormat('!Y-m-d', $room['last_date']);
            if (!$first || !$last || $first->format('Y-m-d') !== $room['first_date']
                || $last->format('Y-m-d') !== $room['last_date'] || $last <= $first
                || $first->diff($last)->days !== $room['nights']) {
                throw new DomainException('Der Leistungszeitraum passt nicht zu den Übernachtungen.');
            }
            if ($room['first_date'] < $rule['valid_from']) {
                $issues[] = 'rule_not_effective';
            }
            if (!is_bool($included) || ($recognition['status'] ?? '') !== 'resolved') {
                $issues[] = 'breakfast_unresolved:' . $id;
                $included = false;
            }
            $people = $recognition['included_people'] ?? 0;
            if (!is_int($people) || $people < 0 || $people > $room['guests']) {
                throw new DomainException('Die Anzahl der frühstücksberechtigten Personen ist ungültig.');
            }
            $roomLines = $allocation->room($room['gross'], $rule['room_rate'], $people, $room['nights'], $included, $rule['components']);
            foreach ($roomLines as $index => $line) {
                $lines[] = $line + ['room_id' => $id, 'kind' => $index === 0 ? 'accommodation' : 'included_breakfast'];
            }
            foreach ($room['extras'] ?? [] as $extra) {
                if (empty($extra['name']) || !array_key_exists('breakfast_overlap', $extra)) {
                    throw new DomainException('Eine Zusatzleistung ist nicht eindeutig zugeordnet.');
                }
                if ($included && $extra['breakfast_overlap'] !== false) {
                    $issues[] = 'breakfast_extra_unreconciled:' . $id;
                }
                $lines[] = [
                    'name' => $extra['name'], 'gross' => $extra['gross'], 'rate' => $extra['rate'],
                    'room_id' => $id, 'kind' => 'separate_service',
                ] + array_intersect_key($extra, array_flip(['tax_id','option_id','quantity','unit_cents','history_id']));
            }
            $roomsById[$id] = $room;
        }

        $summary = $allocation->summarize($lines);
        $positions = $this->distributeTax($lines, $summary['rates']);
        $adjustments = $booking['adjustments'] ?? [];
        foreach ($adjustments as $adjustment) {
            if (!in_array($adjustment['kind'] ?? '', ['coupon', 'discount', 'refund'], true)
                || !is_int($adjustment['cents'] ?? null) || $adjustment['cents'] <= 0) {
                throw new DomainException('Ein Gutschein, Rabatt oder Erstattungswert ist ungültig.');
            }
        }
        if ($adjustments) {
            $issues[] = 'adjustment_tax_rule_unconfirmed';
        }
        if ($summary['gross'] !== $original) {
            $issues[] = 'original_gross_mismatch';
        }

        return [
            'kind' => 'draft',
            'booking_id' => $booking['id'] ?? null,
            'booking_revision' => $booking['revision'] ?? null,
            'channel' => $booking['channel'] ?? 'unknown',
            'currency' => $booking['currency'],
            'original_gross' => $original,
            'rooms' => $roomsById,
            'rule' => $rule,
            'positions' => $positions,
            'totals_before_adjustments' => $summary,
            'totals' => $issues ? null : $summary,
            'adjustments' => $adjustments,
            'payment_events' => $booking['payment_events'] ?? [],
            'paid_observed' => $booking['paid_observed'] ?? null,
            'status' => $issues ? 'blocked' : 'calculated',
            'issues' => array_values(array_unique($issues)),
        ];
    }

    /**
     * Allocate the rounded VAT total per rate using largest remainders.
     * Ties are broken by the original position order.
     */
    private function distributeTax(array $lines, array $rates): array
    {
        $remainders = [];
        $remaining = array_map(static function (array $group): int { return $group['tax']; }, $rates);
        foreach ($lines as $index => &$line) {
            $rate = $line['rate'];
            $numerator = $line['gross'] * $rate;
            $divisor = 10000 + $rate;
            $line['tax'] = intdiv($numerator, $divisor);
            $remaining[$rate] -= $line['tax'];
            $remainders[$rate][$index] = $numerator % $divisor;
        }
        unset($line);
        foreach ($remainders as $rate => $group) {
            uksort($group, static function ($a, $b) use ($group): int {
                return ($group[$b] <=> $group[$a]) ?: ($a <=> $b);
            });
            foreach (array_slice(array_keys($group), 0, $remaining[$rate]) as $index) {
                $lines[$index]['tax']++;
            }
        }
        foreach ($lines as &$line) {
            $line['net'] = $line['gross'] - $line['tax'];
        }
        unset($line);
        return $lines;
    }
}
