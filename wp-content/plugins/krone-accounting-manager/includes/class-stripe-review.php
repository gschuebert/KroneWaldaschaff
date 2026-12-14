<?php
declare(strict_types=1);

final class Krone_Stripe_Review
{
    public static function eligible(array $p): bool
    {
        return Krone_Accounting_Profile::mode()==='local' && !$p['approved'] && !$p['hard_stop']
            && in_array($p['event'],['P0','PN'],true) && $p['observed']>0
            && !empty($p['intent']) && in_array($p['reason'],['Noch nicht geprüft','Freigabe abgelaufen oder Register geändert'],true);
    }

    public static function evidence(array $session,int $id,string $intent,int $amount): array
    {
        $pi=$session['payment_intent'] ?? [];
        $charge=$pi['latest_charge'] ?? [];
        if (($session['livemode'] ?? null)!==false || ($pi['livemode'] ?? null)!==false || ($charge['livemode'] ?? null)!==false
            || ($session['mode'] ?? '')!=='payment' || ($session['metadata']['booking_id'] ?? '')!==(string)$id
            || ($pi['id'] ?? '')!==$intent || ($charge['payment_intent'] ?? '')!==$intent
            || !preg_match('/^ch_[a-zA-Z0-9]+$/D',$charge['id'] ?? '')) {
            throw new DomainException('Stripe-Zahlung nicht eindeutig zugeordnet. Buchungsnummer und Sandbox-Konto prüfen.');
        }
        if (($session['status'] ?? '')!=='complete' || ($session['payment_status'] ?? '')!=='paid'
            || ($pi['status'] ?? '')!=='succeeded' || ($charge['status'] ?? '')!=='succeeded'
            || ($charge['paid'] ?? null)!==true || ($charge['captured'] ?? null)!==true
            || ($pi['amount_capturable'] ?? null)!==0) {
            throw new DomainException('Einzug noch nicht bestätigt. Zahlungsstatus in Stripe prüfen und später erneut abgleichen.');
        }
        if (($charge['refunded'] ?? null)!==false || ($charge['amount_refunded'] ?? null)!==0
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
        return ['reference'=>$charge['id'],'when'=>wp_date('Y-m-d\TH:i',$time,wp_timezone()),'intent'=>$intent];
    }

    public static function reconcile(int $id): array
    {
        global $wpdb;
        Krone_Accounting_Profile::check('settings');
        if (!current_user_can('manage_options') || Krone_Accounting_Profile::mode()!=='local') throw new DomainException('Nur lokale Administration.');
        $draft=(new Krone_Accounting_Booking_Draft())->read($id,new Krone_Accounting_Rules());
        $p=$draft['payment_review'];
        if ($p['approved']) return $draft;
        $store=new Krone_Invoice_Store();
        if (!self::eligible($p) || $draft['channel']!=='direct' || $draft['original_gross']!==$p['observed']
            || $store->correctionCase($id) || Krone_Production::nativeConflict($id)) {
            throw new DomainException('Buchung, vorhandene Belege und Zahlung bitte einzeln prüfen.');
        }
        $params=$wpdb->get_var($wpdb->prepare("SELECT params FROM {$wpdb->prefix}vikbooking_gpayments
            WHERE id=%d AND file='stripe' AND published=1",(int)$p['method']));
        $key=json_decode((string)$params,true)['secretkey'] ?? '';
        if (!defined('VIKSTRIPEVERSION') || !is_string($key) || !preg_match('/^[sr]k_test_[a-zA-Z0-9]+$/D',$key)) {
            throw new DomainException('Aktive Stripe-Zahlungsart und Sandbox-Schlüssel in VikBooking prüfen.');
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
            $input=self::evidence($result->data[0]->toArray(),$id,$p['intent'],$p['observed']);
            $input['account']=$stripe->accounts->retrieve()->id;
        } catch (\Stripe\Exception\ApiConnectionException $e) {
            throw new DomainException('Stripe nicht erreichbar. Verbindung prüfen und erneut versuchen.');
        } catch (\Stripe\Exception\ApiErrorException $e) {
            throw new DomainException('Stripe-Abfrage abgelehnt. Sandbox-Konto und Leserechte prüfen.');
        } finally {
            $http->setTimeout($timeouts[0]);
            $http->setConnectTimeout($timeouts[1]);
        }
        return Krone_Payment_Review::review($id,$input+['method'=>'stripe','verified'=>'1','currency'=>'EUR',
            'hash'=>$p['hash'],'review_id'=>(string)$p['review_id']],true);
    }

    public static function ajax(): void
    {
        $id=absint($_POST['booking_id'] ?? 0);
        check_ajax_referer('krone_stripe_'.$id,'nonce');
        if (!current_user_can('manage_options')) wp_send_json_error('Keine Berechtigung.',403);
        try {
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
