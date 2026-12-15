<?php
declare(strict_types=1);
// Acceptance checks for the retained LocalWP cases, independent of the simulator.
if (!defined('WP_CLI') || !WP_CLI || wp_get_environment_type()!=='local'
    || !Krone_Accounting_Profile::cliTest() || Krone_Accounting_Profile::mode()!=='local') exit(1);
global $wpdb;
ob_start();
wp_set_current_user(get_users(['role'=>'administrator','number'=>1])[0]->ID);
VBOFactory::getPlatform()->getDispatcher();
$assert=static function(bool $ok,string $label){
    if (!$ok) throw new RuntimeException($label);
    echo "OK $label\n";
};
$reject=static function($run,$label)use($assert){
    try { $run(); } catch (DomainException $e) { $assert(true,$label);return; }
    throw new RuntimeException($label);
};
$store=new Krone_Invoice_Store();
$integrity=new Krone_Invoice_Integrity($store);
$documents=$wpdb->get_results("SELECT * FROM {$wpdb->prefix}krone_invoice_documents WHERE booking_id BETWEEN 760051311 AND 760051323",ARRAY_A);
$assert(count($documents)>=10,'Archiv');
foreach ($documents as $doc) {
    $assert($integrity->check($doc)['result']==='ok',$doc['invoice_number']);
}
foreach ([11=>7000,14=>0,15=>0,16=>0,13=>36000] as $n=>$due) {
    $id=760051300+$n;
    $doc=$store->findByBooking($id);
    $d=json_decode($doc['draft_snapshot'],true);
    $p=$d['payment_review'];
    $assert($p['due']===$due && $p['confirmed']+$due===(int)$doc['original_gross_cents'],'Gastforderung '.$id);
    if ($n===13) $assert(array_column($d['positions'],'gross')===[18000,2800,1200,14000] && (int)$doc['tax_cents']===2469,'Gemischte Verpflegung');
    if ($n===15 || $n===16) {
        $a=$p['ota'];
        $assert($a['pending']===($n===15?18700:0) && $a['received']===($n===15?0:18700)
            && $a['guest']===22000 && $a['commission']===3300 && $store->latestMailJob((int)$doc['id'])['status']==='accepted_by_mailer','Auszahlung und Versand');
    }
}
foreach ([17=>0,18=>11000] as $n=>$received) {
    $a=Krone_OTA_Settlement::read(760051300+$n);
    $assert($a['received']===$received && $a['due']===null && $a['stop']!=='','VCC '.$a['state']);
}
$a=Krone_OTA_Settlement::read(760051323);
$assert($a['difference']===700 && $a['due']===0 && $a['stop']!=='','Differenz beim Vermittler');
$assert(!$store->findByBooking(760051319) && Krone_OTA_Settlement::read(760051319)['refund']===22000,'Vor Ausstellung storniert');
$s=Krone_Refund_Review::state(760051321);
$assert(count($s['rows'])===2 && $s['returned']===22000 && !$s['balance'] && $s['case']['cancellation_id'],'Teilbeträge und Vollstorno');
$case=$store->correctionCase(760051322);
$assert($case['cancellation_id'] && (int)$store->byId((int)$case['replacement_id'])['original_gross_cents']===20000,'Ersatz');
$base=$wpdb->prefix.'vikbooking_';
$o=$wpdb->get_row("SELECT * FROM {$base}orders WHERE id=760051315",ARRAY_A);
$h=$wpdb->get_results("SELECT * FROM {$base}orderhistory WHERE idorder=760051315 ORDER BY id",ARRAY_A);
$r=$wpdb->get_results("SELECT * FROM {$base}ordersrooms WHERE idorder=760051315",ARRAY_A);
$meta=json_decode($o['ota_type_data'],true);
$variant=static function($changes,$extra=[])use($o,$h,$r,$meta){
    $meta['krone_test']=$changes+$meta['krone_test'];
    $o['ota_type_data']=wp_json_encode($extra+$meta);
    return Krone_OTA_Settlement::evaluate($o,$h,$r);
};
$a=$variant(['guest'=>0,'state'=>'unknown']);
$assert($a['due']===null && $a['stop']!=='' && !$a['received'],'Gastnachweis fehlt');
$assert($variant(['expected'=>22000],['expected_payout'=>220])['pending']===22000,'Separate Provision');
$reject(fn()=>$variant([],['expected_payout'=>null]),'Fehlende Auszahlung');
$reject(fn()=>$variant(['guest'=>18000]),'Widersprüchliche Gastzahlung');
$reject(fn()=>Krone_OTA_Settlement::evaluate($o,array_merge($h,$h),$r),'Doppelte Historie');
$reject(fn()=>Krone_OTA_Settlement::evaluate(['channel'=>'Booking.com']+$o,$h,$r),'Keine Übernahme in fremden Kanal');
$c=$wpdb->get_row("SELECT c.* FROM {$base}customers c JOIN {$base}customers_orders x ON x.idcustomer=c.id WHERE x.idorder=760051315",ARRAY_A);
$reject(fn()=>Krone_OTA_Settlement::recipient($o,['address'=>'']+$c),'Adresse fehlt');
$reject(fn()=>Krone_OTA_Settlement::recipient($o,['company'=>'Ungeklärt']+$c),'Firma ungeklärt');
$assert(str_contains(Krone_Accounting_Desk::panel(760051316),'Vom Gast noch zu zahlen · 0,00'),'Backend');
echo class_exists('Krone_OTA',false)?"Simulator geladen\n":"Simulator nicht geladen\n";
ob_end_flush();
