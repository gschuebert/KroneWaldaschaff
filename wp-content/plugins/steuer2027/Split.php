<?php
declare(strict_types=1);

namespace Steuer2027;

use DomainException;

final class Split
{
    /** Convert a database decimal without using floating point for tax arithmetic. */
    public static function units($amount, int $places = 2): int
    {
        if (!preg_match('/^(\d{1,9})(?:\.(\d+))?$/D', (string) $amount, $parts)) {
            throw new DomainException('Betrag oder Steuersatz fehlt oder ist ungültig.');
        }
        $fraction = $parts[2] ?? '';
        if (trim(substr($fraction, $places), '0') !== '') {
            throw new DomainException('Betrag nicht centgenau.');
        }
        return (int) $parts[1] * (10 ** $places) + (int) substr(str_pad($fraction, $places, '0'), 0, $places);
    }

    /** Rates in thousandths of one percent, amounts in cents. */
    public static function line(string $label, int $gross, int $rate): array
    {
        if ($gross < 0 || $gross > 99999999999 || $rate < 0 || $rate > 100000) {
            throw new DomainException('Zimmerpreis oder Steueranteil unplausibel.');
        }
        $denominator = 100000 + $rate;
        $net = intdiv($gross * 100000 + intdiv($denominator, 2), $denominator);
        $tax = $gross - $net;
        return compact('label', 'gross', 'rate', 'net', 'tax');
    }

    public static function room(int $price, int $rate, int $adults, int $nights, bool $included, array $options): array
    {
        if ($price <= 0 || $adults < 1 || $nights < 1) {
            throw new DomainException('Zimmerpreis, Belegung oder Nächte prüfen.');
        }
        $lines = [];
        if ($included) {
            if (count($options) !== 2 || count(array_unique(array_column($options, 'id'))) !== 2) {
                throw new DomainException('Zwei unterschiedliche Frühstücksoptionen auswählen.');
            }
            foreach ($options as $option) {
                $part = $option['cost'] * $adults * $nights;
                if ($part <= 0 || $part >= $price) {
                    throw new DomainException('Frühstückspreise und Zimmerpreis prüfen.');
                }
                $price -= $part;
                $lines[] = self::line($option['name'], $part, $option['rate']);
            }
        }
        array_unshift($lines, self::line('Übernachtung', $price, $rate));
        return $lines;
    }

    public static function totals(array $lines): array
    {
        $totals = [];
        foreach ($lines as $line) {
            $rate = $line['rate'];
            $totals[$rate] ??= ['net'=>0, 'tax'=>0, 'gross'=>0];
            foreach (['net','tax','gross'] as $field) {
                $totals[$rate][$field] += $line[$field];
            }
        }
        ksort($totals);
        return $totals;
    }
}
