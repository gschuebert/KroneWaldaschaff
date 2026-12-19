<?php
declare(strict_types=1);

final class Krone_Refund_Review
{
    private const LABELS = ['pending'=>'ausstehend', 'failed'=>'fehlgeschlagen', 'confirmed'=>'bestätigt'];

    private static function rows(string $sql, int $id): array
    {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare($sql, $id), ARRAY_A);
        if ($wpdb->last_error) throw new DomainException('Abgleichquelle nicht verfügbar.');
        return $rows;
    }

    public static function state(int $id, bool $lock = false): array
    {
        global $wpdb;
        $base = $wpdb->prefix;
        $tail = $lock ? ' FOR UPDATE' : '';
        $order = self::rows("SELECT * FROM {$base}vikbooking_orders WHERE id=%d{$tail}", $id)[0] ?? [];
        $ota=$order && Krone_OTA_Settlement::local($order)?Krone_OTA_Settlement::read($id):null;
        if (Krone_Accounting_Profile::live() && !Krone_Production::eligible($order)) throw new DomainException('Altbestand oder externe Buchung.');
        if (!Krone_Accounting_Profile::live() && !$ota && (!$order || !empty($order['idorderota']) || (($order['channel'] ?? '')!=='synthetic-local-test'
            && (Krone_Accounting_Profile::mode()!=='local' || !empty($order['channel']))))) throw new DomainException('Keine lokale Direktbuchung. Buchungskanal prüfen.');
        $order['chcurrency']=$order['chcurrency'] ?? '';
        if (!in_array($order['chcurrency'], ['EUR',''], true)
            || ($order['chcurrency']==='' && strtoupper(VikBooking::getCurrencyCodePp())!=='EUR')) {
            throw new DomainException('Nur lokale EUR-Buchungen zulässig.');
        }
        $history = self::rows("SELECT * FROM {$base}vikbooking_orderhistory WHERE idorder=%d ORDER BY id{$tail}", $id);
        $rooms = self::rows("SELECT * FROM {$base}vikbooking_ordersrooms WHERE idorder=%d ORDER BY id{$tail}", $id);
        $payments = self::rows("SELECT * FROM {$base}".Krone_Payment_Review::registerName($id)." WHERE booking_id=%d ORDER BY id{$tail}", $id);
        $payment = $payments[0] ?? [];
        if (count($payments)>1 || ($payment && ($payment['currency'] !== 'EUR' || $payment['status'] !== 'confirmed'
            || !in_array($payment['source'], $ota?['a4-ota']:['a4-bank','a4-cash','a4-terminal','a4-channel','a4-stripe'], true)))) {
            throw new DomainException('Kein eindeutiger A4-Zahlungseingang.');
        }
        $reviews = self::rows("SELECT id,event_message FROM {$base}krone_invoice_audit WHERE booking_id=%d AND event_type='payment_review' ORDER BY id DESC", $id);
        $proof = [];
        foreach ($reviews as $row) {
            $note = json_decode($row['event_message'],true);
            if ($payment && ($note['reference'] ?? '') === $payment['reference'] && !empty($note['amount'])) {
                $proof = $note;
                break;
            }
        }
        $paid = (int) ($payment['amount_cents'] ?? 0);
        if ($payment && Krone_Accounting_Profile::live() && ($proof['environment'] ?? '')!==(Krone_Payment_Review::registerName($id)==='krone_invoice_test_payments'?'stripe_sandbox':'production')) throw new DomainException('Produktivnachweis fehlt.');
        if ($payment && (($proof['amount'] ?? null) !== $paid || 'a4-'.$proof['method'] !== $payment['source'])) {
            throw new DomainException('Ursprünglicher Zahlungsnachweis fehlt.');
        }
        $rows = self::rows("SELECT * FROM {$base}krone_invoice_refunds WHERE booking_id=%d ORDER BY id{$tail}", $id);
        $returned = $pending = $failed = 0;
        foreach ($rows as $row) {
            if (!$payment || $row['payment_id'] !== $payment['id'] || $row['currency'] !== 'EUR'
                || !isset(self::LABELS[$row['status']])) throw new DomainException('Rückfluss widersprüchlich.');
            if ($row['status']==='confirmed') $returned += (int)$row['amount_cents'];
            elseif ($row['status']==='pending') $pending += (int)$row['amount_cents'];
            else ++$failed;
        }
        $store = new Krone_Invoice_Store();
        $case = $store->correctionCase($id);
        $doc = $case ? $store->byId((int)$case['original_id']) : $store->findByBooking($id);
        $chain = json_decode($case['snapshot'] ?? '{}',true);
        $claim = (int) ($chain['replacement']['totals']['gross'] ?? 0);
        $balance = $paid - $returned;
        $native = Krone_Accounting_Rules::decimal((string)($order['refund'] ?: '0'));
        $total = Krone_Accounting_Rules::decimal((string)$order['total']);
        $observed = Krone_Accounting_Rules::decimal((string)($order['totpaid'] ?? '0'));
        $gross = (int) ($doc['original_gross_cents'] ?? ($paid ?: $total));
        $signals = array_intersect(array_column($history,'type'), ['RF','RU']);
        $nativeRefunds = 0;
        $incoming = 0;
        $mismatch = false;
        foreach ($history as $event) {
            $data = json_decode($event['data'] ?? '{}',true);
            if ($event['type']==='RF') {
                if (!isset($data['amount_paid'])) $mismatch = true;
                else $nativeRefunds += Krone_Accounting_Rules::decimal((string)$data['amount_paid']);
            }
            if ($event['type']==='NO' && ($payment['source']??'')==='a4-channel') {
                ++$incoming;
                if (!Krone_OTA_Settlement::imported($order) || (int)$event['id']!==($proof['history']??null)
                    || Krone_Accounting_Rules::decimal((string)$event['totpaid'])!==$paid) $mismatch=true;
            }
            if (in_array($event['type'],['P0','PN','PU'],true)) {
                ++$incoming;
                if (!$payment || (int)$event['id'] !== ($proof['history'] ?? null)
                    || Krone_Accounting_Rules::decimal((string)($data['amount_paid'] ?? '0')) !== $paid
                    || (isset($data['payment_intent']) && $data['payment_intent'] !== ($proof['intent'] ?? ''))
                    || (isset($data['charge']) && $data['charge'] !== $payment['reference'])) $mismatch = true;
            }
        }
        $stop = '';
        if ((int)$order['checked'] === -1 || !in_array($order['status'],['confirmed','cancelled'],true)) {
            $stop = 'Nichtantritt oder Buchungsstatus fachlich klären.';
        } elseif ($mismatch || $incoming !== ($payment ? 1 : 0) || $nativeRefunds > $native
            || (!$payment && !empty($order['paymcount'])) || $returned+$pending > $paid || $native > $returned || ($signals && !$returned)
            || !in_array($observed, [$paid,$balance,$paid-$native],true)
            || !in_array($total, [$gross,$gross-$native,$gross-$returned],true)
            || ($paid && $paid !== $gross) || ($payment && (int)$payment['original_id'] !== (int)($doc['id'] ?? 0))) {
            $stop = 'Zahlung oder Rückerstattung widersprüchlich bzw. noch nicht nachgewiesen.';
        }
        if ($ota) {
            $stop='';
            if ($ota['guest']!==$paid || $returned+$pending>$paid || $native>$returned || $ota['difference']
                || $ota['model']==='card' || $ota['state']==='failed' || ($failed && $returned<$paid)
                || ($paid && $paid!==$gross) || ($payment && ($proof['verification']??'')!=='local_ota')
                || $ota['state']==='pending' || ($ota['model']!=='hotel' && !$paid)
                || ($payment && (int)$payment['original_id']!==(int)($doc['id']??0)))
                $stop='OTA-Nachweis, Auszahlung oder Rückerstattung prüfen.';
            if ($ota['model']!=='hotel' && ($returned || $pending || $order['status']==='cancelled'))
                $stop='Verrechnung, Rückbelastung und Provisionskorrektur durch Vermittler klären.';
            $order['ota_binding']=$ota;
        }
        $hash = hash('sha256', serialize([$order,$rooms,$history,$payments,$rows,$doc['id'] ?? null]));
        $latest = json_decode($reviews[0]['event_message'] ?? '{}',true);
        $approved = !$stop && ($latest['method'] ?? '') === 'correction' && ($latest['hash'] ?? '') === $hash
            && $latest['expires'] > Krone_Payment_Review::now();
        $rule = $approved ? $latest['rule'] : '';
        $automatic_refund=($latest['verification'] ?? '')==='stripe_refund_api' && ($latest['hash'] ?? '')===$hash;
        $stripe_refund=[];
        if ($order['status']==='cancelled' && empty($order['channel']) && (int)$order['checked']!==-1
            && $incoming===1 && array_values($signals)===['RF'] && $native>0 && $nativeRefunds===$native
            && !$total && !$observed && (int)$order['paymcount']===1 && (!$payment || $payment['source']==='a4-stripe')) {
            foreach ($history as $event) {
                if (!in_array($event['type'],['P0','PN'],true)) continue;
                $data=json_decode($event['data'] ?? '{}',true);
                if (($data['driver'] ?? '')==='stripe.php' && empty($data['damage_deposit']) && empty($data['future_usage'])
                    && preg_match('/^pi_[a-zA-Z0-9]{1,64}$/D',$data['payment_intent'] ?? '')
                    && Krone_Accounting_Rules::decimal((string)$event['total'])===$native
                    && Krone_Accounting_Rules::decimal((string)$event['totpaid'])===$native
                    && Krone_Accounting_Rules::decimal((string)($data['amount_paid'] ?? '0'))===$native) {
                    $stripe_refund=['method'=>$order['idpayment'],'intent'=>$data['payment_intent'],'observed'=>$native,
                        'history'=>(int)$event['id'],'charge'=>$data['charge'] ?? $data['latest_charge'] ?? ''];
                }
            }
        }
        $credit = max(0,$balance-$claim);
        $available = self::remaining($balance,$pending,$claim);
        $status = $pending ? 'ausstehend' : ($failed && $credit ? 'fehlgeschlagen' :
            ($returned ? ($balance ? 'teilweise erfolgt' : 'bestätigt') : ($paid ? 'noch nicht nachgewiesen' : 'kein Eingang')));
        return compact('id','payment','proof','rows','paid','returned','pending','failed','gross','balance','claim',
            'native','total','observed','signals','stop','hash','approved','rule','credit','available','status') + [
            'ota'=>$ota,'booking'=>$order['status'], 'review_id'=>(int)($reviews[0]['id'] ?? 0),
            'number'=>$doc['invoice_number'] ?? '', 'case'=>$case,'automatic_refund'=>$automatic_refund,'stripe_refund'=>$stripe_refund,
        ];
    }

    // Arithmetic only. This does not authorize a fee, a tax treatment or a payout.
    public static function remaining(int $balance,int $pending,int $approvedClaim): int
    {
        return max(0,$balance-$pending-$approvedClaim);
    }

    public static function save(int $id, array $input): array
    {
        Krone_Invoice_Correction_Case::authorize();
        if (!Krone_Payment_Review::active() || ($input['verified'] ?? '') !== '1') throw new DomainException('Nachweis prüfen.');
        $store = new Krone_Invoice_Store();
        return (new Krone_Invoice_Issuer($store))->withBookingLock($id, static function () use ($store,$id,$input) {
            global $wpdb;
            if ($wpdb->query('START TRANSACTION')===false) throw new DomainException('Register gesperrt.');
            try {
                $s = self::state($id,true);
                $rule = $input['rule'] ?? '';
                if ($rule) {
                    if ($s['stop']) throw new DomainException($s['stop']);
                    if (!empty($s['ota']) && ($s['pending'] || ($rule==='free' && $s['booking']!=='cancelled')))
                        throw new DomainException('Storno und Rückfluss klären.');
                    if (($input['hash'] ?? '') !== $s['hash'] || !preg_match(Krone_Accounting_Profile::live()?'/^(?!.*TST)[A-Z0-9][A-Z0-9._-]{3,63}$/iD':'/^TST-[A-Za-z0-9._-]{2,64}$/D',$input['evidence'] ?? '')
                        || !in_array($rule,['free','replacement'],true)
                        || ($rule==='replacement' && (!$s['number'] || $s['booking']!=='confirmed' || $s['pending']))) {
                        throw new DomainException('Gebühr, Einbehalt, Nichtantritt oder unklarer Anspruch. Fachliche Prüfung erforderlich.');
                    }
                    $case = $s['case'];
                    if ($case && (bool)$case['replacement_id'] !== ($rule==='replacement')) throw new DomainException('Belegkette widerspricht der Freigabe.');
                    $store->audit(null,$id,'payment_review',wp_json_encode([
                        'method'=>'correction','hash'=>$s['hash'],'rule'=>$rule,'evidence'=>$input['evidence'],
                        'expires'=>Krone_Payment_Review::sourceDeadline(Krone_Payment_Review::now()),
                    ]));
                } else {
                    self::record($store,$s,$input);
                }
                $result = self::state($id,true);
                if ($result['hash'] !== $s['hash'] || $result['review_id'] !== $s['review_id']) {
                    $store->audit(null,$id,'refund_summary',wp_json_encode(self::summary($result)));
                }
                if ($wpdb->query('COMMIT')===false) throw new DomainException('Abgleich fehlgeschlagen.');
                return $result;
            } catch (Throwable $e) {
                $wpdb->query('ROLLBACK');
                throw $e;
            }
        });
    }

    // Called only with verified Stripe data. No payout operations belong in this transaction.
    public static function acceptStripe(array $before,array $input): array
    {
        Krone_Invoice_Correction_Case::authorize();
        $id=$before['id'];
        $store=new Krone_Invoice_Store();
        return (new Krone_Invoice_Issuer($store))->withBookingLock($id,static function()use($id,$store,$before,$input){
            global $wpdb;
            $lock='kam_pi_'.substr(hash('sha256',$input['intent']),0,48);
            if ((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,5)',$lock))!==1) throw new DomainException('Stripe-Abgleich läuft bereits.');
            try {
                if ($wpdb->query('START TRANSACTION')===false) throw new DomainException('Register gesperrt.');
                $s=self::state($id,true);
                if ($s['hash']!==$before['hash'] || $s['review_id']!==$before['review_id']
                    || !Krone_Stripe_Review::refundEligible($s) || Krone_Production::nativeConflict($id)) {
                    throw new DomainException('Stand geändert. Buchung neu öffnen.');
                }
                $source=$s['stripe_refund'];
                $amount=$s['native'];
                if ($source['intent']!==$input['intent'] || ($source['charge'] && $source['charge']!==$input['reference'])
                    || !preg_match('/^acct_[a-zA-Z0-9]+$/D',$input['account'] ?? '')) throw new DomainException('Stripe-Zuordnung prüfen.');
                $sandbox=Krone_Accounting_Profile::live() && ($input['stripe_live'] ?? null)===false;
                if (Krone_Accounting_Profile::live() && (!is_bool($input['stripe_live'] ?? null)
                    || ($s['payment'] && $sandbox!==($s['proof']['environment']==='stripe_sandbox')))) {
                    throw new DomainException('Stripe-Umgebung stimmt nicht mit der Zahlung überein.');
                }
                if (!$s['payment']) {
                    // A guest can cancel before the first admin visit. Recover only the proven original payment.
                    $used=$wpdb->get_var($wpdb->prepare("SELECT booking_id FROM {$wpdb->prefix}krone_invoice_audit
                        WHERE event_type='payment_review' AND BINARY JSON_UNQUOTE(JSON_EXTRACT(event_message,'$.intent'))=%s LIMIT 1",$input['intent']));
                    if ($used || $wpdb->last_error || $s['number'] || $s['review_id']) throw new DomainException('Ursprüngliche Zahlung manuell zuordnen.');
                    if (!$wpdb->insert($wpdb->prefix.($sandbox?'krone_invoice_test_payments':Krone_Payment_Review::registerName()),[
                        'booking_id'=>$id,'reference'=>$input['reference'],'original_id'=>0,'amount_cents'=>$amount,
                        'currency'=>'EUR','paid_on'=>substr($input['when'],0,10),'source'=>'a4-stripe','status'=>'confirmed',
                        'confirmed_by'=>get_current_user_id(),'confirmed_at'=>gmdate('Y-m-d H:i:s')])) throw new DomainException('Zahlungsreferenz bereits vergeben.');
                    $store->audit(null,$id,'payment_review',wp_json_encode([
                        'environment'=>$sandbox?'stripe_sandbox':Krone_Accounting_Profile::mode(),'method'=>'stripe','history'=>$source['history'],'verification'=>'stripe_refund_api','expires'=>0,
                        'amount'=>$amount,'currency'=>'EUR','intent'=>$input['intent'],'reference'=>$input['reference'],
                        'account'=>$input['account'],'when'=>$input['when']]));
                    $s=self::state($id,true);
                }
                if ($s['paid']!==$amount || $s['payment']['reference']!==$input['reference']
                    || ($s['proof']['history'] ?? null)!==$source['history']) throw new DomainException('Ursprungszahlung prüfen.');
                self::record($store,$s,['reference'=>$input['refund'],'payment'=>$input['reference'],'intent'=>$input['intent'],
                    'account'=>$input['account'],'source'=>'vbo','status'=>'confirmed','hash'=>$s['hash'],
                    'when'=>$input['refunded_at'],'currency'=>'EUR','amount'=>number_format($amount/100,2,'.','')]);
                $s=self::state($id,true);
                if ($s['stop'] || $s['balance']!==0 || $s['returned']!==$amount) throw new DomainException('Rückerstattung widersprüchlich.');
                $store->audit(null,$id,'payment_review',wp_json_encode(['method'=>'correction','rule'=>'free',
                    'verification'=>'stripe_refund_api','evidence'=>$input['refund'],'hash'=>$s['hash'],
                    'expires'=>Krone_Payment_Review::sourceDeadline(Krone_Payment_Review::now())]));
                $result=self::state($id,true);
                if (!$result['approved']) throw new DomainException('Prüfstand konnte nicht bestätigt werden.');
                $store->audit(null,$id,'refund_summary',wp_json_encode(self::summary($result)));
                if ($wpdb->query('COMMIT')===false) throw new DomainException('Abgleich fehlgeschlagen.');
                return $result;
            } catch (Throwable $e) {
                $wpdb->query('ROLLBACK');
                throw $e;
            } finally {
                $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));
            }
        });
    }

    private static function record(Krone_Invoice_Store $store,array $s,array $input): void
    {
        global $wpdb;
        $p = $s['payment'];
        if (!empty($s['ota']) && ($s['ota']['model']!=='hotel' || $s['ota']['guest']!==$s['paid'])) {
            throw new DomainException('Vermittlerverrechnung oder Gastnachweis ungeklärt. Keine weitere Erstattung.');
        }
        $ref = $input['reference'] ?? '';
        $source = $input['source'] ?? '';
        $status = $input['status'] ?? '';
        $amount = Krone_Accounting_Rules::decimal($input['amount'] ?? '');
        $when = $input['when'] ?? '';
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\\TH:i',$when,wp_timezone());
        if (!$p || $p['reference'] !== ($input['payment'] ?? '') || !$amount || ($input['currency'] ?? '') !== 'EUR'
            || !isset(self::LABELS[$status]) || !$date || $date->format('Y-m-d\\TH:i') !== $when || $date->getTimestamp()>time()
            || $when < $s['proof']['when'] || $ref === $p['reference'] || preg_match('/\d{12,}/',str_replace(['-','.','_'],'',$ref))) {
            throw new DomainException('Zahlung, Betrag, Währung oder Zeitpunkt widersprüchlich.');
        }
        if ($p['source']==='a4-stripe') {
            if (!in_array($source,['vbo','dashboard'],true) || !preg_match('/^re_[A-Za-z0-9]{3,76}$/D',$ref)
                || ($input['intent'] ?? '') !== $s['proof']['intent'] || ($input['account'] ?? '') !== $s['proof']['account']) {
                throw new DomainException('Stripe-Referenz, Konto oder Intent widersprüchlich.');
            }
        } elseif ($source !== substr($p['source'],3) || !preg_match(Krone_Accounting_Profile::live()?'/^(?!.*TST)[A-Z0-9][A-Z0-9._-]{3,63}$/iD':'/^TST-[A-Za-z0-9._-]{3,70}$/D',$ref)) {
            throw new DomainException('Einzelbeleg des ursprünglichen Zahlungswegs erforderlich.');
        }
        $table = $wpdb->prefix.'krone_invoice_refunds';
        $row = ['booking_id'=>$s['id'],'payment_id'=>(int)$p['id'],'reference'=>$ref,'amount_cents'=>$amount,
            'currency'=>'EUR','source'=>$source,'occurred_at'=>$date->format('Y-m-d H:i:s')];
        $existing = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE reference=%s FOR UPDATE",$ref),ARRAY_A);
        if ($wpdb->last_error) throw new DomainException('Register nicht lesbar.');
        if ($existing) {
            // The same Stripe object may be seen both in VBO and on the dashboard.
            if ($p['source']==='a4-stripe') $row['source']=$existing['source'];
            if (array_diff_assoc($row,$existing)) throw new DomainException('Referenzkonflikt.');
            if ($existing['status']===$status) return;
            if ($existing['status']!=='pending') throw new DomainException('Endstatus widersprüchlich.');
        }
        if ($s['hash'] !== ($input['hash'] ?? '') || $amount > $s['paid']
            || (!$existing && $status!=='failed' && $amount+$s['pending']>$s['balance'])) {
            throw new DomainException('Stand geändert oder Eingang überschritten.');
        }
        $row += ['status'=>$status,'checked_by'=>get_current_user_id(),'checked_at'=>gmdate('Y-m-d H:i:s')];
        $ok = $existing ? $wpdb->update($table,$row,['id'=>$existing['id'],'status'=>'pending']) : $wpdb->insert($table,$row);
        if (!$ok) throw new DomainException('Referenz bereits vergeben.');
        $store->audit(null,$s['id'],'refund_event',wp_json_encode($row));
    }

    public static function mail(array $document): int
    {
        $s = self::state((int)$document['booking_id']);
        $case = $s['case'];
        if (!$s['approved'] || !$case || $case['state']!=='issued'
            || !in_array((int)$document['id'],[(int)$case['cancellation_id'],(int)$case['replacement_id']],true)) {
            throw new DomainException('Korrekturstand für Versand erneut prüfen.');
        }
        if ((int)$case['replacement_id']===(int)$document['id']) {
            $saved = json_decode($case['snapshot'],true);
            if ($saved['paid'] !== $s['balance']) throw new DomainException('Ersatzsaldo überholt.');
        }
        return $s['review_id'];
    }

    private static function summary(array $s): array
    {
        return array_intersect_key($s,array_flip(['id','booking','number','gross','paid','returned','pending','balance','credit','available','status','rule','claim','stop']));
    }

    public static function display(array $s): void
    {
        $money = static fn($cents)=>number_format($cents/100,2,',','.').' EUR';
        echo '<h3>Storno und Rückfluss · Buchung ' . (int)$s['id'] . '</h3><p>' . esc_html(
            $s['booking'].' · '.($s['number'] ?: 'ohne Rechnung').' · Ursprung '.$money($s['gross'])
            .' · Eingang '.$money($s['paid']).' · bestätigt zurück '.$money($s['returned'])
            .' · ausstehend '.$money($s['pending']).' · '.$s['status']
            .' · '.($s['rule']==='free' ? 'Rückzahlung erforderlich ' : 'zu klären ').$money($s['credit'])
            .' · davon nicht vorgemerkt '.$money($s['available'] ?? max(0,$s['credit']-$s['pending']))
        ) . '</p>';
        if ($s['stop']) echo '<p>'.esc_html($s['stop']).'</p>';
    }

    public static function archive(int $id): void
    {
        global $wpdb;
        $last = self::rows("SELECT event_message FROM {$wpdb->prefix}krone_invoice_audit WHERE booking_id=%d AND event_type='refund_summary' ORDER BY id DESC LIMIT 1",$id);
        if (!$last) return;
        echo '<p>Letzter dokumentierter Prüfstand</p>';
        $summary = json_decode($last[0]['event_message'],true);
        $case = (new Krone_Invoice_Store())->correctionCase($id);
        if ($case && $case['state']==='issued' && $case['replacement_id']) {
            $claim = json_decode($case['snapshot'],true)['replacement']['totals']['gross'];
            $summary['credit'] = max(0,$summary['balance']-$claim);
            $summary['available'] = self::remaining($summary['balance'],$summary['pending'],$claim);
        }
        self::display($summary);
    }

    public static function form(array $s): void
    {
        self::display($s);
        if (!empty($s['automatic_refund']) && $s['approved']) {
            echo '<p>Vollständig über Stripe erstattet. Keine erneute Auszahlung erforderlich.</p>';
            if (!$s['case']) return;
        }
        if ($s['booking']==='confirmed' && $s['returned'] && !$s['case']) {
            echo '<p>Aktive Buchung mit Rückfluss. Anspruch gesondert klären. Keine automatische Korrektur.</p>';
        }
        $store = new Krone_Invoice_Store();
        foreach (['cancellation_id'=>'Storno','replacement_id'=>'Ersatz'] as $key=>$label) {
            if (!empty($s['case'][$key])) echo '<p>'.esc_html($label.' '.$store->byId((int)$s['case'][$key])['invoice_number']).'</p>';
        }
        $eur=static fn($amount)=>number_format($amount/100,2,',','.').' €';
        echo '<p>'.esc_html('VikBooking · Gesamt '.$eur($s['total']).' · Bezahlt '.$eur($s['observed']).' · Erstattet '.$eur($s['native'])).'</p>';
        foreach ($s['rows'] as $row) echo '<p>'.esc_html($row['reference'].' · '.$row['source'].' · '.$row['amount_cents'].' Cent · '.self::LABELS[$row['status']]
            .' · '.$row['occurred_at'].' · Prüfer #'.$row['checked_by']).'</p>';
        echo '<form method="post">';
        wp_nonce_field('krone_accounting_admin');
        echo '<input type="hidden" name="booking_id" value="'.$s['id'].'"><input type="hidden" name="hash" value="'.esc_attr($s['hash']).'">
            <label><input type="checkbox" name="verified" value="1" required> Nachweis, Konto, Zahlungsstand und Zuordnung geprüft</label>';
        if ($s['payment']) {
            $p = $s['payment'];
            echo '<p>Ursprung <input name="payment" readonly value="'.esc_attr($p['reference']).'">';
            if ($p['source']==='a4-stripe') {
                echo '<input name="account" readonly value="'.esc_attr($s['proof']['account']).'"><input name="intent" readonly value="'.esc_attr($s['proof']['intent']).'">
                    <select name="source"><option value="dashboard">Stripe Dashboard</option><option value="vbo">VBO Stripe</option></select>';
            } else echo '<input readonly name="source" value="'.esc_attr(substr($p['source'],3)).'">';
            echo '<br>Rückfluss-ID <input name="reference"> EUR <input name="amount" size="8"><input type="hidden" name="currency" value="EUR">
                Zeitpunkt <input type="datetime-local" name="when"><select name="status"><option value="">Status wählen</option>';
            foreach (self::LABELS as $key=>$label) echo '<option value="'.$key.'">'.$label.'</option>';
            echo '</select> <button class="button" name="krone_accounting_action" value="refund">Nachweis speichern</button></p>';
        }
        echo '<p>Anspruch und Periode geprüft · Nachweis <input name="rule_evidence" placeholder="Belegreferenz">
            <select name="decision"><option value="">Gebühr / No-Show gesperrt</option><option value="free">Vollständiger Anspruchswegfall</option>
            <option value="replacement">Genehmigte Leistungskorrektur</option></select>
            <button class="button" name="krone_accounting_action" value="decision">Prüfung bestätigen</button></p></form>';
        echo $s['approved'] ? '<p>Stand geprüft. Belegkorrektur gesondert im Archiv bestätigen.</p>' : '<p>Keine aktuelle Freigabe. Gebühren und Nichtantritt fachlich klären.</p>';
    }
}
