<?php

declare(strict_types=1);

final class Krone_Accounting_Breakfast_Allocation
{
    /**
     * Rates are basis points (700 = 7%). Amounts are gross cents.
     * Breakfast is charged per eligible guest and night.
     */
    public function room(int $gross, int $rate, int $guests, int $nights, bool $included, array $components): array
    {
        if ($gross <= 0 || $gross > 100000000 || $rate < 0 || $rate > 10000
            || $guests < 0 || $guests > 100 || $nights < 1 || $nights > 366
            || ($included && (!$guests || count($components) !== 2))) {
            throw new DomainException('Invalid room or breakfast basis.');
        }

        $room = ['name' => 'Übernachtung', 'gross' => $gross, 'rate' => $rate];
        $extras = [];
        $names = [];
        foreach ($included ? $components : [] as $component) {
            $name = $component['name'] ?? '';
            $price = $component['unit_cents'] ?? null;
            $tax = $component['rate'] ?? null;
            if (!is_string($name) || trim($name) === '' || in_array($name, $names, true)
                || !is_int($price) || $price <= 0 || $price > 100000
                || !is_int($tax) || $tax < 0 || $tax > 10000) {
                throw new DomainException('Invalid or duplicate breakfast component.');
            }
            $amount = $price * $guests * $nights;
            $room['gross'] -= $amount;
            $extras[] = ['name' => $name, 'gross' => $amount, 'rate' => $tax];
            $names[] = $name;
        }
        if ($room['gross'] <= 0) {
            throw new DomainException('Accommodation balance must be positive.');
        }

        return array_merge([$room], $extras);
    }

    /** Round tax half up once per document and tax rate. */
    public function summarize(array $lines): array
    {
        $grossByRate = [];
        foreach ($lines as $line) {
            $gross = $line['gross'] ?? null;
            $rate = $line['rate'] ?? null;
            if (!is_int($gross) || $gross < 0 || $gross > 100000000
                || !is_int($rate) || $rate < 0 || $rate > 10000) {
                throw new DomainException('Invalid amount or rate in tax summary.');
            }
            $grossByRate[$rate] = ($grossByRate[$rate] ?? 0) + $gross;
        }
        ksort($grossByRate);
        $summary = ['gross' => array_sum($grossByRate), 'net' => 0, 'tax' => 0, 'rates' => []];
        if ($summary['gross'] > 100000000) {
            throw new DomainException('Amount exceeds the prototype range.');
        }
        foreach ($grossByRate as $rate => $gross) {
            $divisor = 10000 + $rate;
            $tax = intdiv($gross * $rate + intdiv($divisor, 2), $divisor);
            $summary['rates'][$rate] = ['gross' => $gross, 'net' => $gross - $tax, 'tax' => $tax];
            $summary['tax'] += $tax;
            $summary['net'] += $gross - $tax;
        }
        return $summary;
    }
}
