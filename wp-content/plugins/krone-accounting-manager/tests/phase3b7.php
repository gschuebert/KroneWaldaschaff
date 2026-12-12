<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli' || !defined('ABSPATH') || wp_get_environment_type() !== 'local'
    || !defined('DISABLE_WP_CRON') || !DISABLE_WP_CRON
    || !defined('KRONE_ACCOUNTING_ISOLATED_TEST') || !KRONE_ACCOUNTING_ISOLATED_TEST) {
    throw new RuntimeException('Nur in isolierter lokaler WordPress-CLI ausführen.');
}
if (class_exists('Krone_Breakfast_Adapter')) {
    throw new RuntimeException('Für definierte synthetische Frühstücksdaten den Breakfast Manager im CLI-Prozess überspringen.');

} else {
final class Krone_Breakfast_Adapter
{
    public function getBreakfastDetails(array $row): array
    {
        $included = $row['meals'] === 'TST-MIXED';
        return ['included' => $included, 'included_people' => $included ? 1 : 0, 'status' => 'resolved'];
    }
}
}

function phase3b7Assert(bool $ok, string $test): void
{
    if (!$ok) throw new RuntimeException($test);
    echo "OK {$test}\n";
}

function phase3b7Block(callable $work, string $expected): void
{
    try {
        $work();
    } catch (DomainException $error) {
        phase3b7Assert(strpos($error->getMessage(), $expected) !== false, $expected);
        return;
    }
    throw new RuntimeException('Erwartete Sperre fehlt: ' . $expected);
}

global $wpdb;
$store = new Krone_Invoice_Store();
$issuer = new Krone_Invoice_Issuer($store);
$advance = new Krone_Invoice_Advance($store);
$admin = (int) (get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID'])[0] ?? 0);
wp_set_current_user($admin);
Krone_Invoice_Correction_Case::authorize();
$today = '2025-10-01';
$historicalRule = 700;
add_filter('wp_date', static function ($formatDate, $format, $timestamp) use (&$today) {
    return $format === 'Y-m-d' && abs(time() - $timestamp) < 120 ? $today : $formatDate;
}, 10, 3);
add_filter('pre_option_krone_accounting_rules', static function () use (&$historicalRule) {
    return ['test_mode' => true, 'versions' => [[
        'version' => 'TST-3B7-' . $historicalRule, 'valid_from' => '2025-01-01', 'currency' => 'EUR', 'room_rate' => $historicalRule,
        'components' => [['name' => 'Synthetische Speisen', 'unit_cents' => 1000, 'rate' => 700],
            ['name' => 'Synthetische Getränke', 'unit_cents' => 11900, 'rate' => 1900]],
    ]]];
});
$worker = getenv('KRONE_3B7_WORKER');
if ($worker !== false) {
    echo 'DOCUMENT ' . $issuer->issueAdvance(...json_decode($worker, true, 512, JSON_THROW_ON_ERROR))['id'] . PHP_EOL;
    return;
}

$store->ensureTables();
$orders = $wpdb->prefix . 'vikbooking_orders';
$rooms = $wpdb->prefix . 'vikbooking_ordersrooms';
$roomId = (int) $wpdb->get_var("SELECT MIN(id) FROM {$wpdb->prefix}vikbooking_rooms");
$fixtures = [];
$date = static function (string $day): int { return (new DateTimeImmutable($day . ' 12:00', wp_timezone()))->getTimestamp(); };
$make = static function (int $gross, bool $mixed = false, int $nights = 1) use ($wpdb, $orders, $rooms, $roomId, $date, &$fixtures, &$today): int {
    $today = '2025-10-01';
    $booking = random_int(741000000, 749999999);
    $fixtures[] = $booking;
    $ok = $wpdb->insert($orders, [
        'id' => $booking, 'status' => 'confirmed', 'channel' => 'synthetic-local-test', 'totpaid' => '0.00',
        'chcurrency' => 'EUR', 'refund' => '0.00', 'total' => number_format($gross / 100, 2, '.', ''),
        'checkin' => $date('2025-10-10'), 'checkout' => $date('2025-10-' . (10 + $nights)), 'days' => $nights, 'roomsnum' => 1,
        'custdata' => wp_json_encode(['custname' => 'Synthetische Anzahlung', 'custaddress' => 'Testweg 1']),
    ]);
    if (!$ok || !$wpdb->insert($rooms, [
        'idorder' => $booking, 'idroom' => $roomId, 'adults' => 1, 'children' => 0, 'idtar' => 1,
        'meals' => $mixed ? 'TST-MIXED' : '', 'room_cost' => number_format($gross / 100, 2, '.', ''),
    ])) throw new RuntimeException('Fixture fehlt: ' . $wpdb->last_error);
    return $booking;
};
$fixed = static function (string $ref, string $amount): array {
    return ['rate_id' => $ref, 'mode' => 'fixed', 'cents' => $amount];
};
$issue = static function (int $booking, array $request, string $kind = 'deposit') use ($issuer): array {
    $preview = $issuer->previewAdvance($booking, $kind, $request);
    return $issuer->issueAdvance($booking, $kind, $request, $preview['hash']);
};
$pay = static function (int $booking, int $cents, int $target, string $day = '2025-10-03', ?int $rate = null)
    use ($issuer, $wpdb, $orders, &$today): array {
    $today = max($today, $day);
    $reference = 'TST-3B7-' . strtoupper(bin2hex(random_bytes(6)));
    $input = ['reference' => $reference, 'amount' => (string) $cents, 'paid_on' => $day, 'target' => (string) $target];
    if ($rate !== null) $input['tax_rate'] = (string) $rate;
    $result = $issuer->advancePayment($booking, $input);
    $prior = (float) $wpdb->get_var($wpdb->prepare("SELECT totpaid FROM {$orders} WHERE id = %d", $booking));
    $wpdb->update($orders, ['totpaid' => number_format($prior + $cents / 100, 2, '.', '')], ['id' => $booking]);
    return $result + ['input' => $input];
};
$assertAmounts = static function (array $doc, array $expected, string $label): void {
    phase3b7Assert(array_map('intval', [$doc['net_cents'], $doc['tax_cents'], $doc['original_gross_cents']]) === $expected, $label);
};
$final = ['performed' => '1'];

try {
    $b1 = $make(32100);
    $request = $fixed('A1', '10700');
    $preview = $issuer->previewAdvance($b1, 'deposit', $request);
    $cli = getenv('KRONE_3B7_WPCLI');
    if (!$cli || !is_file($cli)) throw new RuntimeException('KRONE_3B7_WPCLI fehlt.');
    $env = getenv();
    $env['KRONE_3B7_WORKER'] = json_encode([$b1, 'deposit', $request, $preview['hash']], JSON_THROW_ON_ERROR);
    $workers = [];
    try {
        for ($i = 0; $i < 8; $i++) {
            $process = proc_open([PHP_BINARY, $cli, 'eval', 'require ' . var_export(__FILE__, true) . ';'],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, ABSPATH, $env);
            if (!is_resource($process)) throw new RuntimeException('Workerstart fehlgeschlagen.');
            fclose($pipes[0]);
            $workers[] = [$process, $pipes[1], $pipes[2]];
        }
        $ids = [];
        foreach ($workers as [$process, $out, $err]) {
            $stdout = stream_get_contents($out);
            $stderr = stream_get_contents($err);
            fclose($out);
            fclose($err);
            if (proc_close($process) !== 0 || !preg_match('/DOCUMENT (\d+)/', $stdout, $match)) {
                throw new RuntimeException($stdout . $stderr);
            }
            $ids[] = (int) $match[1];
        }
        phase3b7Assert(count($ids) === 8 && count(array_unique($ids)) === 1, 'Acht parallele Ausstellungsanforderungen erzeugen dieselbe Anzahlung');
    } finally {
        foreach ($workers as [$process, $out, $err]) {
            if (is_resource($out)) fclose($out);
            if (is_resource($err)) fclose($err);
            if (is_resource($process)) proc_close($process);
        }
    }
    $a1 = $store->byId($ids[0]);
    $die = static function () {
        return static function ($message, $title, $args) {
            throw new RuntimeException(wp_strip_all_tags($message), (int) $args['response']);
        };
    };
    add_filter('wp_die_handler', $die);
    foreach (['deposit', 'final', 'payment', 'issue', 'cancel', 'resume'] as $action) {
        foreach ([0, $admin] as $user) {
            wp_set_current_user($user);
            $response = 0;
            try {
                (new Krone_Invoice_Advance_Admin($store))->handle($b1, ['krone_advance_action' => $action, '_wpnonce' => 'bad']);
            } catch (RuntimeException $error) {
                $response = $error->getCode();
            }
            phase3b7Assert($response === 403, $action . ($user ? ' falscher Nonce' : ' fehlende Berechtigung'));
        }
    }
    remove_filter('wp_die_handler', $die);
    wp_set_current_user($admin);
    $controller = new Krone_Invoice_Advance_Admin($store);
    phase3b7Block(static function () use ($controller, $b1) {
        $controller->handle($b1, ['krone_advance_action' => 'deposit', '_wpnonce' => wp_create_nonce('krone_advance_deposit'),
            'rate_id' => 'FEHLERVORSCHAU', 'mode' => 'fixed', 'cents' => '999999']);
    }, 'überschreitet');
    ob_start();
    $controller->render($b1);
    $html = ob_get_clean();
    phase3b7Assert(strpos($html, 'value="FEHLERVORSCHAU"') !== false && strpos($html, 'value="999999"') !== false
        && strpos($html, 'name="preview_hash"') === false, 'Validierungsfehler erhält Eingaben ohne Ausstellungsfreigabe');
    $assertAmounts($a1, [10000, 700, 10700], 'Fall 1 Festbetrag');
    $b2 = $make(42800);
    $a2 = $issue($b2, ['rate_id' => 'A1', 'mode' => 'percent', 'basis' => '2500']);
    $assertAmounts($a2, [10000, 700, 10700], 'Fall 2 Prozent');
    $b3 = $make(42800);
    $first = $issue($b3, $fixed('A1', '10700'));
    $second = $issue($b3, $fixed('A2', '21400'));
    $p = $pay($b3, 10700, (int) $first['id']);
    $pay($b3, 10700, (int) $second['id']);
    phase3b7Block(static function () use ($issuer, $b3, $p) { $issuer->advancePayment($b3, $p['input']); }, 'bereits erfasst');
    phase3b7Block(static function () use ($issuer, $b3, $p, $second) {
        $issuer->advancePayment($b3, ['payment' => (string) $p['payment_id'], 'target' => (string) $second['id']]);
    }, 'überschreitet');
    $partial = $advance->source($b3);
    phase3b7Assert(count($advance->active($partial['revisions'])) === 2, 'Fall 3 mehrere Anzahlungen und Fälle 5/6 teilweise bzw. vollständig bezahlt');
    phase3b7Block(static function () use ($issuer, $b3, $fixed) { $issuer->previewAdvance($b3, 'deposit', $fixed('A3', '10701')); }, 'überschreitet');
    $cancel = $advance->blockedCancellation($b3);
    phase3b7Assert($cancel['paid'] === 21400 && count($cancel['documents']) === 2, 'Fall 11 reine Stornoprüfung');
    phase3b7Block(static function () use ($issuer, $b3) { $issuer->issueAdvance($b3, 'cancellation', [], ''); }, 'Buchung und zentraler');

    // The local model calculates cumulative tax per rate, preserving the last-cent adjustment.
    $roundingDoc = [
        'id' => 999, 'invoice_number' => 'TST-ANZ-ROUNDING',
        'tax_snapshot' => '{"1900":{"net":840,"tax":160,"gross":1000}}',
    ];
    $events = $revisions = [];
    foreach ([333, 333, 334] as $i => $value) {
        $events[$i + 1] = ['id' => $i + 1, 'amount_cents' => $value, 'paid_on' => '2025-10-03', 'reference' => 'TST-ROUND-' . $i];
        $revisions[] = ['id' => $i + 1, 'payment_id' => $i + 1, 'target_id' => 999, 'rate' => 1900, 'amount_cents' => $value];
    }
    $round = $advance->finalAmounts([$roundingDoc], ['rates' => [1900 => ['net' => 840, 'tax' => 160, 'gross' => 1000]]],
        ['booking' => ['totpaid' => '10.00'], 'payments' => $events, 'revisions' => $revisions], '2025-10-11');
    phase3b7Assert(array_column(array_column($round['deductions'], 'amounts'), 'tax') === [53, 53, 54] && $round['due'] === 0,
        'Kumulative Rundung 0,53 + 0,53 + 0,54');

    $cases = [
        [21400, [10700], [], 0, 21400, 0, 'Fall 4 unbezahlt'],
        [32100, [10700], [10700], 5350, 16050, 0, 'Fall 7 Restforderung'],
        [21400, [10700, 10700], [10700, 10700], 0, 0, 0, 'Fall 8 Nullsaldo'],
        [16050, [10700], [10700], 10700, 0, 5350, 'Fall 9 Überzahlung'],
        [32100, [10700], [10700], 0, 32100, 0, 'Fall 10 Verlängerung'],
        [33300, [16650], [16650], 0, 16650, 0, 'Fall 12 gemischte Steuersätze'],
    ];
    foreach ($cases as $index => [$gross, $amounts, $payments, $other, $due, $excess, $label]) {
        $mixed = $index === 5;
        $bid = $make($gross, $mixed, $index === 4 ? 3 : 1);
        $deposits = [];
        foreach ($amounts as $i => $amount) {
            $request = $mixed ? ['rate_id' => 'A1', 'mode' => 'percent', 'basis' => '5000'] : $fixed('A' . ($i + 1), (string) $amount);
            $deposits[] = $issue($bid, $request);
        }
        foreach ($payments as $i => $amount) {
            $target = (int) $deposits[$i]['id'];
            if ($mixed) {
                $pay($bid, 10700, $target, '2025-10-03', 700);
                $pay($bid, 5950, $target, '2025-10-03', 1900);
            } else {
                $pay($bid, $amount, $target);
            }
        }
        if ($other) $pay($bid, $other, 0, '2025-10-12');
        $today = '2025-10-15';
        $request = $final;
        if ($index === 4) {
            $wpdb->update($orders, ['checkout' => $date('2025-10-14'), 'days' => 4, 'total' => '428.00'], ['id' => $bid]);
            $wpdb->update($rooms, ['room_cost' => '428.00'], ['idorder' => $bid]);
            $request += ['extension' => '1', 'evidence' => 'TST-NACHT'];
        }
        if ($mixed) {
            $historicalRule = 1900;
            phase3b7Block(static function () use ($issuer, $bid, $request) { $issuer->previewAdvance($bid, 'final', $request); }, 'Steuergruppen');
            $historicalRule = 700;
        }
        $preview = $issuer->previewAdvance($bid, 'final', $request);
        phase3b7Block(static function () use ($issuer, $bid, $request) { $issuer->issueAdvance($bid, 'final', $request, str_repeat('0', 64)); }, 'veraltet');
        $checkpoint = ['reserved', 'pdf_ready', 'before_commit'][$index] ?? null;
        if ($checkpoint) {
            $failure = static function (string $point) use ($checkpoint) {
                if ($point === $checkpoint) throw new RuntimeException('synthetic-' . $point);
            };
            add_action('krone_advance_checkpoint', $failure);
            try {
                $issuer->issueAdvance($bid, 'final', $request, $preview['hash']);
                throw new LogicException('Fehlerinjektion blieb ohne Wirkung.');
            } catch (RuntimeException $error) {
                phase3b7Assert($error->getMessage() === 'synthetic-' . $checkpoint, 'Fehler ' . $checkpoint);
            } finally {
                remove_action('krone_advance_checkpoint', $failure);
            }
            $pending = array_slice($store->advanceDocuments($bid), -1)[0];
            phase3b7Assert($pending['status'] !== 'issued' && $store->correctionBlockReason($bid) === 'Schlussrechnung reserviert', 'Reservierung sperrt Generator');
            if ($checkpoint === 'before_commit') {
                $wpdb->update($orders, ['totpaid' => '999.00'], ['id' => $bid]);
                try {
                    phase3b7Block(static function () use ($issuer, $pending) { $issuer->retry((int) $pending['id']); }, 'haben sich geändert');
                } finally {
                    $wpdb->update($orders, ['totpaid' => '214.00'], ['id' => $bid]);
                }
            }
            $f = $issuer->retry((int) $pending['id'])['document'];
            phase3b7Assert($f['invoice_number'] === $pending['invoice_number']
                && (!$pending['pdf_sha256'] || $pending['pdf_sha256'] === $f['pdf_sha256']), 'Wiederanlauf Nummer und PDF');
        } else {
            $f = $issuer->issueAdvance($bid, 'final', $request, $preview['hash']);
        }
        $snapshot = $advance->snapshot($f);
        phase3b7Assert($snapshot['due'] === $due && $snapshot['excess'] === $excess
            && $snapshot['residual']['gross'] === (int) $f['original_gross_cents'] - array_sum(array_map(static function (array $row): int {
                return $row['amounts']['gross'];
            }, $snapshot['deductions'])), $label);
        phase3b7Assert($issuer->issueAdvance($bid, 'final', $request, $preview['hash'])['id'] === $f['id'], 'Idempotente Schlussrechnung');
        phase3b7Block(static function () use ($issuer, $bid, $request) {
            $issuer->previewAdvance($bid, 'final', $request);
        }, 'Schlussrechnung sperrt');
        phase3b7Block(static function () use ($issuer, $bid) { $issuer->issueBooking($bid); }, 'Schlussrechnung');
        foreach ($deposits as $doc) {
            $integrity = new Krone_Invoice_Integrity($store);
            phase3b7Assert($store->byId((int) $doc['id']) === $doc && $integrity->check($doc)['result'] === 'ok', 'Original und PDF unverändert');
        }
        $totals = (new Krone_Invoice_Archive())->page((new Krone_Invoice_Archive())->filters(['q' => (string) $bid]))['totals'][0];
        phase3b7Assert((int) $totals['gross'] === (int) $f['original_gross_cents'] && (int) $totals['advance_due'] === $due
            && (int) $totals['advance_paid'] === $snapshot['paid'], 'Archiv ohne Doppelansatz');
    }

    $root = (new Krone_Invoice_Integrity($store))->archiveRoot();
    $download = new Krone_Invoice_Download($store, new Krone_Invoice_Integrity($store));
    $zipPath = $download->buildZip([(string) $deposits[0]['id'], (string) $f['id']], 'test');
    $zip = new ZipArchive();
    try {
        phase3b7Assert($zip->open($zipPath) === true && $zip->numFiles === 2
            && hash('sha256', $zip->getFromIndex(1)) === $f['pdf_sha256'], 'ZIP mit Schlussrechnung');
        $zip->close();
    } finally {
        unlink($zipPath);
    }
    $mailer = new Krone_Invoice_Mailer($store);
    $mail = $mailer->requestSend((int) $f['id'], 'phase3b7@example.test', 'de', wp_generate_uuid4(), $admin);
    phase3b7Assert($mail['status'] === 'accepted_by_mailer' && hash_file('sha256', $root . '/' . $f['pdf_relative_path']) === $f['pdf_sha256'],
        'Separat bestätigter Mailpit-Versand');
} finally {
    foreach ($fixtures as $booking) {
        $wpdb->delete($rooms, ['idorder' => $booking]);
        $wpdb->delete($orders, ['id' => $booking, 'channel' => 'synthetic-local-test']);
    }
}
