<?php

declare(strict_types=1);

require_once __DIR__ . '/class-breakfast-provider.php';
require_once __DIR__ . '/class-accounting-draft.php';
require_once __DIR__ . '/class-native-services.php';
require_once __DIR__ . '/class-payment-review.php';

final class Krone_Accounting_Booking_Draft
{
    public function read(int $id, Krone_Accounting_Rules $rules): array
    {
        if ($id <= 0 || !class_exists('VikBooking')) {
            throw new DomainException('Bitte eine gültige VikBooking-Buchungsnummer eingeben.');
        }
        global $wpdb;
        $orders = $wpdb->prefix . 'vikbooking_orders';
        $rooms = $wpdb->prefix . 'vikbooking_ordersrooms';
        $booking = $wpdb->get_row($wpdb->prepare(
            "SELECT id, status, closure, checkin, checkout, days, idorderota, channel, custdata, ota_type_data,
                    roomsnum, chcurrency, total, totpaid, coupon, refund, pkg, split_stay, tot_city_taxes, tot_fees
               FROM {$orders} WHERE id = %d",
            $id
        ), ARRAY_A);
        $records = $wpdb->get_results($wpdb->prepare(
            "SELECT id, idorder, idroom, adults, children, idtar, meals, otarplan, optionals, extracosts, room_cost, cust_cost
               FROM {$rooms} WHERE idorder = %d ORDER BY id",
            $id
        ), ARRAY_A);
        if (!$booking || !$records || count($records) !== (int) $booking['roomsnum']
            || $booking['status'] !== 'confirmed' || !empty($booking['closure'])
            || !empty($booking['split_stay']) || !empty($booking['pkg']) || !VikBooking::ivaInclusa()) {
            throw new DomainException('Die Vorschau benötigt eine vollständige bestätigte Bruttobuchung ohne Paket oder geteilten Aufenthalt.');
        }
        $siteCurrency = strtoupper(trim(VikBooking::getCurrencyCodePp()));
        $currency = strtoupper(trim((string) ($booking['chcurrency'] ?: $siteCurrency)));
        if ($currency !== $siteCurrency) {
            throw new DomainException('Die Buchungswährung weicht von der Währung der Aufteilungsregeln ab.');
        }
        $first = wp_date('Y-m-d', (int) $booking['checkin']);
        $last = wp_date('Y-m-d', (int) $booking['checkout']);
        $rule = $rules->effective($first);
        $issues = [];
        if ($first >= $last || $rule['version'] !== $rules->effective(
            (new DateTimeImmutable($last, wp_timezone()))->modify('-1 day')->format('Y-m-d')
        )['version']) {
            $issues[] = 'rule_changes_during_stay';
        }
        if ((float) $booking['tot_city_taxes'] > 0 || (float) $booking['tot_fees'] > 0) {
            $issues[] = 'booking_fees_unreconciled';
        }
        $provider = new Krone_Accounting_Breakfast_Provider();
        $extras = Krone_Native_Services::read($booking, $records);
        $normalized = [];
        foreach ($records as $room) {
            $breakfast = $provider->resolve($booking, $room, false);
            if (!empty($room['children']) && $breakfast['included'] !== false) {
                $issues[] = 'child_eligibility_unconfirmed:' . $room['id'];
            }
            $normalized[] = [
                'id' => (int) $room['id'], 'room_id' => (int) $room['idroom'],
                'guests' => (int) $room['adults'] + (int) $room['children'], 'nights' => (int) $booking['days'],
                'gross' => Krone_Accounting_Rules::decimal((string) ((float) $room['cust_cost'] > 0 ? $room['cust_cost'] : $room['room_cost'])),
                'first_date' => $first, 'last_date' => $last, 'breakfast' => $breakfast,
                'extras' => $extras[$room['id']] ?? [],
            ];
        }
        $adjustments = [];
        if (!empty($booking['coupon'])) {
            $coupon = explode(';', $booking['coupon'], 3);
            $adjustments[] = ['kind' => 'coupon', 'cents' => Krone_Accounting_Rules::decimal($coupon[1] ?? ''), 'reference' => $coupon[0]];
        }
        if ((float) $booking['refund'] > 0) {
            $adjustments[] = ['kind' => 'refund', 'cents' => Krone_Accounting_Rules::decimal((string) $booking['refund'])];
        }
        unset($booking['custdata']);
        $draft = (new Krone_Accounting_Draft())->build([
            'id' => $id,
            'revision' => hash('sha256', serialize([$booking, $records, $normalized])),
            'currency' => $currency,
            'channel' => $booking['channel'] ?: ($booking['idorderota'] ? 'ota' : 'direct'),
            'gross' => Krone_Accounting_Rules::decimal((string) $booking['total']),
            'paid_observed' => Krone_Accounting_Rules::decimal((string) ($booking['totpaid'] ?: '0')),
            'adjustments' => $adjustments,
            'issues' => $issues,
        ], $normalized, $rule);
        $draft['native_services'] = $extras;
        if ($extras && in_array('original_gross_mismatch', $draft['issues'], true)) {
            throw new DomainException('Zimmer und Zusatzleistungen stimmen nicht mit dem VBO-Gesamtbetrag überein.');
        }
        if (Krone_Payment_Review::active()) {
            $draft['payment_review'] = Krone_Payment_Review::inspect($draft);
            $draft['booking_revision'] = hash('sha256', serialize([$draft['booking_revision'], $draft['payment_review']]));
        }
        return $draft;
    }
}
