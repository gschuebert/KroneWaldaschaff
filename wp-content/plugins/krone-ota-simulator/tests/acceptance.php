<?php
// Read-only assertions on the retained LocalWP acceptance bookings.
if (!defined('WP_CLI') || !WP_CLI || !Krone_OTA::local()) exit(1);
global $wpdb;
wp_set_current_user(0);
try { Krone_OTA::guard(); throw new RuntimeException('Anonyme Aktion erlaubt'); }
catch (DomainException $e) {}
wp_set_current_user(get_users(['role'=>'administrator','number'=>1])[0]->ID);
VBOFactory::getPlatform()->getDispatcher();
Krone_OTA::guard();
try { Krone_OTA::read(760051305); throw new RuntimeException('Fremdbuchung akzeptiert'); }
catch (DomainException $e) {}
foreach (['open','open','open','paid','expected','payout','provided','charged','returned'] as $index=>$state) {
    $id=760051311+$index;
    [$o,$r,$d]=Krone_OTA::read($id);
    Krone_OTA::check($d['state']===$state && $o['idorderota']==='TST-OTA-10A-0'.($index+1),"Status $id");
    $count=(int)$wpdb->get_var('SELECT COUNT(*) FROM '.Krone_OTA::table('ordersbusy').' WHERE idorder='.$id);
    Krone_OTA::check($count===($index===8?0:count($r)),"Belegung $id");
    $history='SELECT type FROM '.Krone_OTA::table('orderhistory').' WHERE idorder='.$id.' ORDER BY id';
    $before=$wpdb->get_col($history);
    [$same]=Krone_OTA::apply(['op'=>'replay','event'=>$d['event'],'id'=>$id]);
    Krone_OTA::check($same===$id && $before===$wpdb->get_col($history) && count(array_keys($before,'NO'))===1,"Historie $id");
    if ($index===2) {
        $html=krone_ota_details($id);
        Krone_OTA::check(str_contains($html,'4 Frühstücke') && str_contains($html,'ohne Frühstück'),'Gemischte Verpflegung');
    }
    if ($index===5) Krone_OTA::check([$d['gross'],$d['guest'],$d['commission'],$d['expected'],$d['payout'],$d['received']]===
        [22000,22000,3300,18700,18700,18700] && count(array_keys($before,'PO'))===1,'Auszahlung');
    if ($index===8) Krone_OTA::check($o['status']==='cancelled' && $d['refund']===22000 &&
        array_values(array_intersect($before,['MC','PU','CC','RU','RF']))===['MC','MC','MC','PU','CC','RU','RF'],'Storno');
    else {
        $draft=(new Krone_Accounting_Booking_Draft())->read($id,new Krone_Accounting_Rules());
        $p=$draft['payment_review'];
        Krone_OTA::check(!empty($p['hard_stop']) || (isset($p['ota']) && $p['event']==='OTA'
            && (!$p['approved'] || $p['review_id']>0)), "OTA-Nachweis $id");
    }
}
WP_CLI::success('9 OTA-Testfälle, Zugriff, Belegung, Wiederholung, Frühstück, Auszahlung, Storno und OTA-Sperre');
