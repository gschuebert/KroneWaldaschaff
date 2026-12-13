<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || !defined('ABSPATH') || !Krone_Accounting_Profile::cliTest()
    || Krone_Accounting_Profile::name() !== 'krone' || defined('KRONE_ACCOUNTING_FIXED_OPTIONS')
    || class_exists('Krone_Breakfast_Adapter')) {
    throw new RuntimeException('Isolierte Krone-CLI ohne Breakfast Manager und ohne Optionsfreigaben erforderlich.');
} else {
    final class Krone_Breakfast_Adapter {
        public function getBreakfastDetails(array $row): array {
            return ['status'=>'resolved','included'=>true,'included_people'=>2,'source'=>'synthetic_test'];
        }
    }
}
function a3(bool $ok, string $test): void {
    if (!$ok) throw new RuntimeException($test);
    echo "OK $test\n";
}
function a3blocked(callable $work, string $reason): void {
    try { $work(); } catch (DomainException $e) {
        a3(stripos($e->getMessage(), $reason) !== false, $e->getMessage());
        return;
    }
    throw new RuntimeException('Fehlende Sperre ' . $reason);
}
global $wpdb;
$admin = (int) get_users(['role'=>'administrator','number'=>1,'fields'=>'ID'])[0];
wp_set_current_user($admin);
Krone_Accounting_Profile::check('invoice');
ob_start(); // VBO starts its local session on the first native dispatcher call.
$dispatcher = VBOFactory::getPlatform()->getDispatcher();
$base = $wpdb->prefix . 'vikbooking_';
$orders = $base . 'orders';
$rooms = $base . 'ordersrooms';
$opts = $base . 'optionals';
$history = $base . 'orderhistory';
$roomId = (int) $wpdb->get_var("SELECT MIN(id) FROM {$base}rooms");
$template = $wpdb->get_row("SELECT * FROM {$opts} WHERE id=1", ARRAY_A);
foreach ([1,2] as $breakfastId) {
    a3blocked(fn() => Krone_Native_Services::read(['id'=>0], [
        ['id'=>1,'idroom'=>$roomId,'optionals'=>$breakfastId . ':1;'],
    ]), 'Frühstück');
}
$store = new Krone_Invoice_Store();
$issuer = new Krone_Invoice_Issuer($store);
$generator = new Krone_Invoice_Generator($store);
$integrity = new Krone_Invoice_Integrity($store);
$bid = random_int(810000000, 899999999);
if (!$template || !$roomId || $store->findByBooking($bid)) throw new RuntimeException('Fixture fehlt oder ID belegt.');
foreach ([$opts, $rooms, $orders, $history] as $t) {
    $ddl = $wpdb->get_row("SHOW CREATE TABLE {$t}", ARRAY_N)[1];
    if (strpos($ddl, 'CREATE TABLE ') !== 0 || $wpdb->query('CREATE TEMPORARY TABLE ' . substr($ddl, 13)) === false) {
        throw new RuntimeException('Keine temporäre Tabelle: ' . $wpdb->last_error);
    }
}
define('KRONE_ACCOUNTING_FIXED_OPTIONS', [31=>'TST Garage',32=>'TST Paket',33=>'TST Festpreis']);
foreach ([1=>['Frühstück Speisen','7.00',2],31=>['TST Garage','11.90',1],32=>['TST Paket','10.70',2],33=>['TST Festpreis','12.00',1]] as $id=>$item) {
    $data = array_replace($template, ['id'=>$id,'name'=>$item[0],'cost'=>$item[1],'idiva'=>$item[2],'perday'=>0,'perperson'=>0]);
    if (!$wpdb->insert($opts, $data)) throw new RuntimeException($wpdb->last_error);
}
add_filter('pre_option_krone_accounting_rules', static function () {
    return ['test_mode'=>true,'versions'=>[['version'=>'TST-A3','valid_from'=>'2025-01-01','currency'=>'EUR','room_rate'=>700,
        'components'=>[['name'=>'Speisen','unit_cents'=>700,'rate'=>700],['name'=>'Getränke','unit_cents'=>300,'rate'=>1900]]]]];
});
add_filter('pre_option_' . Krone_Invoice_Generator::OPTION, static function () use ($admin) {
    return ['trigger'=>'checkout','timezone'=>'Europe/Berlin','start_date'=>'2025-01-01','batch_limit'=>1,'statuses'=>['confirmed'],
        'payments'=>['unpaid'],'channels'=>['synthetic_test'],'policy_approved'=>true,'policy_approved_by'=>$admin,
        'policy_approved_at'=>'2026-01-01 00:00:00','queue_handoff'=>'disabled'];
});
$keys = [];
$record = static function (string $selection, string $total, int $nights=1, int $count=1, string $extra='') use (
    $wpdb,$bid,$orders,$rooms,$history,$roomId,$dispatcher,&$keys
) {
    $wpdb->delete($rooms, ['idorder'=>$bid]);
    $wpdb->delete($orders, ['id'=>$bid]);
    if (!$wpdb->insert($orders, ['id'=>$bid,'channel'=>'synthetic-local-test','status'=>'confirmed','totpaid'=>'0.00','refund'=>'0.00',
        'total'=>$total,'chcurrency'=>'EUR','checkin'=>strtotime('2025-10-10 noon'),'checkout'=>strtotime("2025-10-10 noon +$nights days"),
        'days'=>$nights,'roomsnum'=>$count,'custdata'=>wp_json_encode(['custname'=>'TST A3','address'=>'Testweg 1'])])) throw new RuntimeException($wpdb->last_error);
    for ($i=1; $i<=$count; ++$i) {
        if (!$wpdb->insert($rooms, ['id'=>$i,'idorder'=>$bid,'idroom'=>$roomId,'adults'=>2,'children'=>0,'idtar'=>1,
            'room_cost'=>$nights === 1 ? '90.00' : '270.00','optionals'=>$i === 1 ? $selection : '32:1;','extracosts'=>$extra])) {
            throw new RuntimeException($wpdb->last_error);
        }
    }
    $event = (object) ['idorder'=>$bid,'type'=>$keys ? 'MB' : 'NB','dt'=>gmdate('Y-m-d H:i:s'),'total'=>$total,'totpaid'=>0];
    $dispatcher->filter('onBeforeSaveBookingHistoryVikBooking', [$event,null]);
    if (!$wpdb->insert($history, (array) $event)) throw new RuntimeException($wpdb->last_error);
    $event->id = $wpdb->insert_id;
    $keys[] = 'krone_vbo_services_' . $bid . '_' . $event->id;
    $dispatcher->trigger('onAfterSaveBookingHistoryVikBooking', [$event,null]);
};
$read = static fn() => (new Krone_Accounting_Booking_Draft())->read($bid, new Krone_Accounting_Rules());
try {
    $record('', '90.00');
    $plain = $read();
    a3(array_column($plain['positions'],'gross') === [7000,1400,600] && $plain['totals']['gross'] === 9000, '1 Frühstück unverändert');
    $old = $generator->preview(0, true);
    $record('31:1;', '101.90');
    a3blocked(fn() => $generator->execute($old, $old['preview_hash'], true, $admin), 'Vorschau');
    a3blocked(fn() => $issuer->issueDraft($plain), 'Vorschau');
    $one = $read();
    a3($one['totals']['gross'] === 10190 && $one['positions'][3]['net'] === 1000 && $one['positions'][3]['tax'] === 190, '2 Festpreis 19 %');
    $record('32:1;', '100.70');
    $two = $read();
    a3($two['totals']['gross'] === 10070 && $two['positions'][3]['net'] === 1000 && $two['positions'][3]['tax'] === 70, '3 Festpreis 7 %');
    $record('31:1;32:1;', '112.60');
    $both = $read();
    require_once dirname(__DIR__) . '/includes/class-accounting-admin.php';
    $render = new ReflectionMethod(Krone_Accounting_Admin::class, 'renderDraft');
    $render->setAccessible(true);
    ob_start();
    $render->invoke(new Krone_Accounting_Admin(new Krone_Accounting_Rules()), $both + ['test_mode'=>true]);
    $html = ob_get_clean();
    a3(substr_count($html, 'TST Garage') === 1 && substr_count($html, 'TST Paket') === 1
        && strpos($html, '112,60') !== false && strpos($html, 'Steuerübersicht') !== false, 'Admin-Vorschau');
    a3(count($both['positions']) === 5 && $both['totals']['gross'] === 11260
        && $both['totals']['rates'][700]['gross'] === 9470 && $both['totals']['rates'][1900]['gross'] === 1790, '4 Steuergruppen');
    $record('33:1;', '282.00', 3);
    a3($read()['totals']['gross'] === 28200 && $read()['positions'][3]['gross'] === 1200, '5 Festpreis einmal bei drei Nächten');
    $wpdb->update($rooms, ['room_cost'=>'200.00'], ['id'=>1]);
    $wpdb->update($orders, ['total'=>'212.00'], ['id'=>$bid]);
    $change = (object) ['idorder'=>$bid,'type'=>'MB','dt'=>gmdate('Y-m-d H:i:s'),'total'=>'212.00','totpaid'=>0];
    $dispatcher->filter('onBeforeSaveBookingHistoryVikBooking', [$change,null]);
    if (!$wpdb->insert($history, (array) $change)) throw new RuntimeException($wpdb->last_error);
    $change->id = $wpdb->insert_id;
    $keys[] = 'krone_vbo_services_' . $bid . '_' . $change->id;
    $dispatcher->trigger('onAfterSaveBookingHistoryVikBooking', [$change,null]);
    a3($read()['totals']['gross'] === 21200, 'T04 Festpreis 12 plus Zimmer 200');
    $record('31:1;', '202.60', 1, 2);
    $multi = $read();
    a3($multi['totals']['gross'] === 20260 && $multi['positions'][7]['room_id'] === '2', 'Zimmerzeilen getrennt');
    $record('', '90.00');
    a3blocked(fn() => $issuer->issueDraft($multi), 'Vorschau');
    $record('31:1;', '101.90');
    $old = $read();
    $wpdb->update($rooms, ['optionals'=>'31:2;'], ['id'=>1]);
    a3blocked(fn() => $issuer->issueDraft($old), 'Mengenendpreis');
    foreach (['31:2;'=>'Mengenendpreis','31:1;31:1;'=>'doppelt','1:1;'=>'Frühstück','999:1;'=>'Unbekannte','31:0;'=>'Optionsmenge'] as $s=>$why) {
        $wpdb->update($rooms, ['optionals'=>$s], ['id'=>1]);
        a3blocked($read, $why);
    }
    $wpdb->update($rooms, ['optionals'=>'31:1;', 'extracosts'=>'[{"cost":12}]'], ['id'=>1]);
    a3blocked($read, 'Freie Zusatzkosten');
    $wpdb->update($rooms, ['extracosts'=>''], ['id'=>1]);
    foreach (['perday','perperson','pcentroom','hmany','maxprice'] as $field) {
        $wpdb->update($opts, [$field=>1], ['id'=>31]);
        a3blocked($read, 'Preisvariante');
        $wpdb->update($opts, [$field=>0], ['id'=>31]);
    }
    foreach ([0,9999,2] as $tax) {
        $wpdb->update($opts, ['idiva'=>$tax], ['id'=>31]);
        a3blocked($read, $tax === 2 ? 'geändert' : 'Steuer-ID');
    }
    $wpdb->update($opts, ['idiva'=>1,'cost'=>'12.00'], ['id'=>31]);
    a3blocked($read, 'geändert');
    $wpdb->update($opts, ['cost'=>'11.90'], ['id'=>31]);
    add_filter('vikbooking_calculate_booking_option_fee_cost', '__return_zero');
    a3blocked($read, 'Preisfilter');
    remove_filter('vikbooking_calculate_booking_option_fee_cost', '__return_zero');
    $wpdb->update($orders, ['total'=>'101.89'], ['id'=>$bid]);
    a3blocked($read, 'Leistungswert');
    $wpdb->update($orders, ['total'=>'91.90','refund'=>'10.00'], ['id'=>$bid]);
    a3blocked($read, 'Erstattung');
    $wpdb->update($orders, ['total'=>'101.90','refund'=>'0.00'], ['id'=>$bid]);
    $wpdb->update($orders, ['totpaid'=>'101.90'], ['id'=>$bid]);
    a3($read()['positions'] === $old['positions'], 'Zahlung verändert Leistungen nicht');
    $wpdb->update($orders, ['totpaid'=>'0.00'], ['id'=>$bid]);
    $wpdb->update($rooms, ['room_cost'=>'89.99'], ['id'=>1]);
    a3blocked($read, 'Gesamtbetrag');
    $wpdb->update($rooms, ['room_cost'=>'90.00'], ['id'=>1]);
    $key = end($keys);
    $missing = static fn() => [];
    add_filter('pre_option_' . $key, $missing);
    a3blocked($read, 'Nachweis');
    remove_filter('pre_option_' . $key, $missing);
    Krone_Payment_Review::review($bid, ['hash'=>$read()['payment_review']['hash'], 'method'=>'open',
        'verified'=>'1', 'reference'=>'TST-A3-ZERO', 'currency'=>'EUR']);
    $preview = $generator->preview(0,true);
    a3($preview['eligible_count'] === 1, 'Generator ' . $preview['items'][0]['reason']);
    $out = $generator->execute($preview, $preview['preview_hash'], true, $admin);
    a3($out['counts']['issued'] === 1, 'Ausstellung ' . $out['results'][0]['reason']);
    $doc = $store->findIssuedByBooking($bid);
    a3(json_decode($doc['customer_snapshot'],true)['address']==='Testweg 1','Anschrift ohne JSON-Rohdaten');
    $saved = json_decode($doc['draft_snapshot'], true);
    $rows = $store->positions((int) $doc['id']);
    $pdf = file_get_contents($integrity->archiveRoot() . '/' . $doc['pdf_relative_path']);
    preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $streams);
    $text = '';
    foreach ($streams[1] as $stream) $text .= @gzuncompress($stream) ?: $stream;
    a3(strpos($text, 'TST Garage') !== false && strpos($text, '101,90') !== false, 'PDF-Leistung und Gesamtbetrag');
    a3($saved['positions'][3]['option_id'] === 31 && (int) $rows[3]['tax_id'] === 1
        && (int) $rows[3]['gross_cents'] === 1190 && $integrity->check($doc)['result'] === 'ok', 'Archivposition, Steuer-ID, Snapshot und PDF');
    foreach (['','31:1;32:1;'] as $change) {
        $wpdb->update($rooms, ['optionals'=>$change], ['id'=>1]);
        a3blocked(fn() => $issuer->issueBooking($bid), 'Korrekturprüfung');
        a3($generator->preview(0,true)['items'][0]['outcome'] === 'blocked', 'Generator sperrt geänderte Buchung');
        a3($store->findIssuedByBooking($bid) === $doc && $integrity->check($doc)['result'] === 'ok', 'Original und PDF unverändert');
    }
} finally {
    foreach ($keys as $key) delete_option($key);
}
echo "T04 OK " . $doc['invoice_number'] . "\n";
ob_end_flush();
