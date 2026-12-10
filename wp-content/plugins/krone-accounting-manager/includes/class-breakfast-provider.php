<?php

declare(strict_types=1);

defined('ABSPATH') || exit;

final class Krone_Accounting_Breakfast_Provider
{
    /**
     * Translate the invoice generator's two records into the shared
     * Breakfast Manager contract. Use its read-only mode.
     */
    public function resolve(array $booking, array $room, bool $requireResolved = true): array
    {
        if (!method_exists(Krone_Breakfast_Adapter::class, 'getBreakfastDetails')) {
            throw new DomainException('The shared Breakfast Manager recognition is unavailable.');
        }

        $row = $room;
        $row['order_id'] = (int) $booking['id'];
        $row['order_room_id'] = (int) $room['id'];
        foreach (['idorderota', 'channel', 'custdata', 'roomsnum', 'ota_type_data', 'checkin', 'checkout'] as $field) {
            $row[$field] = $booking[$field] ?? null;
        }

        $details = (new Krone_Breakfast_Adapter())->getBreakfastDetails($row);
        if ($requireResolved && (($details['status'] ?? '') !== 'resolved' || !is_bool($details['included'] ?? null))) {
            throw new DomainException('Shared breakfast recognition is inconclusive: ' . ($details['error'] ?? 'unknown'));
        }
        return $details;
    }
}
