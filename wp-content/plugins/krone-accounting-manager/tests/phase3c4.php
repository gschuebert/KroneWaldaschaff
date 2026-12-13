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
function a4(bool $ok, string $test): void {
    if (!$ok) throw new RuntimeException($test);
    echo "OK $test\n";
}
function a4blocked(callable $work, string $reason): void {
    try { $work(); } catch (DomainException $e) {
        a4($reason === '' || stripos($e->getMessage(), $reason) !== false, $e->getMessage());
        return;
    }
    throw new RuntimeException('Fehlende Sperre ' . $reason);
}
global $wpdb,$orders,$rooms,$history,$roomId,$read,$issuer;
$admin = (int) get_users(['role'=>'administrator','number'=>1,'fields'=>'ID'])[0];
wp_set_current_user($admin);
Krone_Accounting_Profile::check('invoice');
ob_start(); // VBO starts its local session on the first native dispatcher call.
$dispatcher = VBOFactory::getPlatform()->getDispatcher();
$base = $wpdb->prefix . 'vikbooking_';
$orders = $base . 'orders';
$rooms = $base . 'ordersrooms';
$history = $base . 'orderhistory';
$roomId = (int) $wpdb->get_var("SELECT MIN(id) FROM {$base}rooms");
$store = new Krone_Invoice_Store();
$issuer = new Krone_Invoice_Issuer($store);
$generator = new Krone_Invoice_Generator($store);
foreach ([$rooms, $orders, $history] as $t) {
    $ddl = $wpdb->get_row("SHOW CREATE TABLE {$t}", ARRAY_N)[1];
    if ($wpdb->query('CREATE TEMPORARY TABLE ' . substr($ddl, 13)) === false) throw new RuntimeException($wpdb->last_error);
}
add_filter('pre_option_krone_accounting_rules', static function () {
    return ['test_mode'=>true,'versions'=>[['version'=>'TST-A4','valid_from'=>'2025-01-01','currency'=>'EUR','room_rate'=>700,
        'components'=>[['name'=>'Speisen','unit_cents'=>700,'rate'=>700],['name'=>'Getränke','unit_cents'=>300,'rate'=>1900]]]]];
});
add_filter('pre_option_' . Krone_Invoice_Generator::OPTION, static function () use ($admin) {
    return ['trigger'=>'checkout','timezone'=>'Europe/Berlin','start_date'=>'2025-01-01','batch_limit'=>50,'statuses'=>['confirmed'],
        'payments'=>['unpaid','paid'],'channels'=>['synthetic_test'],'policy_approved'=>true,'policy_approved_by'=>$admin,
        'policy_approved_at'=>'2026-01-01 00:00:00','queue_handoff'=>'disabled'];
});
$read = static fn($id) => (new Krone_Accounting_Booking_Draft())->read($id, new Krone_Accounting_Rules());
function fixture(string $amount, string $kind='', array $data=[], string $total='90.00', int $id=0): int {
    global $orders,$rooms,$history,$wpdb,$roomId;
    $id = $id ?: random_int(720000000,799999999);
    $insert = static function ($table, $row) use ($wpdb) {
        if (!$wpdb->insert($table, $row)) throw new RuntimeException($wpdb->last_error);
    };
    $insert($orders,['id'=>$id,'channel'=>'synthetic-local-test','status'=>'confirmed','totpaid'=>$amount,'refund'=>'0.00',
        'total'=>$total,'chcurrency'=>'EUR','checkin'=>strtotime('2025-10-10 noon'),'checkout'=>strtotime('2025-10-11 noon'),
        'days'=>1,'roomsnum'=>1,'custmail'=>'a4@example.test','custdata'=>wp_json_encode(['custname'=>'TST A4','address'=>'Testweg 1'])]);
    $insert($rooms,['id'=>$id,'idorder'=>$id,'idroom'=>$roomId,'adults'=>2,'children'=>0,'idtar'=>1,'room_cost'=>$total]);
    if ($kind) {
        if ($kind === 'PU') $data += ['amount_paid'=>$amount];
        if ($kind === 'P0') $data += ['driver'=>'stripe.php','payment_intent'=>'pi_TST'.$id,'amount_paid'=>$amount];
        $insert($history,['id'=>$id,'idorder'=>$id,'type'=>$kind,'dt'=>'2025-10-10 13:15:00','total'=>$total,
            'totpaid'=>$amount,'data'=>wp_json_encode($data)]);
    }
    return $id;
}
function proof(int $id, string $method, array $extra=[]): array {
    global $read;
    return Krone_Payment_Review::review($id, $extra + ['hash'=>$read($id)['payment_review']['hash'],
        'method'=>$method,'currency'=>'EUR','reference'=>($method==='stripe'?'ch_TST':'TST-').$id,
        'when'=>'2025-10-10T13:15','intent'=>'pi_TST'.$id,'account'=>'acct_TST','verified'=>'1']);
}
function blocked(int $id): void {
    global $issuer,$read;
    a4blocked(fn()=>$issuer->issueDraft($read($id)), 'Zahlungsprüfung');
}
if (defined('KRONE_A5_FIXTURES')) return;
$worker = (int) getenv('KRONE_A4_WORKER');
if ($worker) {
    fixture('200.00','P0',[],'200.00',$worker);
    proof($worker,'stripe');
    echo "worker OK\n";
    return;
}
$payments = $wpdb->prefix.'krone_invoice_test_payments';
$audit = $wpdb->prefix.'krone_invoice_audit';
$id = fixture('200.00','P0',[],'200.00');
blocked($id);
putenv('KRONE_A4_WORKER='.$id);
$workers = [];
for ($i=0;$i<2;$i++) {
    $proc = proc_open([PHP_BINARY,getenv('KRONE_3B7_WPCLI'),'eval-file','--use-include',__FILE__],
        [1=>['pipe','w'],2=>['pipe','w']],$pipes,ABSPATH);
    $workers[] = [$proc,$pipes];
}
putenv('KRONE_A4_WORKER');
foreach ($workers as [$proc,$pipes]) {
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    if (proc_close($proc) || strpos($out,'worker OK')===false) throw new RuntimeException($out.$err);
}
$d = proof($id,'stripe');
a4($d['payment_review']['approved'] && $d === proof($id,'stripe')
    && (int)$wpdb->get_var("SELECT COUNT(*) FROM $payments WHERE booking_id=$id")===1,'T05 parallel und wiederholt');
$other = fixture('90.00','P0');
$duplicate = fixture('90.00','P0',['payment_intent'=>'pi_TST'.$id]);
a4blocked(fn()=>proof($duplicate,'stripe',['intent'=>'pi_TST'.$id]),'Intent-Konflikt');
blocked(fixture('90.00','P0',['status'=>'succeeded','payment_status'=>'unpaid']));
blocked(fixture('90.00','P0',['amount_captured'=>8999]));
blocked(fixture('90.00','P0',['currency'=>'USD']));
blocked(fixture('90.00','P0',['captured'=>false]));
blocked(fixture('90.00','P0',['payment_intent'=>'seti_TST']));
blocked(fixture('0.00','RF'));
a4blocked(fn()=>proof($other,'stripe',['reference'=>'ch_TST'.$id]),'Referenz');
a4blocked(fn()=>proof($other,'stripe',['currency'=>'USD']),'Nachweis');
$missing = fixture('90.00','PU');
a4blocked(fn()=>proof($missing,'stripe'),'Buchungsbezug');
a4(proof($missing,'stripe',['report_booking'=>(string)$missing])['payment_review']['approved'],'Bericht ohne Browserrückkehr');
blocked(fixture('90.00'));
$id = fixture('0.00','',[],'200.00');
blocked($id);
a4blocked(fn()=>proof($id,'open',['reference'=>'']),'Nachweis');
a4(proof($id,'open')['payment_review']['due']===20000,'T06 Nullstand');
foreach (['requires_capture','setup','pending','failed','refunded'] as $status) {
    blocked(fixture('0.00','P0',['status'=>$status],'200.00'));
}
foreach (['50.00','210.00','199.99'] as $value) {
    $bid = fixture($value,'P0',[],'200.00');
    a4(proof($bid,'stripe')['payment_review']['confirmed']===Krone_Accounting_Rules::decimal($value),'T06 '.$value);
    blocked($bid);
}
$failed = fixture('0.00');
a4(!proof($failed,'failed')['payment_review']['confirmed'],'fehlgeschlagen');
blocked($failed);
a4(proof($failed,'open')['payment_review']['approved'],'erneute Prüfung');
foreach (['50.00','100.00'] as $value) {
    $bid = fixture($value,'P0');
    a4(!proof($bid,'stripe')['payment_review']['approved'],'Sonderfall '.$value);
    blocked($bid);
}
foreach (['bank','cash','terminal'] as $method) {
    $bid = fixture('90.00','PU');
    blocked($bid);
    a4blocked(fn()=>proof($bid,$method,['reference'=>'']),'Nachweis');
    $d = proof($bid,$method);
    a4($d === proof($bid,$method) && $d['payment_review']['due']===0,'T07 '.$method);
    a4blocked(fn()=>proof($bid,'stripe',['report_booking'=>(string)$bid]),'Referenz');
}
$wpdb->update($orders,['total'=>'90.01'],['id'=>$bid]);
a4blocked(fn()=>$issuer->issueDraft($d),'');
$wpdb->update($orders,['total'=>'90.00'],['id'=>$bid]);
$wpdb->update($rooms,['adults'=>3],['idorder'=>$bid]);
a4blocked(fn()=>$issuer->issueDraft($d),'');
$wpdb->update($orders,['refund'=>'1.00'],['id'=>$bid]);
a4(!$read($bid)['payment_review']['approved'],'Refund');
$cursor = random_int(800000000,809999990);
$paid = fixture('90.00','P0',[],'90.00',$cursor+1);
$open = fixture('0.00','',[],'90.00',$cursor+2);
$unchecked = fixture('0.00','',[],'90.00',$cursor+3);
wp_set_current_user(0);
a4blocked(fn()=>proof($paid,'stripe'),'');
wp_set_current_user($admin);
proof($paid,'stripe');
ob_start();
Krone_Payment_Review::form($read($paid));
$form = ob_get_clean();
a4(strpos($form, 'Vollständig bezahlt und geprüft') !== false && strpos($form, 'ch_TST'.$paid) !== false, 'Prüfmaske');
proof($open,'open');
$preview = $generator->preview($cursor,true);
a4($preview['eligible_count']===2, 'Generator gemischt '.wp_json_encode(array_column($preview['items'],'reason')));
$result = $generator->execute($preview,$preview['preview_hash'],true,$admin);
a4($result['counts']['issued']===2 && !$store->findByBooking($unchecked),'Ausstellung');
foreach ([$open=>0,$paid=>9000] as $bid=>$amount) {
    $doc = $store->findIssuedByBooking($bid);
    $p = json_decode($doc['draft_snapshot'],true)['payment_review'];
    a4((int)$doc['original_gross_cents']===9000 && $p['confirmed']===$amount && $p['due']===9000-$amount,$doc['invoice_number']);
}
a4((int)$wpdb->get_var("SELECT original_id FROM $payments WHERE booking_id=$paid")===(int)$doc['id'],'Zuordnung');
$mailer = new Krone_Invoice_Mailer($store,null,new class implements Krone_Invoice_Mail_Transport {
    public function send(array $message,string $pdfPath,string $expectedHash,int $expectedBytes): array {
        throw new RuntimeException('Transport erreicht');
    }
});
$token = wp_generate_uuid4();
$job = $mailer->queueOnly((int)$doc['id'],'a4@example.test','de',$token,$admin);
$wpdb->update($orders,['totpaid'=>'89.99'],['id'=>$paid]);
$dispatch = new ReflectionMethod($mailer,'dispatch');
$dispatch->setAccessible(true);
a4($dispatch->invoke($mailer,(int)$job['id'],$admin)['status']==='blocked','Veralteter Versand');
a4($store->byId((int)$doc['id'])['draft_snapshot']===$doc['draft_snapshot'],'Original unverändert');
$original = $store->findIssuedByBooking($open);
$wpdb->update($orders,['totpaid'=>'90.00'],['id'=>$open]);
$wpdb->insert($history,['idorder'=>$open,'type'=>'PU','total'=>'90.00','totpaid'=>'90.00','dt'=>'2025-10-10 13:15:00','data'=>'{"amount_paid":90}']);
a4(proof($open,'bank')['payment_review']['confirmed']===9000 && $original===$store->findIssuedByBooking($open),'Späterer Eingang ohne Belegänderung');
a4blocked(fn()=>Krone_Payment_Review::mail($original),'Belegstand');
$bid = fixture('0.00');
$review = proof($bid,'open')['payment_review'];
$note = json_decode($wpdb->get_var("SELECT event_message FROM $audit WHERE id=".(int)$review['review_id']),true);
$note['expires'] = time()-1;
$store->audit(null,$bid,'payment_review',wp_json_encode($note));
blocked($bid);
echo "T05 T06 T07 OK\n";
ob_end_flush();
