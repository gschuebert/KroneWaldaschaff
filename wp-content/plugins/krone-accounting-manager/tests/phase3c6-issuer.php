<?php
declare(strict_types=1);

define('KRONE_A5_FIXTURES',true);
require __DIR__.'/phase3c4.php';

$worker=(int)getenv('KRONE_A6_ISSUE');
if ($worker) {
    fixture('90.00','P0',[],'90.00',$worker);
    $doc=$issuer->issueBooking($worker)['document'];
    echo 'issued='.$doc['invoice_number'].PHP_EOL;
    return;
}

$plan=Krone_Production::plan();
ob_start();
Krone_Production::display(new Krone_Accounting_Rules());
$panel=ob_get_clean();
a4(strpos($panel,'Entwurf speichern')!==false && strpos($panel,'Keine gemeinsame Sperre')!==false,'Planung sichtbar');
$seen=null;
add_filter('pre_update_option_krone_production_plan',static function ($new,$old) use (&$seen) {
    $seen=$new;
    return $old;
},10,2);
Krone_Production::save(array_replace($plan,['legal'=>'TST GmbH','release'=>true,'year'=>'2028']));
a4(!isset($seen['release']) && $seen['legal']==='TST GmbH' && Krone_Production::plan()===$plan,'Entwurf ohne Produktivfreigabe');

$bid=fixture('90.00','P0');
proof($bid,'stripe');
$ddl=$wpdb->get_row("SHOW CREATE TABLE {$base}invoices",ARRAY_N)[1];
if ($wpdb->query('CREATE TEMPORARY TABLE '.substr($ddl,13))===false) throw new RuntimeException('Isolation fehlt.');
if (!$wpdb->insert($base.'invoices',['number'=>'TST-CONFLICT','idorder'=>$bid,'idcustomer'=>1])) throw new RuntimeException('Fixture fehlt.');
a4blocked(fn()=>$issuer->issueBooking($bid),'Native VikBooking');
a4(!$store->findByBooking($bid),'Keine Reservierung bei Konflikt');
$bid=fixture('90.00','P0');
proof($bid,'stripe');
putenv('KRONE_A6_ISSUE='.$bid);
$workers=[];
for ($i=0;$i<2;$i++) {
    $proc=proc_open([PHP_BINARY,getenv('KRONE_3B7_WPCLI'),'eval-file','--use-include',__FILE__],
        [1=>['pipe','w'],2=>['pipe','w']],$pipes,ABSPATH);
    $workers[]=[$proc,$pipes];
}
putenv('KRONE_A6_ISSUE');
$numbers=[];
foreach ($workers as [$proc,$pipes]) {
    $out=stream_get_contents($pipes[1]);
    $err=stream_get_contents($pipes[2]);
    if (proc_close($proc)!==0 || !preg_match('/issued=(TST-[0-9-]+)/',$out,$match)) throw new RuntimeException($out.$err);
    $numbers[]=$match[1];
}
$doc=$store->findIssuedByBooking($bid);
$draft=json_decode($doc['draft_snapshot'],true);
a4($numbers===[$doc['invoice_number'],$doc['invoice_number']] &&
    (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}krone_invoice_documents WHERE booking_id=$bid")===1,'Gleiche Buchung einmal ausgestellt');
a4(hash('sha256',base64_decode($draft['invoice_design']['logo_base64']))===$draft['invoice_design']['logo_sha256']
    && $draft['issuance_mode']==='local' && $draft['totals']['gross']===(int)$doc['original_gross_cents']
    && $draft['positions']===json_decode($doc['positions_snapshot'],true),'Snapshot und Logo');
a4((new Krone_Invoice_Integrity($store))->check($doc)['result']==='ok','Archivhash');
$changed=$doc;
$changed['customer_snapshot']='{}';
a4((new Krone_Invoice_Integrity($store))->check($changed)['result']==='failed','Abweichender Datenhash gesperrt');
a4((new Krone_Invoice_Integrity($store))->check($doc)['result']==='ok','Original unverändert');
echo "A6 OK $bid ".$doc['invoice_number'].PHP_EOL;
ob_end_flush();
