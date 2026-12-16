<?php

declare(strict_types=1);

require_once __DIR__ . '/class-accounting-profile.php';

final class Krone_Accounting_Rules
{
    public const OPTION = 'krone_accounting_rules';

    public function state(): array
    {
        return (array) get_option(self::OPTION, []) + ['test_mode' => true, 'versions' => []];
    }

    public function taxChoices(): array
    {
        if (!class_exists('VikBooking')) {
            return [];
        }
        global $wpdb;
        $table = $wpdb->prefix . 'vikbooking_iva';
        return (array) $wpdb->get_results("SELECT id, name, aliq, taxcap FROM {$table} ORDER BY name, id", ARRAY_A);
    }

    public function tariffChoices(): array
    {
        if (!class_exists('VikBooking')) {
            return [];
        }
        global $wpdb;
        $rates = $wpdb->prefix . 'vikbooking_prices';
        $tariffs = $wpdb->prefix . 'vikbooking_dispcost';
        return array_column((array) $wpdb->get_results(
            "SELECT p.id, p.name, MIN(t.id) AS tariff_id FROM {$rates} p
              INNER JOIN {$tariffs} t ON t.idprice = p.id GROUP BY p.id, p.name ORDER BY p.name, p.id",
            ARRAY_A
        ), null, 'tariff_id');
    }

    public function save(array $input): void
    {
        $state=$this->proposed($input);
        update_option(self::OPTION,$state,false);
        if ($this->state()!==$state) throw new DomainException('Regelstand konnte nicht gespeichert werden.');
    }

    public function proposed(array $input): array
    {
        Krone_Accounting_Profile::check('settings');
        $state = $this->state();
        $version = trim((string) ($input['version'] ?? ''));
        $date = (string) ($input['valid_from'] ?? '');
        if (!preg_match('/^[a-zA-Z0-9._-]{1,40}$/D', $version) || !self::validDate($date)) {
            throw new DomainException('Bitte eine gültige Regelversion und ein Gültigkeitsdatum angeben.');
        }
        $taxes = array_column($this->taxChoices(), null, 'id');
        $currency = class_exists('VikBooking') ? strtoupper(trim(VikBooking::getCurrencyCodePp())) : '';
        if (!preg_match('/^[A-Z]{3}$/D', $currency)) {
            throw new DomainException('Bitte zuerst einen gültigen VikBooking-Währungscode konfigurieren.');
        }
        $rule = ['version' => $version, 'valid_from' => $date, 'currency' => $currency, 'tax_ids' => [], 'components' => []];
        foreach (['room' => 'Unterkunft', 'food' => 'Frühstück Speisen', 'drink' => 'Frühstück Getränke'] as $key => $label) {
            $id = (int) ($input[$key . '_tax'] ?? 0);
            $record = $taxes[$id] ?? [];
            if (!isset($record['aliq']) || (float) ($record['taxcap'] ?? 0) > 0) {
                throw new DomainException('Bitte gültige VikBooking-Steuerzuordnungen ohne Steuerdeckel wählen.');
            }
            $rate = self::decimal((string) $record['aliq']);
            if ($rate > 10000) {
                throw new DomainException('Der gewählte Steuersatz liegt außerhalb des unterstützten Bereichs.');
            }
            $rule['tax_ids'][$key] = $id;
            if ($key === 'room') {
                $rule['room_rate'] = $rate;
                continue;
            }
            $price = self::decimal((string) ($input[$key . '_price'] ?? ''));
            if ($price <= 0 || $price > 100000) {
                throw new DomainException('Frühstücksanteile müssen zwischen 0,01 und 1.000,00 liegen.');
            }
            $rule['components'][] = ['name' => $label, 'unit_cents' => $price, 'rate' => $rate];
        }

        foreach ($state['versions'] as $saved) {
            if ($saved === $rule) {
                $state['test_mode'] = !empty($input['test_mode']);
                return $state;
            }
            if ($saved['version'] === $version || $saved['valid_from'] === $date) {
                throw new DomainException('Version und Gültigkeitsdatum müssen eindeutig sein. Gespeicherte Regeln bleiben erhalten.');
            }
        }
        $state['test_mode'] = !empty($input['test_mode']);
        $state['versions'][] = $rule;
        usort($state['versions'], static function (array $a, array $b): int { return strcmp($a['valid_from'], $b['valid_from']); });
        return $state;
    }

    public function effective(string $date, ?array $state=null): array
    {
        if (!self::validDate($date)) {
            throw new DomainException('Ungültiger Leistungsbeginn.');
        }
        foreach (array_reverse(($state ?? $this->state())['versions']) as $rule) {
            if ($rule['valid_from'] <= $date) {
                return $rule;
            }
        }
        throw new DomainException('Für den Leistungsbeginn gibt es noch keine gültige Aufteilungsregel.');
    }

    public static function validDate(string $date): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts)
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }

    public static function decimal(string $value): int
    {
        $value = str_replace(',', '.', trim($value));
        if (!preg_match('/^\d{1,7}(?:\.\d{1,2}0*)?$/D', $value)) {
            throw new DomainException('Bitte einen Betrag mit höchstens zwei relevanten Nachkommastellen angeben.');
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        return (int) $whole * 100 + (int) substr(str_pad($fraction, 2, '0'), 0, 2);
    }
}
