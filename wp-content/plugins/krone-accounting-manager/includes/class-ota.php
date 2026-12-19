<?php
declare(strict_types=1);
defined('ABSPATH') || exit;

final class Krone_OTA_Settlement
{
    const CHANNEL='krone-ota-test_Booking.com';

    // Hide hotel-only amounts in the guest summary.
    public static function guestView($views): void
    {
        $view=is_array($views)?($views[0]??null):$views;
        $o=$view->ord??null;
        if (!is_array($o) || !self::local($o) || is_admin()) return;
        require_once __DIR__.'/class-accounting-rules.php';
        try {
            $a=self::read((int)$o['id']);
            if ($a['model']==='hotel' && !$a['guest'] && !$a['stop']) return;
            $paid=$a['guest'] && !$a['refund'] && $a['due']===0;
        } catch (DomainException $e) { $paid=false; }
        echo '<style>.vbo-booking-cost-detail-remainingbalance,.vbo-booking-cost-detail-amountpaid,.vbvordpaybutton{display:none!important}</style>';
        echo '<p class="krone-ota-guest">'.($paid?($a['model']==='ota'?'Bezahlt über Booking.com · Paid via Booking.com · 0,00 EUR offen':'Bezahlt · Paid · 0,00 EUR offen')
            :'Zahlungsstatus in Prüfung · Payment under review').'</p>';
    }

    // Native Channel Manager imports carry both the channel and its reservation ID.
    public static function imported(array $order): bool
    {
        $channel=trim((string)($order['channel'] ?? ''));
        return Krone_Accounting_Profile::live() && !empty($order['idorderota']) && $channel!==''
            && !in_array($channel,[self::CHANNEL,'synthetic-local-test'],true);
    }

    public static function bookingCom(string $channel): bool
    {
        return in_array(strtolower(explode('_',trim($channel),2)[0]),['booking.com','bookingcom'],true);
    }

    public static function local(array $o): bool
    {
        return ($o['channel']??'')===self::CHANNEL && Krone_Accounting_Profile::mode()==='local'
            && wp_get_environment_type()==='local' && defined('KRONE_ACCOUNTING_ISOLATED_TEST')
            && KRONE_ACCOUNTING_ISOLATED_TEST===true && class_exists('Krone_Mailpit_Transport',false) && Krone_Mailpit_Transport::simulatorHost();
    }

    private static function check(bool $valid,string $reason): void
    {
        if (!$valid) throw new DomainException($reason);
    }

    public static function read(int $id): array
    {
        global $wpdb;
        $base=$wpdb->prefix.'vikbooking_';
        $o=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$base}orders WHERE id=%d",$id),ARRAY_A);
        $history=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$base}orderhistory WHERE idorder=%d ORDER BY id",$id),ARRAY_A);
        $rooms=$wpdb->get_results($wpdb->prepare("SELECT otarplan,meals FROM {$base}ordersrooms WHERE idorder=%d ORDER BY id",$id),ARRAY_A);
        $customers=$wpdb->get_results($wpdb->prepare("SELECT c.first_name,c.last_name,c.company,c.address,c.zip,c.city,c.email FROM {$base}customers c JOIN {$base}customers_orders x ON x.idcustomer=c.id WHERE x.idorder=%d",$id),ARRAY_A);
        self::check($o && $rooms && $history && count($customers)===1,'Buchung, Zimmer, Historie oder Empfänger ungeklärt.');
        $c=$customers[0];
        $s=self::evaluate($o,$history,$rooms);
        self::recipient($o,$c);
        $s['recipient_hash']=hash('sha256',serialize($customers));
        return $s;
    }

    public static function recipient(array $o,array $c): void
    {
        $name=trim($c['first_name'].' '.$c['last_name']);
        $addr=trim($c['address'].', '.$c['zip'].' '.$c['city']);
        $text=str_replace("\r",'',$o['custdata']);
        self::check($name && trim((string)$c['address']) && $c['zip'] && $c['city'] && !$c['company']
            && str_starts_with($text,"Name: $name\nAdresse: $addr\n")
            && !preg_match('/booking\.com/i',$name.$addr),'Leistungsempfänger oder abweichende Firmen- bzw. Rechnungsanschrift klären.');
    }

    // Only the signed local fixture format defines an agency contract. Native hints alone never prove collection.
    public static function evaluate(array $o,array $history,array $rooms): array
    {
        $meta=json_decode((string)$o['ota_type_data'],true);
        $d=$meta['krone_test']??[];
        $ext=(string)$o['idorderota'];
        self::check(self::local($o) && str_starts_with($ext,'TST-') && is_string($d['signature']??null)
            && hash_equals(hash_hmac('sha256','krone-ota|'.$o['id'].'|'.$ext,wp_salt('auth')),$d['signature']),
            'OTA-Vertrag, Leistungsempfänger und externe Zahlungsnachweise ungeklärt.');
        $money=static fn($v)=>Krone_Accounting_Rules::decimal((string)($v??'0'));
        foreach (['gross','commission','received','guest','payout','expected','refund'] as $key)
            self::check(is_int($d[$key]??null) && $d[$key]>=0,'OTA-Betrag fehlt oder ist ungültig.');
        $gross=$d['gross'];
        $model=$d['model']??'';
        $state=$d['state']??'';
        $states=['hotel'=>['open','paid','failed'],'ota'=>['unknown','guest','expected','payout','different'],
            'card'=>['provided','locked','ready','charging','declined','charged']];
        self::check(isset($states[$model]) && in_array($state,array_merge($states[$model],['pending','returned']),true)
            && ($meta['pay_type']??'')==='TEST-'.$model && $o['chcurrency']==='EUR' && $gross>0
            && $gross===$money($o['total']) && $o['cmms']!==null && $money($o['cmms'])===$d['commission']
            && $d['commission']<=$gross && $money($o['refund'])===$d['refund']
            && $money($o['totpaid'])===($d['refund']?0:$d['received']) && !$o['paymcount'] && !(float)$o['payable']
            && empty($o['idpayment']) && (int)$o['checked']!==-1 && in_array($o['status'],['confirmed','cancelled'],true),
            'OTA-Beträge, Zahlungsweg, Zahlungslink oder Buchungsstatus widersprüchlich.');
        self::check(!empty($d['plans']) && ($meta['rateplan_ids']??null)===$d['plans'] && count($rooms)===(int)$o['roomsnum'],'Preispläne oder Zimmer fehlen.');
        foreach ($rooms as $r) self::check(!empty($r['otarplan']) && is_array(json_decode((string)$r['meals'],true)),'Verpflegung oder Preisplan fehlt.');
        $seen=$types=[];
        foreach ($history as $row) {
            $type=$row['type'];
            self::check(!in_array($type,['P0','PN','NB','MB','CB'],true),'Fremdes Zahlungs- oder Buchungsereignis prüfen.');
            if (!in_array($type,['NO','MC','CC','PO','PU','RU','RF'],true)) continue;
            $data=json_decode($row['data'],true);
            $event=$data['krone_test']??'';
            self::check(is_string($event) && wp_is_uuid($event,4) && !isset($seen[$type.$event]),'OTA-Ereignis ungeklärt oder doppelt.');
            $seen[$type.$event]=true;
            $types[]=$type;
            if ($type==='PO') self::check(isset($data['payout_total']) && $money($data['payout_total'])===$d['payout'],'Auszahlungsnachweis abweichend.');
            if ($type==='PU') {
                $lastStatus=$data['test_status']??'';
                self::check(in_array($lastStatus,$states[$model],true),'Zahlungsereignis ohne passenden Nachweis.');
            }
            $last=$event;
        }
        $count=static fn($t)=>count(array_keys($types,$t,true));
        self::check((!isset($lastStatus) || $count('PO') || $count('RF') || $count('RU') || $lastStatus===$state)
            && ($types[0]??'')==='NO' && $count('NO')===1 && ($last??'')===($d['event']??'')
            && $count('CC')===(int)($o['status']==='cancelled') && $count('PO')===(int)($d['payout']>0)
            && $count('RF')===(int)($state==='returned') && $count('RU')<=1
            && (!$count('RU') || in_array($state,['pending','returned'],true))
            && ($state!=='pending'||$count('RU')===1) && ($state!=='returned'?$d['refund']===0:$d['refund']===$gross),
            'OTA-Historie und aktueller Stand stimmen nicht überein.');
        $refund=in_array($state,['pending','returned'],true);
        $guest=$d['guest'];
        $received=$d['received'];
        $expected=$d['expected'];
        $payout=$d['payout'];
        $difference=$pending=0;
        if ($model==='ota') {
            self::check(isset($meta['expected_payout']) && $money($meta['expected_payout'])===$expected
                && in_array($expected,[$gross,$gross-$d['commission']],true) && $received===$payout
                && $guest===($state==='unknown'?0:$gross) && ($refund || ($payout>0)===in_array($state,['payout','different'],true))
                && (!$payout || $refund || ($state==='different')===($expected!==$payout)),'Gastzahlung oder Vermittlerabrechnung widersprüchlich.');
            if ($payout) $difference=$expected-$payout;
            elseif ($guest) $pending=$expected;
        } else {
            self::check(!$expected && !$payout && !isset($meta['expected_payout']) && $received===($refund || in_array($state,['paid','charged'],true)?$gross:0)
                && ($model==='hotel'?$guest===$received:in_array($guest,[0,$gross],true)),'Zahlung und Hotelzugang widersprüchlich.');
        }
        $stop=match(true){
            $refund=>'Rückerstattung und Vermittlerkorrektur prüfen.',
            $o['status']==='cancelled'=>'Storniert · keine Standardrechnung.',
            $model!=='hotel' && !$guest=>'Inkasso/Gastzahlung ungeklärt. Keine Zahlung anfordern.',
            $model==='card'=>'Vertragsmodell der virtuellen Karte klären. Keine Zahlung anfordern.',
            $difference!==0=>'Auszahlungsdifferenz mit Vermittler klären.',
            $state==='failed'=>'Fehlgeschlagene Zahlung prüfen.',
            default=>''
        };
        $due=$refund||$o['status']==='cancelled'||$state==='failed'||(!$guest && $model!=='hotel')?null:$gross-$guest;
        return compact('ext','gross','guest','received','model','state','expected','payout','difference','pending','due','stop')
            +['commission'=>$d['commission'],'refund'=>$d['refund'],'event'=>$last];
    }
}
