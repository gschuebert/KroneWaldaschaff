<?php
declare(strict_types=1);

final class Krone_Stripe_Review
{
    public static function keyMode($key): ?bool
    {
        if (!is_string($key) || !preg_match('/^[sr]k_(live|test)_[a-zA-Z0-9]+$/D',$key,$match)) return null;
        return $match[1]==='live';
    }

    public static function eligible(array $p): bool
    {
        return (Krone_Accounting_Profile::mode()==='local' || Krone_Accounting_Profile::live()) && !$p['approved'] && !$p['hard_stop']
            && in_array($p['event'],['P0','PN'],true) && $p['observed']>0
            && !empty($p['intent']) && $p['reason']==='Noch nicht geprüft';
    }

    public static function evidence(array $session,int $id,string $intent,int $amount,?array $refund=null,?bool $live=null): array
    {
        $live ??= Krone_Accounting_Profile::live();
        $pi=$session['payment_intent'] ?? [];
        $charge=$pi['latest_charge'] ?? [];
        if (($session['livemode'] ?? null)!==$live || ($pi['livemode'] ?? null)!==$live || ($charge['livemode'] ?? null)!==$live
            || ($session['mode'] ?? '')!=='payment' || ($session['metadata']['booking_id'] ?? '')!==(string)$id
            || ($pi['id'] ?? '')!==$intent || ($charge['payment_intent'] ?? '')!==$intent
            || !preg_match('/^ch_[a-zA-Z0-9]+$/D',$charge['id'] ?? '')) {
            throw new DomainException('Stripe-Zahlung nicht eindeutig zugeordnet. Buchungsnummer und Stripe-Konto prüfen.');
        }
        if (($session['status'] ?? '')!=='complete' || ($session['payment_status'] ?? '')!=='paid'
            || ($pi['status'] ?? '')!=='succeeded' || ($charge['status'] ?? '')!=='succeeded'
            || ($charge['paid'] ?? null)!==true || ($charge['captured'] ?? null)!==true
            || ($pi['amount_capturable'] ?? null)!==0) {
            throw new DomainException('Einzug noch nicht bestätigt. Zahlungsstatus in Stripe prüfen und später erneut abgleichen.');
        }
        if (($charge['refunded'] ?? null)!==($refund!==null) || ($charge['amount_refunded'] ?? null)!==($refund===null?0:$amount)
            || ($charge['disputed'] ?? null)!==false) {
            throw new DomainException('Erstattung oder Zahlungsstreit prüfen. Automatische Bestätigung gesperrt.');
        }
        foreach ([$session,$pi,$charge] as $object) {
            if (($object['currency'] ?? '')!=='eur') throw new DomainException('Währung in Stripe und VikBooking prüfen.');
        }
        foreach ([$session['amount_total'] ?? null,$pi['amount'] ?? null,$pi['amount_received'] ?? null,
            $charge['amount'] ?? null,$charge['amount_captured'] ?? null] as $value) {
            if ($amount<=0 || $value!==$amount) throw new DomainException('Betrag weicht ab. Zahlung, Teilbeträge und Buchungssumme prüfen.');
        }
        $time=$charge['created'] ?? null;
        if (!is_int($time) || $time<=0 || $time>time()) throw new DomainException('Zeitpunkt der Stripe-Zahlung prüfen.');
        if ($refund!==null && (((Krone_Accounting_Profile::live() || array_key_exists('livemode',$refund)) && ($refund['livemode'] ?? null)!==$live) || ($refund['status'] ?? '')!=='succeeded' || ($refund['currency'] ?? '')!=='eur'
            || ($refund['charge'] ?? '')!==$charge['id'] || ($refund['payment_intent'] ?? '')!==$intent
            || ($refund['amount'] ?? null)!==$amount || !preg_match('/^re_[A-Za-z0-9]{3,76}$/D',$refund['id'] ?? '')
            || !is_int($refund['created'] ?? null) || $refund['created']<$time || $refund['created']>time())) {
            throw new DomainException('Keine eindeutig abgeschlossene Vollerstattung. Stripe-Bericht und Buchung prüfen.');
        }
        return ['reference'=>$charge['id'],'when'=>wp_date('Y-m-d\TH:i',$time,wp_timezone()),'intent'=>$intent];
    }

    public static function reconcile(int $id): array
    {
        Krone_Accounting_Profile::check(Krone_Payment_Review::background()?'generator':'settings');
        if ((!current_user_can('manage_options') && !Krone_Payment_Review::background()) || (!Krone_Accounting_Profile::live() && Krone_Accounting_Profile::mode()!=='local')) throw new DomainException('Keine Berechtigung.');
        $draft=(new Krone_Accounting_Booking_Draft())->read($id,new Krone_Accounting_Rules());
        $p=$draft['payment_review'];
        if ($p['approved']) return $draft;
        $store=new Krone_Invoice_Store();
        if (!self::eligible($p) || $draft['channel']!=='direct' || $draft['original_gross']!==$p['observed']
            || $store->correctionCase($id) || Krone_Production::nativeConflict($id)) {
            throw new DomainException('Buchung, vorhandene Belege und Zahlung bitte einzeln prüfen.');
        }
        $input=self::fetch($id,$p);
        return Krone_Payment_Review::review($id,$input+['method'=>'stripe','verified'=>'1','currency'=>'EUR',
            'hash'=>$p['hash'],'review_id'=>(string)$p['review_id']],true);
    }

    private static function fetch(int $id,array $p,bool $refunding=false): array
    {
        global $wpdb;
        $params=$wpdb->get_var($wpdb->prepare("SELECT params FROM {$wpdb->prefix}vikbooking_gpayments
            WHERE id=%d AND file='stripe' AND published=1",(int)$p['method']));
        $key=json_decode((string)$params,true)['secretkey'] ?? '';
        $live=self::keyMode($key);
        if (!defined('VIKSTRIPEVERSION') || $live===null || ($live && !Krone_Accounting_Profile::live())) {
            throw new DomainException('Aktive Stripe-Zahlungsart und zum Betriebsprofil passenden Schlüssel in VikBooking prüfen.');
        }
        if (!class_exists('Stripe\Stripe')) require_once WP_PLUGIN_DIR.'/wp-vikstripe/Stripe/Stripe.php';
        if (!\Stripe\Stripe::getVerifySslCerts()) throw new DomainException('Zertifikatsprüfung für Stripe erforderlich.');
        $http=\Stripe\HttpClient\CurlClient::instance();
        $timeouts=[$http->getTimeout(),$http->getConnectTimeout()];
        try {
            $http->setTimeout(10);
            $http->setConnectTimeout(5);
            $stripe=new \Stripe\StripeClient($key);
            $result=$stripe->checkout->sessions->all(['payment_intent'=>$p['intent'],'limit'=>2,
                'expand'=>['data.payment_intent.latest_charge']]);
            if ($result->has_more || count($result->data)!==1) throw new DomainException('Keine eindeutige Checkout-Sitzung. Stripe-Konto prüfen.');
            $refund=null;
            if ($refunding) {
                $list=$stripe->refunds->all(['payment_intent'=>$p['intent'],'limit'=>2]);
                if ($list->has_more || count($list->data)!==1) throw new DomainException('Keine einzelne Stripe-Erstattung. Verlauf manuell prüfen.');
                $refund=$list->data[0]->toArray();
                if (($refund['status'] ?? '')==='pending') throw new DomainException('Stripe-Erstattung steht noch aus. Später erneut prüfen.');
            }
            $input=self::evidence($result->data[0]->toArray(),$id,$p['intent'],$p['observed'],$refund,$live);
            $input['stripe_live']=$live;
            if ($refund) {
                $input['refund']=$refund['id'];
                $input['refunded_at']=wp_date('Y-m-d\TH:i',$refund['created'],wp_timezone());
            }
            $input['account']=$stripe->accounts->retrieve()->id;
        } catch (\Stripe\Exception\ApiConnectionException $e) {
            throw new DomainException('Stripe nicht erreichbar. Verbindung prüfen und erneut versuchen.');
        } catch (\Stripe\Exception\ApiErrorException $e) {
            throw new DomainException('Stripe-Abfrage abgelehnt. Stripe-Konto und Leserechte prüfen.');
        } finally {
            $http->setTimeout($timeouts[0]);
            $http->setConnectTimeout($timeouts[1]);
        }
        return $input;
    }

    public static function reconcileRefund(int $id): array
    {
        Krone_Invoice_Correction_Case::authorize();
        $s=Krone_Refund_Review::state($id);
        if (!empty($s['automatic_refund']) && $s['approved']) return $s;
        if (!self::refundEligible($s) || Krone_Production::nativeConflict($id)) {
            throw new DomainException('Keine eindeutige Vollstornierung. Buchung und Rückerstattung prüfen.');
        }
        $input=self::fetch($id,$s['stripe_refund'],true);
        return Krone_Refund_Review::acceptStripe($s,$input);
    }

    public static function refundEligible(array $s): bool
    {
        return (Krone_Accounting_Profile::mode()==='local' || Krone_Accounting_Profile::live()) && !empty($s['stripe_refund']) && !$s['case']
            && !$s['approved'] && !$s['failed'] && !$s['pending'] && (!$s['returned'] || $s['automatic_refund']);
    }

    public static function ajax(): void
    {
        $id=absint($_POST['booking_id'] ?? 0);
        check_ajax_referer('krone_stripe_'.$id,'nonce');
        if (!current_user_can('manage_options')) wp_send_json_error('Keine Berechtigung.',403);
        try {
            if (($_POST['kind'] ?? '')==='refund') {
                self::reconcileRefund($id);
                wp_send_json_success();
            }
            $draft=self::reconcile($id);
            if (empty($draft['payment_review']['approved'])) throw new DomainException('Stand geändert. Buchung neu öffnen.');
            wp_send_json_success();
        } catch (DomainException $e) {
            wp_send_json_error($e->getMessage());
        } catch (Throwable $e) {
            wp_send_json_error('Abgleich nicht möglich. Stripe-Konfiguration und Buchung prüfen.');
        }
    }
}
