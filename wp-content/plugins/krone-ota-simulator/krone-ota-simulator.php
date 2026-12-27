<?php
/**
 * Plugin Name: Krone OTA Simulator
 * Description: Lokale Booking.com-Testereignisse für VikBooking. Keine Verbindung zum Anbieter.
 * Version: 0.1.1
 */
defined('ABSPATH') || exit;

final class Krone_OTA {
    const CHANNEL='krone-ota-test_Booking.com';
    const MODELS=['hotel'=>'Hotel Collect','ota'=>'OTA Collect','card'=>'Virtuelle Kreditkarte'];
    const STATES=['open'=>'Zahlung offen','paid'=>'Zahlung bestätigt','failed'=>'Zahlung fehlgeschlagen',
        'unknown'=>'Gastzahlung nicht nachgewiesen','guest'=>'Gastzahlung bestätigt','expected'=>'Auszahlung erwartet',
        'payout'=>'Auszahlung bestätigt','different'=>'Abweichende Auszahlung','provided'=>'Bereitgestellt',
        'locked'=>'Noch nicht belastbar','ready'=>'Belastbar','charged'=>'Belastung bestätigt','declined'=>'Belastung fehlgeschlagen',
        'pending'=>'Erstattung ausstehend','returned'=>'Erstattung bestätigt'];
    const OPTIONS=['hotel'=>['open','failed','paid'],'ota'=>['unknown','guest','expected','payout','different'],
        'card'=>['provided','locked','ready','declined','charged']];

    static function local(){
        return wp_get_environment_type()==='local' && defined('KRONE_OTA_ISOLATED_TEST') && KRONE_OTA_ISOLATED_TEST===true
            && defined('DISABLE_WP_CRON') && DISABLE_WP_CRON && wp_parse_url(home_url(),PHP_URL_HOST)==='krone-local.local';
    }

    static function check($ok,$msg){
        if (!$ok) throw new DomainException($msg);
    }

    static function guard(){
        self::check(self::local() && current_user_can('manage_options'),'Nur für lokale Administratoren.');
        self::check(!defined('VIKCHANNELMANAGER_SOFTWARE_VERSION') && !in_array('vikchannelmanager/vikchannelmanager.php',get_option('active_plugins',[]),true),
            'Channel Manager muss deaktiviert bleiben.');
        self::check(class_exists('VBOModelReservation') && defined('VIKBOOKING_SOFTWARE_VERSION') && VIKBOOKING_SOFTWARE_VERSION==='1.8.23',
            'VikBooking 1.8.23 erforderlich. Nach Updates zuerst die lokale Isolation prüfen.');
    }

    static function table($name){
        global $wpdb;
        return $wpdb->prefix.'vikbooking_'.$name;
    }

    static function cents($value){
        $v=str_replace(',','.',trim((string)$value));
        self::check(preg_match('/^\d{1,7}(\.\d{1,2})?$/D',$v),'Betrag mit höchstens zwei Nachkommastellen eingeben.');
        return (int)round((float)$v*100);
    }

    static function fee($value){
        $v=trim((string)$value);
        return $v===''?null:self::cents($v);
    }

    static function eur($c){return number_format($c/100,2,',','.').' €';}

    static function read($id){
        global $wpdb;
        $o=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::table('orders').' WHERE id=%d',$id),ARRAY_A);
        $d=json_decode($o['ota_type_data']??'',true)['krone_test']??[];
        self::check($o && $o['channel']===self::CHANNEL && !empty($d['signature']) &&
            hash_equals(self::sign($id,$o['idorderota']),$d['signature']),'Keine eigene OTA-Testbuchung.');
        $r=$wpdb->get_results($wpdb->prepare('SELECT r.*,p.idprice,b.name FROM '.self::table('ordersrooms').' r LEFT JOIN '.self::table('dispcost').' p ON p.id=r.idtar LEFT JOIN '.self::table('rooms').' b ON b.id=r.idroom WHERE r.idorder=%d ORDER BY r.id',$id),ARRAY_A);
        return [$o,$r,$d];
    }

    static function sign($id,$ext){return hash_hmac('sha256',"krone-ota|$id|$ext",wp_salt('auth'));}

    static function transition(array $d,string $state,$payout){
        $model=$d['model'];
        $gross=$d['gross'];
        $old=$d['state']??'';
        if (in_array($state,['pending','returned'],true)){
            self::check(($d['guest']||$d['received']) && $old!=='returned' && $old!==$state,'Erstattung erfordert eine bestätigte, noch nicht erstattete Zahlung.');
            $d['refund']=$state==='returned'?($d['guest']?:$d['received']):0;
        } else {
            self::check(in_array($state,self::OPTIONS[$model],true) && $state!==$old && !$d['received']
                && !in_array($old,['pending','returned'],true) && !($d['guest'] && $state==='unknown'),'Zahlungsstatus passt nicht zum bisherigen Verlauf.');
            $d['guest']=in_array($state,['paid','guest','expected','payout','different'],true)?$gross:0;
            if ($model==='ota' && in_array($state,['payout','different'],true)){
                $d['payout']=$state==='different'?self::cents($payout):$d['expected'];
                self::check($d['payout']>0 && ($state!=='different'||$d['payout']!==$d['expected']),'Abweichenden positiven Auszahlungsbetrag eingeben.');
                $d['received']=$d['payout'];
            } elseif(in_array($state,['paid','charged'],true)) $d['received']=$gross;
        }
        $d['state']=$state;
        return $d;
    }

    // One isolated admin-post request per event. VBO caches vcmAutoUpdate statically.
    private static function isolate(){
        $cfg=VBOFactory::getConfig();
        // Only the request-local registry cache changes. Registry::set() would persist the setting.
        $pool=new ReflectionProperty(VBOConfigRegistry::class,'pool');
        $pool->setValue($cfg,['vcmautoupd'=>0]+$pool->getValue($cfg));
        self::check(VikBooking::vcmAutoUpdate()<=0,'Synchronisierung war bereits geladen. Aktion abgebrochen.');
    }

    static function apply(array $in){
        global $wpdb;
        self::guard();
        $event=$in['event']??'';
        self::check(wp_is_uuid($event,4),'Ereignisnummer fehlt.');
        $lock='kota_'.md5(DB_NAME.$wpdb->prefix);
        self::check((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,5)',$lock))===1,'Ein Test läuft bereits.');
        $block=static fn()=>new WP_Error('ota_offline','Lokaler OTA-Test');
        $zone=date_default_timezone_get();
        add_filter('pre_http_request',$block,PHP_INT_MAX);
        add_filter('pre_wp_mail','__return_false',1);
        try {
            date_default_timezone_set('Europe/Berlin');
            self::isolate();
            $key='krone_ota_event_'.$event;
            $prior=$wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",$key));
            $op=$in['op'];
            $id=absint($in['id']??0);
            if ($prior){
                $log=json_decode($prior,true);
                self::read($log['id']);
                self::check($op==='replay'? $id===$log['id'] : $log['hash']===hash('sha256',serialize($in)),'Ereignisnummer bereits für andere Daten verwendet.');
                return [$log['id'],'Wiederholung erkannt. Keine erneute Verarbeitung.'];
            }
            self::check(in_array($op,['new','edit','cancel','status'],true),'Ereignis fehlt oder ist ungültig.');
            self::check($wpdb->query('START TRANSACTION')!==false,'Transaktion nicht verfügbar.');
            $o=$d=[];
            if ($op!=='new'){
                [$o,$rooms,$d]=self::read($id);
                self::check(($in['previous']??'')===$d['event'],'Buchung wurde inzwischen geändert. Bitte neu laden.');
                self::check($o['status']==='confirmed'||($op==='status' && in_array($in['state'],['pending','returned'],true)),'Buchung ist storniert.');
                $ext=$o['idorderota'];
            } else {
                $id=0;
                $ext=strtoupper(trim($in['external']??'')) ?: 'TST-'.strtoupper(substr($event,0,8));
                self::check(preg_match('/^TST-[A-Z0-9-]{3,30}$/D',$ext),'Testnummer mit TST- beginnen.');
                self::check(!$wpdb->get_var($wpdb->prepare('SELECT id FROM '.self::table('orders').' WHERE idorderota=%s',$ext)) && !$wpdb->last_error,'Externe Nummer bereits vorhanden.');
            }
            $d['event']=$event;
            $d['action']=$op;
            $m=VBOModelReservation::getInstance(['skip_ota_sync'=>true],true);
            $m->setCaller('Krone OTA TEST');
            $m->setHistoryData(['krone_test'=>$event]);
            $kind=['new'=>'NO','edit'=>'MC','cancel'=>'CC','status'=>'PU'][$op];
            $hook=static function($result,$row)use(&$kind,$event,&$id){
                if (!is_object($row) || ($id && (int)$row->idorder!==$id)) return $result;
                if (in_array($row->type,['NB','MB','CB','PO','PU','RF','RU'],true)){
                    $row->type=$kind;
                    $row->descr='OTA-TEST · '.($row->descr??'');
                    $data=is_string($row->data)?json_decode($row->data,true):$row->data;
                    $row->data=['krone_test'=>$event]+(array)$data;
                }
                return $result;
            };
            add_filter('vikbooking_before_save_booking_history',$hook,1,2);
            try {
                if ($op==='new'||$op==='edit'){
                    [$id,$d,$m]=self::book($in,$id,$ext,$d);
                } elseif ($op==='cancel'){
                    $d['fee']=self::fee($in['fee']??'');
                    if ($d['fee']!==null){
                        self::check($d['fee']>0,'Stornobetrag größer als 0 eingeben.');
                        self::check($wpdb->update(self::table('orders'),['canc_fee'=>number_format($d['fee']/100,2,'.','')],['id'=>$id,'status'=>'confirmed'])===1,'Stornogebühr nicht gespeichert.');
                    }
                    self::check($m->delete(['booking_id'=>$id,'cancellation_reason'=>'OTA-Teststorno','purge_remove'=>false]),$m->getError()?:'Storno fehlgeschlagen.');
                } else {
                    $d=self::transition($d,$in['state'],$in['payout']??'');
                }
                $d['signature']=self::sign($id,$ext);
                $data=['krone_test'=>$d,'pay_type'=>'TEST-'.$d['model'],'rateplan_ids'=>$d['plans']];
                if ($d['model']==='ota') $data['expected_payout']=$d['expected']/100;
                $m->updateOTATypeData($data,$id);
                if ($d['payout'] && !$d['refund'] && in_array($op,['new','status'],true) && $d['state']!=='pending'){
                    $kind='PO';
                    $m->updatePayoutCompensation(['payout'=>$d['payout']/100],VikBooking::getBookingInfoFromID($id));
                } elseif ($op==='status'){
                    $kind=$d['refund']?'RF':($d['state']==='pending'?'RU':'PU');
                    self::check($wpdb->update(self::table('orders'),['totpaid'=>$d['refund']?0:$d['received']/100,'refund'=>$d['refund']/100],['id'=>$id])!==false,'Zahlungsstand nicht gespeichert.');
                    VikBooking::getBookingHistoryInstance($id)->setBookingInfo(VikBooking::getBookingInfoFromID($id))
                        ->setExtraData(['krone_test'=>$event,'test_status'=>$d['state']])->store($kind,self::STATES[$d['state']]);
                }
            } finally {remove_filter('vikbooking_before_save_booking_history',$hook,1);}
            [$saved,$rr,$meta]=self::read($id);
            self::check($meta['event']===$event && self::cents($saved['total'])===$d['gross'] &&
                self::cents($saved['totpaid']?:0)===($d['refund']?0:$d['received']) && self::cents($saved['refund']?:0)===$d['refund'] &&
                (empty($saved['canc_fee'])?0:self::cents($saved['canc_fee']))===($d['fee']??0),
                'VikBooking meldet abweichende Beträge.');
            $log=wp_json_encode(['id'=>$id,'hash'=>hash('sha256',serialize($in))]);
            self::check($wpdb->insert($wpdb->options,['option_name'=>$key,'option_value'=>$log,'autoload'=>'no'])===1,'Ereignis nicht gespeichert.');
            self::check($wpdb->query('COMMIT')!==false,'Speichern fehlgeschlagen.');
            return [$id,'Testereignis verarbeitet.'];
        }catch(Throwable $e){
            $wpdb->query('ROLLBACK');
            throw $e;
        }finally{
            remove_filter('pre_http_request',$block,PHP_INT_MAX);
            remove_filter('pre_wp_mail','__return_false',1);
            date_default_timezone_set($zone);
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));
        }
    }

    static function catalog(){
        global $wpdb;
        $rows=$wpdb->get_results('SELECT r.*,p.name plan,p.id price,p.idiva FROM '.self::table('rooms').' r JOIN (SELECT DISTINCT idroom,idprice FROM '.self::table('dispcost').') d ON d.idroom=r.id JOIN '.self::table('prices').' p ON d.idprice=p.id ORDER BY r.id,p.id',ARRAY_A);
        $list=[];
        foreach($rows as $r) $list[$r['id'].'-'.$r['price']]=$r;
        return $list;
    }

    private static function book($in,$id,$ext,$d){
        global $wpdb;
        foreach(['start','end'] as $k){
            $dt[$k]=DateTimeImmutable::createFromFormat('!Y-m-d',$in[$k],wp_timezone());
            self::check($dt[$k] && $dt[$k]->format('Y-m-d')===$in[$k],'Aufenthalt prüfen.');
        }
        $n=(int)$dt['start']->diff($dt['end'])->format('%r%a');
        self::check($n>0 && $n<=365,'Abreise nach der Anreise wählen.');
        $catalog=self::catalog();
        $rooms=$plans=$meals=$names=[];
        $gross=0;
        foreach ($in['room'] as $i=>$key){
            $r=$catalog[$key]??null;
            $a=(int)$in['adults'][$i];
            $c=(int)$in['children'][$i];
            self::check($r && $a>=$r['fromadult'] && $a<=$r['toadult'] && $c>=$r['fromchild'] && $c<=$r['tochild'] && $a+$c<=$r['totpeople'],
                'Belegung für Zimmer '.($i+1).' prüfen. Kinder nur gemäß Zimmerkonfiguration.');
            $cost=self::cents($in['cost'][$i]);
            self::check($cost>0,'Zimmerpreis für den gesamten Aufenthalt eingeben.');
            $gross+=$cost;
            $rooms[]=['id'=>(int)$r['id'],'room_cost'=>$cost/100,'adults'=>$a,'children'=>$c,'id_price'=>(int)$r['price'],'id_tax'=>(int)$r['idiva']];
            $plans[]=(int)$r['price'];
            $names[]=$r['plan'];
            $meals[]=$in['meal'][$i];
        }
        self::check($rooms && count($rooms)<=10 && $gross===self::cents($in['total']),'Die Zimmerbeträge müssen dem Gesamtbetrag entsprechen.');
        $fee=self::cents($in['commission']);
        $percent=$in['unit']==='percent';
        $commission=$percent?(int)round($gross*$fee/10000):$fee;
        self::check($commission<=$gross,'Provision übersteigt den Preis.');
        if (!$id){
            self::check(isset(self::MODELS[$in['model']]),'Zahlungsmodell prüfen.');
            $d+=['guest'=>0,'received'=>0,'payout'=>0,'refund'=>0,'model'=>$in['model']];
        }
        self::check(!($d['guest']||$d['received']) || $d['gross']===$gross,
            'Preisänderungen bitte vor der Testzahlung durchführen.');
        $d['gross']=$gross;
        $d['commission']=$commission;
        $d['percent']=$percent?$fee:null;
        $d['expected']=$d['model']==='ota'?$gross-$commission:0;
        $d['plans']=$plans;
        if (!$id) $d=self::transition($d,$in['state'],$in['payout']??'');
        $email=sanitize_email($in['email']);
        $name=sanitize_text_field($in['guest']);
        $address=sanitize_text_field($in['address']);
        $parts=preg_split('/\s+/',$name,2);
        self::check(count($parts)===2 && is_email($email) && $address,'Vor- und Nachname, Anschrift und E-Mail prüfen.');
        $details="Name: $name\nAdresse: $address\neMail: $email";
        if (in_array('conflict',$meals,true)){
            self::check(count($rooms)===1,'Widerspruch bitte mit einem Zimmer testen.');
            $details.="\nBreakfast Included: yes";
        }
        $customer=['first_name'=>$parts[0],'last_name'=>$parts[1],'address'=>$address,'email'=>$email,'country'=>'DEU','data'=>$details];
        $m=new class(['_isAdministrator'=>true,'status'=>'confirmed','booking_id'=>$id,'skip_ota_sync'=>true,
            'checkin'=>$dt['start']->setTime(16,0)->getTimestamp(),'checkout'=>$dt['end']->setTime(10,0)->getTimestamp(),
            'nights'=>$n,'adults'=>$rooms[0]['adults'],'num_rooms'=>count($rooms),'cmms'=>$commission/100,
            '_total_paid'=>($d['refund']||(!$id && $d['payout']))?0:$d['received']/100,'admin_notes'=>'Krone OTA TEST · '.$ext]) extends VBOModelReservation {
            protected function storeCustomer(){
                $c=$this->getCustomer();
                $cp=VikBooking::getCPinInstance();
                $match=$cp->customerExists($c['email'],$c['first_name'],$c['last_name']);
                if (!$match) return parent::storeCustomer();
                // Reuse the customer link without editing shared master data.
                $cp->setNewCustomerId($match['id']);
                $cp->setNewPin($match['pin']);
                $this->setCustomer($c+['id'=>$match['id'],'pin'=>$match['pin']]);
                return true;
            }
        };
        $m->setCaller('Krone OTA TEST');
        $m->setHistoryData(['krone_test'=>$d['event']]);
        $m->setCustomer($customer)->setRooms($rooms);
        // Enrich the native booking before subscribers receive the single NO/MC history entry.
        $map=static function($result,$row)use($wpdb,$ext,$names,$meals,$rooms,$id){
            if (!is_object($row) || !in_array($row->type,['NO','MC'],true)) return $result;
            $bid=(int)$row->idorder;
            self::check($bid && (!$id || $bid===$id),'Buchungsnummer stimmt nicht.');
            self::check($wpdb->update(self::table('orders'),['channel'=>self::CHANNEL,'idorderota'=>$ext,'chcurrency'=>'EUR'],['id'=>$bid])!==false,'Kanalzuordnung fehlgeschlagen.');
            $list=$wpdb->get_results($wpdb->prepare('SELECT id,idroom FROM '.self::table('ordersrooms').' WHERE idorder=%d ORDER BY id',$bid));
            self::check(count($list)===count($rooms),'Zimmerzahl weicht ab.');
            foreach($list as $i=>$rr){
                self::check((int)$rr->idroom===$rooms[$i]['id'] && $wpdb->update(self::table('ordersrooms'),
                    ['otarplan'=>$names[$i],'meals'=>$meals[$i]==='yes'?'["breakfast"]':'[]'],['id'=>$rr->id])!==false,'Zimmerzuordnung prüfen.');
            }
            return $result;
        };
        add_filter('vikbooking_before_save_booking_history',$map,2,2);
        try {
            $ok=$id?$m->update():$m->create();
            self::check($ok,$m->getError()?:'Verfügbarkeit und Aufenthalt prüfen.');
        }finally{remove_filter('vikbooking_before_save_booking_history',$map,2);}
        $bid=$id?:$m->getNewBookingID();
        self::check($wpdb->get_var($wpdb->prepare('SELECT idcustomer FROM '.self::table('customers_orders').' WHERE idorder=%d',$bid)),'Kundenzuordnung prüfen.');
        return [$bid,$d,$m];
    }
}
require __DIR__.'/admin.php';
