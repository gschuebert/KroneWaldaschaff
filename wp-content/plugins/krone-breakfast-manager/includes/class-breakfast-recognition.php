<?php

defined('ABSPATH') || exit;

/**
 * Read-only breakfast result for a VikBooking room reservation.
 * The optional rate decision is a previously observed direct-booking state.
 */
final class Krone_Breakfast_Recognition
{
    public function resolve(array $row, array $extras, DateTimeZone $timezone, ?array $rateDecision = null): array
    {
        $adults = max(0, (int) ($row['adults'] ?? 0));
        $separate = 0;
        foreach ($extras as $id => $perPerson) {
            $units = $this->parseBreakfastQuantity($row['optionals'] ?? '', $id);
            $separate = max($separate, $units * ($perPerson ? $adults : 1));
        }

        $ota = !empty($row['idorderota']);
        $decision = $this->mealDecision($row, $ota, $rateDecision);
        $includedGuests = $decision['included'] === true ? $adults : 0;
        $quantity = max($includedGuests, $separate);
        $first = $last = null;
        $days = 0;
        if (!empty($row['checkin']) && !empty($row['checkout'])) {
            $start = (new DateTimeImmutable('@' . (int) $row['checkin']))->setTimezone($timezone)->setTime(0, 0);
            $end = (new DateTimeImmutable('@' . (int) $row['checkout']))->setTimezone($timezone)->setTime(0, 0);
            if ($end > $start) {
                $first = $start->modify('+1 day')->format('Y-m-d');
                $last = $end->format('Y-m-d');
                $days = (int) $start->diff($end)->days;
            }
        }

        return $decision + [
            'booking_id' => (int) ($row['order_id'] ?? 0),
            'room_reservation_id' => (int) ($row['order_room_id'] ?? 0),
            'room_id' => (int) ($row['idroom'] ?? 0),
            'channel' => (string) (($row['channel'] ?? '') ?: ($ota ? 'ota' : 'direct')),
            'tariff_id' => (int) ($row['idtar'] ?? 0),
            'ota_rate_plan' => (string) ($row['otarplan'] ?? ''),
            'eligible_people' => $quantity,
            'included_people' => $includedGuests,
            'separate_quantity' => $separate,
            'quantity_per_day' => $quantity,
            'breakfast_count' => $quantity * $days,
            'first_date' => $first,
            'last_date' => $last,
        ];
    }

    public function directRateDecision(array $row): array
    {
        if (!class_exists('VBOMealplanManager') || empty($row['idtar'])) {
            return $this->decision(null, 'none', 'direct_rate_unavailable');
        }
        $manager = VBOMealplanManager::getInstance();
        [$name, $id] = $manager->getPriceData((int) $row['idtar']);
        if (!$id) {
            return $this->decision(null, 'none', 'direct_rate_unavailable');
        }
        return $this->decision((bool) $manager->ratePlanMealIncluded($id, 'breakfast'), 'direct_rate')
            + ['rate_plan_id' => (int) $id, 'rate_plan_name' => (string) $name];
    }

    private function mealDecision(array $row, bool $ota, ?array $rateDecision): array
    {
        if (!class_exists('VBOMealplanManager')) {
            return $this->decision(null, 'none', 'meal_api_unavailable');
        }
        $manager = VBOMealplanManager::getInstance();
        $raw = $row['meals'] ?? null;
        $bookingFlag = null;
        $fallback = [];
        if ($ota && (int) ($row['roomsnum'] ?? 0) === 1) {
            $bookingFlag = $this->otaBookingFlag((string) ($row['custdata'] ?? ''));
            if ($bookingFlag === 'conflict') {
                return $this->decision(null, 'ota_booking_flag', 'ota_meals_conflict');
            }
            if ($bookingFlag !== true) {
                $fallback = $manager->otaDataIncludedMeals($row, $row);
            }
            if ($bookingFlag === false && isset($fallback['breakfast'])) {
                return $this->decision(null, 'ota_booking_flag', 'ota_meals_conflict');
            }
        }
        if ($raw !== null && $raw !== '') {
            $meals = $manager->roomRateIncludedMeals($row);
            $emptyList = $raw === [] || (is_string($raw) && json_decode($raw, true) === [] && trim($raw)[0] === '[');
            if (!$meals && !$emptyList) {
                return $this->decision(null, 'room_meals', 'room_meals_unrecognized');
            }
            $included = array_key_exists('breakfast', $meals);
            if (($bookingFlag !== null && $bookingFlag !== $included) || (!$included && isset($fallback['breakfast']))) {
                return $this->decision(null, 'room_meals', 'ota_meals_conflict');
            }
            return $this->decision($included, 'room_meals')
                + ($ota ? [] : array_intersect_key($rateDecision ?? [], array_flip(['rate_plan_id', 'rate_plan_name'])));
        }
        if ($ota) {
            if ($bookingFlag !== null) {
                return $this->decision($bookingFlag, 'ota_booking_flag');
            }
            return isset($fallback['breakfast'])
                ? $this->decision(true, 'ota_booking_fallback')
                : $this->decision(null, 'none', 'ota_meals_missing');
        }
        return $rateDecision ?? $this->directRateDecision($row);
    }

    private function otaBookingFlag(string $data)
    {
        // Channel Manager serializes its breakfast_included field under this literal key.
        preg_match_all('/^Breakfast Included:[ \t]*(1|0|yes|no|true|false)[ \t]*\r?$/im', $data, $matches);
        $values = array_unique(array_map(static function (string $value): bool {
            return in_array(strtolower($value), ['1', 'yes', 'true'], true);
        }, $matches[1]), SORT_REGULAR);
        return count($values) > 1 ? 'conflict' : ($values[0] ?? null);
    }

    private function decision(?bool $included, string $source, ?string $error = null): array
    {
        return [
            'included' => $included,
            'source' => $source,
            'status' => $error === 'ota_meals_conflict' ? 'conflict' : ($included === null ? 'unknown' : 'resolved'),
            'error' => $error,
        ];
    }

    public function parseBreakfastQuantity($optionals, int $extraId): int
    {
        if (!is_string($optionals) || $extraId <= 0) {
            return 0;
        }
        $quantity = 0;
        foreach (explode(';', $optionals) as $entry) {
            if (preg_match('/^(\d+):(\d+)(?:-\d+)?$/D', $entry, $matches) && (int) $matches[1] === $extraId) {
                $quantity += (int) $matches[2];
            }
        }
        return $quantity;
    }
}
