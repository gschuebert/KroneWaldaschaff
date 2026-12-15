<?php

declare(strict_types=1);

/** Fixed, single VBO options only. Never infer a historical price from a residual. */
final class Krone_Native_Services
{
    private const EVENTS = ['NB', 'NC', 'NP', 'MB', 'MW', 'NO', 'MC'];

    private static function approved(): array
    {
        return defined('KRONE_ACCOUNTING_FIXED_OPTIONS') && is_array(KRONE_ACCOUNTING_FIXED_OPTIONS)
            ? KRONE_ACCOUNTING_FIXED_OPTIONS : [];
    }

    private static function history(int $booking): array
    {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, type, total, dt FROM {$wpdb->prefix}vikbooking_orderhistory
             WHERE idorder=%d AND type IN ('NB','NC','NP','MB','MW','NO','MC') ORDER BY id DESC LIMIT 2", $booking
        ), ARRAY_A);
        if (!is_array($rows) || $wpdb->last_error) throw new DomainException('VBO-Leistungshistorie nicht lesbar.');
        return $rows;
    }

    private static function key(int $booking, int $event): string
    {
        return 'krone_vbo_services_' . $booking . '_' . $event;
    }

    private static $pending;

    public static function beforeInsert($result, $record)
    {
        if (self::approved() && empty($record->id) && in_array($record->type ?? '', self::EVENTS, true)) {
            self::$pending = $record;
        }
        return $result;
    }

    // Bind evidence only to the same newly inserted VBO record, never to an old history lookup.
    public static function observe($record): void
    {
        if (!is_object($record) || self::$pending !== $record) return;
        self::$pending = null;
        try {
            if (Krone_Accounting_Profile::reason('invoice') !== '') return;
            global $wpdb;
            $id = (int) $record->idorder;
            $events = self::history($id);
            if (!$events || (int) $events[0]['id'] !== (int) $record->id || $events[0]['type'] !== $record->type) return;
            $previous = [];
            if (in_array($record->type, ['MB','MW','MC'], true)) {
                if (!isset($events[1])) return;
                $old = get_option(self::key($id, (int) $events[1]['id']));
                if (!is_array($old) || ($old['event'] ?? null) !== $events[1]) return;
                $previous = $old['lines'];
            } elseif (isset($events[1])) {
                return;
            }
            $booking = $wpdb->get_row($wpdb->prepare(
                "SELECT id, roomsnum, total, refund, chcurrency, coupon, tot_fees, tot_city_taxes
                 FROM {$wpdb->prefix}vikbooking_orders WHERE id=%d", $id
            ), ARRAY_A);
            $rooms = $wpdb->get_results($wpdb->prepare(
                "SELECT id, idroom, optionals, extracosts, room_cost, cust_cost FROM {$wpdb->prefix}vikbooking_ordersrooms
                 WHERE idorder=%d ORDER BY id", $id
            ), ARRAY_A);
            if (!$booking || !$rooms || count($rooms) !== (int) $booking['roomsnum'] || !VikBooking::ivaInclusa()
                || !empty($booking['coupon']) || (float) $booking['refund'] != 0 || (float) $booking['tot_fees'] != 0
                || (float) $booking['tot_city_taxes'] != 0 || ($booking['chcurrency'] ?: 'EUR') !== 'EUR'
                || VikBooking::getCurrencyCodePp() !== 'EUR') return;
            $lines = self::lines($rooms);
            $gross = 0;
            foreach ($rooms as $room) {
                $gross += Krone_Accounting_Rules::decimal((string) ((float) $room['cust_cost'] > 0 ? $room['cust_cost'] : $room['room_cost']));
                foreach ($lines[$room['id']] ?? [] as $option => $line) {
                    if (isset($previous[$room['id']][$option]) && $previous[$room['id']][$option] !== $line) return;
                    $gross += $line['gross'];
                }
            }
            if ($gross !== Krone_Accounting_Rules::decimal($booking['total'])
                || $gross !== Krone_Accounting_Rules::decimal($events[0]['total'])) return;
            add_option(self::key($id, (int) $record->id), ['event'=>$events[0], 'lines'=>$lines], '', false);
        } catch (Throwable $e) {
            // Missing evidence will block the invoice with a specific reason on read.
        }
    }

    public static function read(array $booking, array $rooms): array
    {
        $current = self::lines($rooms);
        if (!$current) return [];
        $id = (int) $booking['id'];
        $event = self::history($id)[0] ?? null;
        $saved = $event ? get_option(self::key($id, (int) $event['id'])) : false;
        if (!$saved || ($saved['event'] ?? null) !== $event) {
            throw new DomainException('Historischer VBO-Preis- und Steuernachweis fehlt. Manuelle Prüfung erforderlich.');
        }
        if ($current !== $saved['lines']) throw new DomainException('Option, Zimmer, Preis oder Steuer seit der Buchung geändert.');
        if ((float) $booking['refund'] != 0 || Krone_Accounting_Rules::decimal($event['total']) !== Krone_Accounting_Rules::decimal($booking['total'])) {
            throw new DomainException('Erstattung oder abweichender VBO-Leistungswert. Manuelle Prüfung erforderlich.');
        }
        $items = [];
        foreach ($saved['lines'] as $room => $lines) {
            foreach ($lines as $line) {
                $items[$room][] = $line + ['history_id'=>(int) $event['id'], 'observed_at'=>$event['dt']];
            }
        }
        return $items;
    }

    public static function assertUnchanged(array $document): void
    {
        global $wpdb;
        $saved = json_decode($document['draft_snapshot'], true, 512, JSON_THROW_ON_ERROR);
        $booking = (int) $document['booking_id'];
        $rooms = $wpdb->get_results($wpdb->prepare(
            "SELECT id, idroom, optionals, extracosts FROM {$wpdb->prefix}vikbooking_ordersrooms WHERE idorder=%d ORDER BY id",
            $booking
        ), ARRAY_A);
        if ($wpdb->last_error) throw new DomainException('Zimmerleistungen nicht lesbar.');
        $current = self::lines($rooms);
        $expected = $saved['native_services'] ?? [];
        foreach ($expected as $row => $items) {
            foreach ($items as $line) {
                unset($line['history_id'], $line['observed_at']);
                $id = $line['option_id'];
                if (($current[$row][$id] ?? null) !== $line) {
                    throw new DomainException('Zusatzleistung seit Belegreservierung geändert. Manuelle Korrekturprüfung erforderlich.');
                }
                unset($current[$row][$id]);
            }
        }
        if (array_filter($current)) throw new DomainException('Neue Zusatzleistung nach Ausstellung. Manuelle Korrekturprüfung erforderlich.');
    }

    private static function lines(array $rooms): array
    {
        $lines = [];
        foreach ($rooms as $room) {
            if (!in_array(trim((string) ($room['extracosts'] ?? '')), ['', '[]'], true)) {
                throw new DomainException('Freie Zusatzkosten ohne eindeutige Leistungs-ID und historische Steuergrundlage.');
            }
            $raw = (string) ($room['optionals'] ?? '');
            if ($raw === '') continue;
            $row = (int) $room['id'];
            foreach (explode(';', preg_replace('/;$/D', '', $raw)) as $entry) {
                if (!preg_match('/^([1-9][0-9]{0,9}):([1-9][0-9]*)$/D', $entry, $parts)) {
                    throw new DomainException("Ungültige Optionsmenge oder Preisvariante in Zimmerzeile {$row}.");
                }
                $id = (int) $parts[1];
                if (isset($lines[$row][$id])) throw new DomainException("Option {$id} in Zimmerzeile {$row} doppelt.");
                $lines[$row][$id] = self::fixed($id, $parts[2], (int) $room['idroom']);
            }
        }
        return $lines;
    }

    private static function fixed(int $id, string $quantity, int $room): array
    {
        global $wpdb;
        $option = VikBooking::getSingleOption($id);
        if (!$option) throw new DomainException("Unbekannte VBO-Zusatzleistung {$id}.");
        $name = trim((string) $option['name']);
        if (preg_match('/frühstück|fruehstueck|breakfast/iu', $name)) {
            throw new DomainException("Frühstücksoption {$id} überschneidet sich möglicherweise mit dem Zimmerpreis.");
        }
        if ($name === '' || (self::approved()[$id] ?? null) !== $name) {
            throw new DomainException("VBO-Option {$id} ist nicht als separate Leistung freigegeben.");
        }
        if ($quantity !== '1') throw new DomainException("Option {$id} benötigt einen belegten Mengenendpreis.");
        foreach (['perday','perperson','pcentroom','ifchildren','is_citytax','is_fee','forcesel','hmany','maxprice'] as $field) {
            if (!is_numeric($option[$field] ?? null) || (float) $option[$field] != 0) {
                throw new DomainException("Nicht unterstützte Preisvariante {$field} bei Option {$id}.");
            }
        }
        $params = json_decode($option['oparams'] ?: '{}', true);
        if (!is_array($params) || array_filter(array_diff_key($params, ['mingueststype'=>1, 'maxgueststype'=>1]))
            || !empty($option['ageintervals'])
            || has_filter('onCalculateBookingOptionFeeCost') || has_filter('vikbooking_calculate_booking_option_fee_cost')
            || has_filter('calculate_booking_option_fee_cost')) {
            throw new DomainException("Sonderregel oder Preisfilter bei Option {$id} nicht freigegeben.");
        }
        $taxId = (int) $option['idiva'];
        $tax = $wpdb->get_row($wpdb->prepare("SELECT aliq,taxcap FROM {$wpdb->prefix}vikbooking_iva WHERE id=%d", $taxId), ARRAY_A);
        if (!$taxId || !$tax || !is_numeric($tax['aliq']) || (float) $tax['taxcap'] != 0) {
            throw new DomainException("Steuer-ID für Option {$id} fehlt, ist unbekannt oder hat eine Steuergrenze.");
        }
        $rate = Krone_Accounting_Rules::decimal($tax['aliq']);
        if (!in_array($rate, [700,1900], true)) throw new DomainException("Steuersatz für Option {$id} nicht freigegeben.");
        $gross = Krone_Accounting_Rules::decimal((string) VikBooking::sayOptionalsPlusIva($option['cost'], $taxId));
        if (!$gross) throw new DomainException("Kein gültiger Festpreis für Option {$id}.");
        return [
            'option_id'=>$id, 'name'=>$name, 'room_type_id'=>$room, 'quantity'=>1, 'unit_cents'=>$gross,
            'gross'=>$gross, 'tax_id'=>$taxId, 'rate'=>$rate, 'breakfast_overlap'=>false,
            'definition_hash'=>hash('sha256', serialize($option)),
        ];
    }
}
