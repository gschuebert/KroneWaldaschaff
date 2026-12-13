<?php
declare(strict_types=1);

use Krone_Production as Plan;
use Krone_Accounting_Profile as Profile;

if (!defined('ABSPATH') || !Profile::cliTest() || Profile::mode()!=='regression' || wp_get_environment_type()!=='local') {
    throw new RuntimeException('Nur isolierter lokaler Regressionstest.');
}
global $wpdb;
$admin=(int)get_users(['role'=>'administrator','number'=>1,'fields'=>'ID'])[0];
wp_set_current_user($admin);
Profile::check('settings');
function a6(bool $ok,string $label): void {
    if (!$ok) throw new RuntimeException($label);
    echo "OK $label\n";
}
function deny6(callable $fn,string $label): void {
    try { $fn(); } catch (DomainException $e) { a6(true,$label); return; }
    throw new RuntimeException('Sperre fehlt '.$label);
}
$store=new Krone_Invoice_Store();
$plan=array_replace(Plan::plan(),['year'=>'2027','start'=>'2027-01-01','trigger'=>'checkout',
    'invoice'=>'RE','invoice_start'=>41,'cancellation'=>'ST','cancellation_start'=>1,'replacement'=>'ER','replacement_start'=>1]);
$original=$wpdb->prefix;
$worker=getenv('KRONE_A6_WORKER');
if ($worker) {
    $prefix=getenv('KRONE_A6_PREFIX');
    if (!preg_match('/^kam_a6_[a-f0-9]{16}_$/D',$prefix) || $prefix===$original) throw new RuntimeException('Isolation fehlt.');
    define('KRONE_A6_TABLE_PREFIX',$prefix);
    $wpdb->prefix=$prefix;
    try {
        $number=$store->reservePlanned($plan,'invoice',2027,(int)$worker);
        echo 'A6NUMBER='.$number['number'].PHP_EOL;
    } finally { $wpdb->prefix=$original; }
    return;
}

$native=Plan::native();
$empty=array_replace($plan,['legal'=>'']);
deny6(fn()=>Plan::identity($empty,$native),'Firma fehlt');
$company=array_replace($plan,['legal'=>'TST GmbH','address'=>'Teststraße 1, 12345 Testort','hotel'=>'Testhotel',
    'phone'=>'000','email'=>'a6@example.test','tax'=>'TST-ID','terms'=>'Testziel','transfer'=>true,'bank'=>'']);
deny6(fn()=>Plan::identity($company,$native),'Bankangabe fehlt');
$company['bank']='TST-Bank';
$identity=Plan::identity($company,$native);
$design=Plan::design(['logo_sha256'=>$native['logo_sha256'],'company_info'=>$native['invcompanyinfo']],$identity);
$company['legal']='Geändert';
a6($design['footer']['operator'][0]==='TST GmbH','Stammdaten eingefroren');
a6(count(Plan::checks($company,$native,['test_mode'=>true]))===9,'Keine automatische A1-Freigabe');
deny6(fn()=>Plan::checkProof(['environment'=>'production','approved'=>true,'expires'=>time()+900,'reference'=>'ch_TST123']),'Testnachweis');
deny6(fn()=>Plan::series(array_replace($plan,['invoice'=>'ST']),'invoice',2027),'Gleiche Kreise');
deny6(fn()=>Plan::series(array_replace($plan,['invoice'=>'TST']),'invoice',2027),'TST getrennt');
deny6(fn()=>Plan::series(array_replace($plan,['invoice_start'=>0]),'invoice',2027),'Startwert null');
deny6(fn()=>$store->reserveNumber('RE-2027'),'Direkte Nummer gesperrt');
deny6(fn()=>$store->reservePlanned($plan,'invoice',2027,1),'Kein Test im echten Register');
deny6(fn()=>Krone_Invoice_Integrity::privateRoot(WP_CONTENT_DIR),'Öffentlicher Archivpfad');
$booking=['booked'=>'2027-01-01','confirmed'=>'2027-01-02','arrival'=>'2027-01-04','departure'=>'2027-01-06','channel'=>'direct','status'=>'confirmed'];
foreach (['checkout'=>'2027-01-06','checkin'=>'2027-01-04','booking_confirmation'=>'2027-01-02'] as $trigger=>$date) {
    $p=array_replace($plan,['trigger'=>$trigger]);
    Plan::checkPeriod($p,$booking,$date);
    deny6(fn()=>Plan::checkPeriod($p,$booking,'2027-01-01'),'Zu früh '.$trigger);
}
foreach ([['booked'=>'2026-12-01'],['booked'=>'2026-12-01','arrival'=>'2026-12-30','departure'=>'2026-12-31'],
    ['arrival'=>'2026-12-31','booked'=>'2026-12-01'],['status'=>'cancelled'],['channel'=>'ota']] as $change) {
    deny6(fn()=>Plan::checkPeriod($plan,array_replace($booking,$change),'2027-01-07'),'Übergang oder ungeklärte Buchung');
}
deny6(fn()=>Plan::checkPeriod($plan,$booking,'2027-01-07','2026-12-20'),'Dezember-Vorauszahlung');
deny6(fn()=>Plan::checkPeriod($plan,$booking,'2028-01-01'),'Jahresplan fehlt');
putenv('KRONE_ACCOUNTING_TEST_PROFILE=production');
foreach (['invoice','correction','generator','cron','mail'] as $action) deny6(fn()=>Profile::check($action),'Produktionssperre '.$action);
putenv('KRONE_ACCOUNTING_TEST_PROFILE=regression');
wp_set_current_user(0);
deny6(fn()=>Plan::save($company),'Direktzugriff Konfiguration');
wp_set_current_user($admin);

$prefix='kam_a6_'.bin2hex(random_bytes(8)).'_';
define('KRONE_A6_TABLE_PREFIX',$prefix);
$created=[];
try {
    foreach (['krone_invoice_number_counter','krone_invoice_documents','krone_invoice_audit','vikbooking_invoices'] as $suffix) {
        $table=$prefix.$suffix;
        if ($wpdb->query("CREATE TABLE {$table} LIKE {$original}{$suffix}")===false) throw new RuntimeException('Isolation fehlgeschlagen.');
        $created[]=$table;
    }
    $wpdb->prefix=$prefix;
    $previous=array_replace($plan,['year'=>'2026','start'=>'2026-01-01','invoice_start'=>1]);
    a6($store->reservePlanned($previous,'invoice',2026,20)['number']==='RE-2026-000001','Vorjahreskreis isoliert');
    $workers=[];
    putenv('KRONE_A6_PREFIX='.$prefix);
    for ($i=1;$i<=8;$i++) {
        putenv('KRONE_A6_WORKER='.$i);
        $proc=proc_open([PHP_BINARY,getenv('KRONE_3B7_WPCLI'),'eval-file','--use-include',__FILE__],
            [1=>['pipe','w'],2=>['pipe','w']],$pipes,ABSPATH);
        $workers[]=[$proc,$pipes];
    }
    putenv('KRONE_A6_WORKER');
    $numbers=[];
    foreach ($workers as [$proc,$pipes]) {
        $out=stream_get_contents($pipes[1]);
        $err=stream_get_contents($pipes[2]);
        if (proc_close($proc)!==0 || !preg_match('/A6NUMBER=RE-2027-(\d{6})/',$out,$match)) throw new RuntimeException($out.$err);
        $numbers[]=(int)$match[1];
    }
    sort($numbers);
    a6($numbers===range(41,48) && (int)$wpdb->get_var("SELECT COUNT(DISTINCT booking_id) FROM {$prefix}krone_invoice_audit WHERE booking_id BETWEEN 1 AND 8")===8,'Acht parallele Buchungen 41–48');
    deny6(fn()=>$store->reservePlanned(array_replace($plan,['invoice_start'=>1]),'invoice',2027,9),'Startwert unveränderlich');
    $wpdb->query("UPDATE {$prefix}krone_invoice_number_counter SET last_value=40");
    deny6(fn()=>$store->reservePlanned($plan,'invoice',2027,10),'Zählerrücksetzung');
    foreach (['cancellation'=>'ST','replacement'=>'ER'] as $type=>$code) {
        a6($store->reservePlanned($plan,$type,2027,11)['number']===$code.'-2027-000001','Kreis '.$code);
    }
    $next=array_replace($plan,['year'=>'2028','invoice_start'=>1]);
    a6($store->reservePlanned($next,'invoice',2028,12)['number']==='RE-2028-000001','Jahreswechsel');
    $wpdb->insert($prefix.'vikbooking_invoices',['number'=>'RE-2028-000002','idorder'=>99,'idcustomer'=>1]);
    deny6(fn()=>$store->reservePlanned($next,'invoice',2028,13),'Native Nummer kollidiert');
    deny6(fn()=>$store->reservePlanned($next,'replacement',2028,99),'Native Buchung kollidiert');
    $wpdb->query("INSERT INTO {$prefix}krone_invoice_documents SELECT * FROM {$original}krone_invoice_documents LIMIT 1");
    $wpdb->query("UPDATE {$prefix}krone_invoice_documents SET invoice_number_prefix='ST-2028',invoice_number_value=1,invoice_number='ST-2028-000001'");
    deny6(fn()=>$store->reservePlanned($next,'cancellation',2028,14),'Krone-Altbestand');
} finally {
    $wpdb->prefix=$original;
    foreach ($created as $table) $wpdb->query("DROP TABLE {$table}");
}
echo "T12 OK\n";
