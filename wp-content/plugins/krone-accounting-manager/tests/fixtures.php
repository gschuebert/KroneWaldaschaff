<?php

declare(strict_types=1);

function accountingFixtures(): array
{
    $cases = [
        [1, 'Direkt, eine Person', [7000], [1], 1, [true], 7000, 0, 0, 0, [6000, 700, 300], [7000, 6514, 486]],
        [2, 'Direkt, zwei Personen', [11000], [2], 1, [true], 11000, 0, 0, 0, [9000, 1400, 600], [11000, 10224, 776]],
        [3, 'Zwei Nächte', [22000], [2], 2, [true], 22000, 0, 0, 0, [18000, 2800, 1200], [22000, 20447, 1553]],
        [4, 'Zwei Zimmer, gemischt', [7000, 9000], [1, 2], 1, [true, false], 16000, 0, 0, 0, [6000, 700, 300, 9000], [16000, 14925, 1075]],
        [5, 'Ohne inkludiertes Frühstück', [7000], [1], 1, [false], 7000, 0, 0, 0, [7000], [7000, 6542, 458]],
        [6, 'Booking.com simuliert', [7000], [1], 1, [true], 7000, 0, 0, 0, [6000, 700, 300], [7000, 6514, 486]],
        [7, 'Mit zusätzlicher Leistung', [7000], [1], 1, [true], 8200, 0, 0, 0, [6000, 700, 300, 1200], [8200, 7523, 677]],
        [8, 'Gutschein 7 EUR', [7000], [1], 1, [true], 6300, 0, 700, 0, [6000, 700, 300], [6300, 5863, 437]],
        [9, '20 EUR Anzahlung und 50 EUR Rest', [7000], [1], 1, [true], 7000, 2000, 0, 0, [6000, 700, 300], [7000, 6514, 486]],
        [10, '10 EUR Teilerstattung', [7000], [1], 1, [true], 7000, 7000, 0, 1000, [6000, 700, 300], [6000, 5583, 417]],
        [11, 'Änderung nach simulierter Ausgabe', [14000], [1], 2, [true], 14000, 0, 0, 0, [12000, 1400, 600], [14000, 13027, 973]],
        [12, 'Wiederholung', [7000], [1], 1, [true], 7000, 0, 0, 0, [6000, 700, 300], [7000, 6514, 486]],
    ];

    $result = [];
    foreach ($cases as [$id, $name, $prices, $adults, $days, $included, $total, $paid, $coupon, $refund, $positions, $expected]) {
        $booking = [
            'id' => $id,
            'days' => $days,
            'roomsnum' => count($prices),
            'checkin' => 1796900000,
            'checkout' => 1796900000 + $days * 86400,
            'status' => 'confirmed',
            'currencyname' => 'EUR',
            'custdata' => '',
            'split_stay' => 0,
            'total' => sprintf('%.2f', $total / 100),
            'totpaid' => sprintf('%.2f', $paid / 100),
            'tot_taxes' => sprintf('%.2f', round($total * 7 / 107) / 100),
            'coupon' => $coupon ? '1;7.00;TEST' : '',
            'refund' => sprintf('%.2f', $refund / 100),
        ];
        if ($id === 6) {
            $booking += ['idorderota' => 'SYNTHETIC-OTA-6', 'channel' => 'booking.com', 'chcurrency' => 'EUR'];
        }
        $fixture = [
            'fingerprint' => VikBookingEInvoicingKroneAccountingPrototype::fingerprint($booking),
            'components' => [
                ['name' => 'Frühstück Speisen', 'unit_cents' => 700, 'rate' => 700],
                ['name' => 'Frühstück Getränke', 'unit_cents' => 300, 'rate' => 1900],
            ],
            'tax_ids' => [700 => 71, 1900 => 92],
            'rooms' => [],
        ];
        $rooms = [];
        foreach ($prices as $i => $gross) {
            $extra = $id === 7 ? [['name' => 'Parkplatz', 'cost' => '12.00', 'idtax' => 92]] : [];
            $roomId = 100 * $id + $i;
            $meals = $id === 6 ? '["breakfast"]' : '';
            $rooms[] = [
                'id' => $roomId, 'idorder' => $id, 'idroom' => $i + 1,
                'idtar' => $id === 6 ? 0 : ($included[$i] ? 11 : 21),
                'room_name' => 'Testzimmer ' . ($i + 1), 'fromadult' => 1, 'toadult' => 3,
                'adults' => $adults[$i], 'children' => 0, 'meals' => $meals, 'optionals' => '',
                'extracosts' => $extra ? json_encode($extra) : '',
                'room_cost' => $id === 6 ? null : sprintf('%.2f', $gross / 100),
                'cust_cost' => $id === 6 ? sprintf('%.2f', $gross / 100) : null,
                'cust_idiva' => $id === 6 ? 71 : null,
            ];
            $fixture['rooms'][$roomId] = [
                'gross' => $gross, 'rate' => 700, 'adults' => $adults[$i], 'room_type' => $i + 1,
                'tariff' => $rooms[$i]['idtar'], 'extras' => $extra,
            ];
        }
        $result[$id] = compact('name', 'booking', 'rooms', 'fixture', 'positions', 'expected', 'total', 'paid', 'coupon', 'refund');
    }

    return $result;
}
