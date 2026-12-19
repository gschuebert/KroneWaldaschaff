<?php
declare(strict_types=1);

namespace Steuer2027;

use DomainException;
use VBOMealplanManager;

final class Booking
{
    public const CONFIG = 'steuer2027_option_ids';

    public static function options(): array
    {
        global $wpdb;
        $p = $wpdb->prefix.'vikbooking_';
        $rows = $wpdb->get_results("SELECT o.*, i.aliq,i.taxcap,i.breakdown FROM {$p}optionals o
            LEFT JOIN {$p}iva i ON i.id=o.idiva ORDER BY o.ordering,o.id", ARRAY_A);
        if (!is_array($rows)) {
            throw new DomainException('VikBooking-Optionen nicht verfügbar.');
        }
        return array_column($rows, null, 'id');
    }

    public static function rates(array $ids): array
    {
        $all = self::options();
        $result = [];
        foreach ($ids as $id) {
            $o = $all[$id] ?? null;
            if (!$o || !$o['perperson'] || !$o['perday'] || $o['ifchildren'] || $o['pcentroom']
                || $o['is_citytax'] || $o['is_fee'] || $o['ageintervals'] || (float)$o['maxprice'] > 0
                || $o['breakdown'] || $o['taxcap'] || (float)$o['cost'] <= 0) {
                throw new DomainException('Bitte feste, positive Preise je Erwachsenem und Nacht wählen.');
            }
            $result[$id] = ['id'=>(int)$id, 'name'=>$o['name'], 'cost'=>Split::units($o['cost']),
                'rate'=>Split::units($o['aliq'], 3)];
        }
        if (count($result) !== 2) {
            throw new DomainException('Zwei unterschiedliche Frühstücksoptionen auswählen.');
        }
        return $result;
    }

    // Only plugin-owned data. Never modify a VikBooking object or interrupt a booking.
    public static function remember($event): void
    {
        try {
            $id = (int)($event->idorder ?? 0);
            if ($id < 1 || !in_array($event->type ?? '', ['NB','NC','NP','NO'], true)) {
                return;
            }
            $key = 'steuer2027_prices_'.$id;
            if (get_option($key, false) === false) {
                add_option($key, self::rates((array)get_option(self::CONFIG, [])), '', false);
            }
        } catch (\Throwable $e) {
            // The report flags missing price evidence.
        }
    }

    private static function included(array $room, array $order): bool
    {
        $meals = VBOMealplanManager::getInstance();
        $flags = [];
        if (!empty($room['meals'])) {
            $list = $meals->roomRateIncludedMeals($room);
            if (!$list && trim($room['meals']) !== '[]') {
                throw new DomainException('Verpflegungsangabe unklar.');
            }
            $flags[] = isset($list['breakfast']);
        }
        if (!empty($order['idorderota']) || !empty($order['channel'])) {
            preg_match_all('/^Breakfast Included:[ \t]*(1|0|yes|no|true|false)[ \t]*\r?$/im',
                (string)$order['custdata'], $matches);
            foreach ($matches[1] as $flag) {
                $flags[] = filter_var($flag, FILTER_VALIDATE_BOOLEAN);
            }
            if (!$flags && isset($meals->otaDataIncludedMeals($order, $room)['breakfast'])) {
                $flags[] = true;
            }
        } elseif (!empty($room['idprice'])) {
            $flags[] = (bool)$meals->ratePlanMealIncluded((int)$room['idprice'], 'breakfast');
        }
        if (!$flags || count(array_unique($flags)) !== 1) {
            throw new DomainException('Frühstück im Tarif oder Import nicht eindeutig.');
        }
        return $flags[0];
    }

    public static function read(int $id): array
    {
        global $wpdb;
        $p = $wpdb->prefix.'vikbooking_';
        if (!class_exists(VBOMealplanManager::class) || !\VikBooking::ivaInclusa()
            || strtoupper(\VikBooking::getCurrencyCodePp()) !== 'EUR') {
            throw new DomainException('VikBooking mit EUR-Bruttopreisen erforderlich.');
        }
        $order = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$p}orders WHERE id=%d",$id), ARRAY_A);
        if (!$order || $order['status'] !== 'confirmed' || $order['closure'] || $order['pkg']
            || $order['split_stay'] || $order['coupon'] || (float)$order['refund'] != 0
            || (float)$order['tot_fees'] || (float)$order['tot_city_taxes']
            || !in_array(strtoupper((string)$order['chcurrency']), ['','EUR'], true)) {
            throw new DomainException('Status, Währung, Preisnachlass, Gebühren oder Erstattung prüfen.');
        }
        $rooms = $wpdb->get_results($wpdb->prepare("SELECT r.*,d.idprice,d.cost AS tariff,i.aliq,i.breakdown,i.taxcap
            FROM {$p}ordersrooms r LEFT JOIN {$p}dispcost d ON d.id=r.idtar
            LEFT JOIN {$p}prices t ON t.id=d.idprice
            LEFT JOIN {$p}iva i ON i.id=IF(r.cust_cost>0,r.cust_idiva,t.idiva)
            WHERE r.idorder=%d ORDER BY r.id",$id), ARRAY_A);
        if (!$rooms || count($rooms)!==(int)$order['roomsnum']) {
            throw new DomainException('Zimmerzuordnung unvollständig.');
        }
        $prices = get_option('steuer2027_prices_'.$id, []);
        $lines = [];
        foreach ($rooms as $index=>$room) {
            if ($room['breakdown'] || $room['taxcap'] || !empty($room['optionals'])
                || !in_array(trim((string)$room['extracosts']),['','[]','{}'],true)) {
                throw new DomainException('Zusatzposition oder Sondersteuer prüfen · keine doppelte Anrechnung.');
            }
            $included = self::included($room,$order);
            if ($included && (int)$room['children'] > 0) {
                throw new DomainException('Frühstück für Kinder noch nicht festgelegt.');
            }
            if ($included && !$prices) {
                throw new DomainException('Kein gesicherter Optionspreis bei Buchung.');
            }
            $cost = (float)$room['cust_cost'] > 0 ? $room['cust_cost']
                : ((float)$room['room_cost'] > 0 ? $room['room_cost'] : $room['tariff']);
            $parts = Split::room(Split::units($cost),Split::units($room['aliq'],3),
                (int)$room['adults'],(int)$order['days'],$included,$prices);
            foreach ($parts as $part) {
                $lines[] = ['room'=>$index+1]+$part;
            }
        }
        if (array_sum(array_column($lines,'gross')) !== Split::units($order['total'])) {
            throw new DomainException('Zimmerpreise weichen von der Buchungssumme ab.');
        }
        return $lines;
    }
}
