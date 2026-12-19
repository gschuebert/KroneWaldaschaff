<?php
declare(strict_types=1);

final class Krone_Payment_Review
{
    // The separate correction workflow still uses sourceDeadline().
    public static function now(): int
    {
        return Krone_Accounting_Profile::cliTest() && wp_get_environment_type()==='local'
            ? (int)apply_filters('krone_test_review_time',time()) : time();
    }

    public static function sourceDeadline(int $checked): int
    {
        return (new DateTimeImmutable('@'.$checked))->setTimezone(wp_timezone())
            ->modify('tomorrow midnight')->getTimestamp();
    }
    private const STOP = [
        'failed'=>'Zahlung fehlgeschlagen', 'requires_payment_method'=>'Zahlung fehlgeschlagen',
        'pending'=>'Zahlung ausstehend', 'processing'=>'Zahlung ausstehend',
        'authorized'=>'Nur autorisiert', 'requires_capture'=>'Nur autorisiert',
        'setup'=>'Setup ohne Einzug', 'refunded'=>'Erstattung ungeklärt',
        'conflict'=>'Widersprüchliche Zahlungsinformationen',
    ];

    public static function active(): bool
    {
        return in_array(Krone_Accounting_Profile::mode(),['local','production'],true);
    }

    private static function rows(string $sql, int $id): array
    {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare($sql, $id), ARRAY_A);
        if ($wpdb->last_error) throw new DomainException('Zahlungsquelle nicht verfügbar.');
        return $rows;
    }

    public static function registerName(int $booking=0): string
    {
        // Once reconciled, keep a sandbox transaction in its original register across key changes.
        if ($booking && Krone_Accounting_Profile::live()) {
            global $wpdb;
            if (self::rows("SELECT id FROM {$wpdb->prefix}krone_invoice_test_payments WHERE booking_id=%d AND source='a4-stripe' LIMIT 1",$booking)) {
                return 'krone_invoice_test_payments';
            }
        }
        return Krone_Accounting_Profile::live()?'krone_invoice_payments':'krone_invoice_test_payments';
    }

    public static function inspect(array $draft): array
    {
        global $wpdb;
        $id = (int) $draft['booking_id'];
        $base = $wpdb->prefix;
        $order = self::rows("SELECT * FROM {$base}vikbooking_orders WHERE id=%d", $id)[0] ?? null;
        if (!$order) throw new DomainException('Buchung fehlt.');
        $history = self::rows("SELECT * FROM {$base}vikbooking_orderhistory WHERE idorder=%d ORDER BY id", $id);
        $refunds = self::rows("SELECT id FROM {$base}krone_invoice_refunds WHERE booking_id=%d", $id);
        $register=self::registerName($id);
        $payments = self::rows("SELECT * FROM {$base}{$register} WHERE booking_id=%d ORDER BY id", $id);
        $audit = self::rows("SELECT * FROM {$base}krone_invoice_audit WHERE booking_id=%d AND event_type='payment_review' ORDER BY id DESC LIMIT 1", $id)[0] ?? [];
        $last = json_decode($audit['event_message'] ?? '{}', true);
        $gross = $draft['original_gross'];
        $paid = $draft['paid_observed'];
        $stop = '';
        $events = [];
        $refund = $refunds || (float) $order['refund'] != 0;
        foreach ($history as $row) {
            if (in_array($row['type'], ['RF','RU'], true)) $refund = true;
            if (in_array($row['type'], ['P0','PN','PU'], true)) $events[] = $row;
        }
        $event = $events[0] ?? [];
        $data = json_decode($event['data'] ?? '{}', true);
        $malformed = !is_array($data);
        if ($malformed) $data = [];
        foreach (['payment_intent','charge','latest_charge','currency','amount_paid','status','payment_status'] as $field) {
            if (isset($data[$field]) && !is_scalar($data[$field])) {
                $malformed = true;
                unset($data[$field]);
            }
        }
        $type = $event['type'] ?? '';
        $intent = (string) ($data['payment_intent'] ?? '');
        $charge = (string) ($data['charge'] ?? $data['latest_charge'] ?? '');
        $status = strtolower((string) ($data['status'] ?? $data['payment_status'] ?? ''));
        $imported=Krone_OTA_Settlement::imported($order);
        // Channel Manager records a prepaid reservation as NO without a separate PU.
        if ($imported && $paid && !$events) {
            $imports=array_values(array_filter($history,static fn($h)=>$h['type']==='NO'));
            if (count($imports)===1 && Krone_Accounting_Rules::decimal((string)($imports[0]['totpaid']??'0'))===$paid
                && Krone_Accounting_Rules::decimal((string)($imports[0]['total']??'0'))===$gross) {
                $event=$imports[0];
                $type='NO';
            }
        }
        $offline=false;
        if ($order['totpaid']===null && (Krone_Accounting_Profile::mode()==='local' || Krone_Accounting_Profile::live()) && ($imported || $draft['channel']==='direct')) {
            $method=self::rows("SELECT file FROM {$base}vikbooking_gpayments WHERE id=%d",(int)$order['idpayment']);
            $offline=empty($order['idpayment']) || in_array($method[0]['file'] ?? '',['bank_transfer','offline_credit_card'],true);
        }
        if ($draft['currency'] !== 'EUR' || $gross <= 0 || $draft['status'] !== 'calculated'
            || (!$imported && (!in_array($draft['channel'], ['direct','synthetic-local-test'], true) || !empty($order['idorderota']))) || ($order['totpaid']===null && (!$offline
                || $events || !empty($order['paymcount']) || !empty($order['paymentlog'])))
            || Krone_Accounting_Rules::decimal((string) $order['total']) !== $gross
            || Krone_Accounting_Rules::decimal((string) ($order['totpaid'] ?? '0')) !== $paid) {
            $stop = 'Buchung, Währung oder Leistungsstand ungeklärt';
        } elseif (count($events) > 1 || ($paid && !$event) || (int) $order['paymcount'] > 1) {
            $stop = 'Kein eindeutiger VBO-Einzelvorgang';
        } elseif ($event && ($malformed || Krone_Accounting_Rules::decimal((string) $event['totpaid']) !== $paid
            || Krone_Accounting_Rules::decimal((string) $event['total']) !== $gross
            || ($paid && $type!=='NO' && !isset($data['amount_paid']))
            || (isset($data['amount_received']) && (string) $data['amount_received'] !== (string) $paid)
            || (isset($data['amount_captured']) && (string) $data['amount_captured'] !== (string) $paid)
            || (isset($data['amount_paid']) && Krone_Accounting_Rules::decimal((string) $data['amount_paid']) !== $paid)
            || strtoupper($data['currency'] ?? 'EUR') !== 'EUR' || !empty($data['damage_deposit']))) {
            $stop = self::STOP['conflict'];
        } elseif (strpos($intent, 'seti_') === 0 || !empty($data['future_usage'])) {
            $stop = self::STOP['setup'];
        } elseif ($status !== '' && !in_array($status, ['paid','succeeded'], true)) {
            $stop = self::STOP[$status] ?? self::STOP['conflict'];
        } elseif (isset($data['payment_status']) && $data['payment_status'] !== 'paid') {
            $stop = self::STOP['conflict'];
        } elseif (isset($data['captured']) && $data['captured'] !== true) {
            $stop = self::STOP['authorized'];
        } elseif ($type && !in_array($type,['PU','NO'],true) && (($data['driver'] ?? '') !== 'stripe.php'
            || !preg_match('/^pi_[a-zA-Z0-9]+$/D', $intent) || empty($data['amount_paid']) || !$paid)) {
            $stop = 'Stripe-Einzug nicht eindeutig zugeordnet';
        } elseif (!$paid && ($intent || $charge || $status || !empty($order['paymcount']))) {
            $stop = 'Nullstand widersprüchlich';
        }
        if ($refund || !empty($data['refunded']) || !empty($data['amount_refunded'])) $stop = self::STOP['refunded'];
        if ((int)$order['checked'] === -1) $stop = 'Nichtantritt fachlich klären.';
        $ota=null;
        if (Krone_OTA_Settlement::local($order)) {
            try {
                $ota=Krone_OTA_Settlement::read($id);
                $stop=$ota['stop'];
                if ($refund || $draft['status']!=='calculated' || $draft['currency']!=='EUR'
                    || $ota['gross']!==$gross || $ota['received']!==$paid) $stop='Leistung oder Rückerstattung prüfen.';
                $paid=$ota['guest'];
                $type='OTA';
                $intent=$charge='';
            } catch (DomainException $e) { $stop=$e->getMessage(); }
        }
        $live=Krone_Accounting_Profile::live();
        $sandbox=false;
        if ($live) {
            if (!Krone_Production::eligible($order)) $stop='Altbestand oder externe Buchung';
            elseif ($intent || $charge || ($type && !in_array($type,['PU','NO'],true)) || ($data['driver'] ?? '')==='stripe.php' || (!$imported && !empty($order['idpayment']))) {
                $driver=self::rows("SELECT file,params,published FROM {$base}vikbooking_gpayments WHERE id=%d",(int)$order['idpayment']);
                $file=$driver[0]['file'] ?? '';
                if ($file==='stripe' || $intent || $charge || ($type && !in_array($type,['PU','NO'],true)) || ($data['driver'] ?? '')==='stripe.php') {
                    $key=json_decode($driver[0]['params'] ?? '',true)['secretkey'] ?? '';
                    $keyMode=Krone_Stripe_Review::keyMode($key);
                    $sandbox=$keyMode===false;
                    if ($file!=='stripe' || empty($driver[0]['published']) || !is_string($key)
                        || $keyMode===null || !$intent || !in_array($type,['P0','PN'],true)) {
                        $stop='Stripe-Zahlungsart oder Zahlungsbestätigung in VikBooking unvollständig.';
                    }
                } elseif (!$file || stripos($file,'stripe')!==false) $stop='Zahlungsart prüfen.';
            }
        }
        if ($live && $payments && $sandbox!==($register==='krone_invoice_test_payments')) {
            $sandbox=$register==='krone_invoice_test_payments';
            $stop='Die vorhandene Zahlung stammt aus einer anderen Stripe-Umgebung.';
        }
        $payment = $payments[0] ?? [];
        if ($ota && $payment && $payment['source']!=='a4-ota') $stop=self::STOP['conflict'];
        if (!empty($payment['original_id'])) {
            $document = (new Krone_Invoice_Store())->findByBooking($id);
            if ((int) ($document['id'] ?? 0) !== (int) $payment['original_id']) $stop = self::STOP['conflict'];
        }
        if (count($payments) > 1 || ($payment && ($payment['currency'] !== 'EUR'
            || $payment['status'] !== 'confirmed' || (int) $payment['amount_cents'] !== $paid
            || strpos($payment['source'], 'a4-') !== 0))) $stop = self::STOP['conflict'];
        $hash = hash('sha256', serialize($ota?[$draft,$order,$history,$ota]:[$draft, $order, $history]));
        // Keep matching historic approvals byte-for-byte. New reviews ignore unrelated
        // history entries (e.g. check-in) but bind the priced draft and payment events.
        if ($live && ($last['hash'] ?? '')!==$hash) {
            $fields=array_intersect_key($order,array_flip(['id','idpayment','paymcount','paymentlog',
                'total','totpaid','refund','chcurrency','channel','idorderota','status']));
            $financial=array_values(array_filter($history,static fn($h)=>in_array($h['type'],['NO','P0','PN','PU','RF','RU'],true)));
            $hash=hash('sha256',serialize(['payment-v2',$draft,$fields,$financial]));
        }
        $current = ($last['hash'] ?? '') === $hash;
        $confirmed = (int) ($payment['amount_cents'] ?? 0);
        $valid = $current && !$stop && !empty($last['expires'])
            && ($last['register'] ?? '') === self::registerHash($payments)
            && ($last['method'] ?? '') === ($paid ? substr($payment['source'] ?? '', 3) : 'open')
            && $confirmed === $paid && (!$paid || $paid === $gross);
        if ($live && (($last['environment'] ?? '')!==($sandbox?'stripe_sandbox':'production') || !in_array($last['method'] ?? '',['cash','terminal','open','stripe','channel'],true)
            || (($last['method'] ?? '')==='stripe' && ($last['verification'] ?? '')!==($sandbox?'stripe_sandbox_api':'stripe_live_api')))) $valid=false;
        if ($sandbox && ($last['method'] ?? '')!=='stripe') $valid=false;
        $reason = $stop ?: ($paid && $paid !== $gross ? ($paid < $gross ? 'Ungeplante Teilzahlung' : 'Überzahlung') : '');
        if (!$reason && !$valid) {
            $reason = !$audit ? 'Noch nicht geprüft' : (!$current ? 'Stand geändert' :
                (self::STOP[$last['method']] ?? 'Zahlungsregister geändert'));
        }
        return [
            ...($sandbox?['stripe_sandbox'=>true]:[]),
            ...($live?['environment'=>$last['environment'] ?? '', 'paid_on'=>$payment['paid_on'] ?? null]:[]),
            ...($ota?['ota'=>$ota]:[]),
            'hash'=>$hash, 'method'=>$order['idpayment'] ?: 'keine Auswahl', 'event'=>$type,
            'history_id'=>(int) ($event['id'] ?? 0), 'intent'=>$intent, 'charge'=>$charge,
            'history_time'=>$event['dt'] ?? '', 'native_status'=>$status,
            'observed'=>$paid, 'confirmed'=>$confirmed, 'due'=>max(0, $gross-$confirmed),
            'reference'=>$payment['reference'] ?? ($live?($last['reference'] ?? ''):''), 'hard_stop'=>$stop,
            'source'=>$payment['source'] ?? '', 'when'=>$last['when'] ?? '', 'account'=>$last['account'] ?? '',
            'reason'=>$reason, 'approved'=>$valid, 'review_id'=>(int) ($audit['id'] ?? 0),
            'checked_at'=>$audit['created_at'] ?? '', 'expires'=>$last['expires'] ?? 0,
        ];
    }

    private static function registerHash(array $rows): string
    {
        // The invoice ID is assigned only after number reservation.
        foreach ($rows as &$row) unset($row['original_id']);
        return hash('sha256', serialize($rows));
    }

    public static function guard(array $draft): void
    {
        if (!self::active()) return;
        $review = $draft['payment_review'] ?? [];
        if (empty($review['approved']) || empty($review['expires'])) {
            throw new DomainException('Zahlungsprüfung gesperrt. ' . ($review['reason'] ?? 'Nachweis fehlt.'));
        }
    }

    public static function background(): bool
    {
        return Krone_Accounting_Profile::live() && Krone_Invoice_Automation::generating()
            && (Krone_Invoice_Automation::manual() || Krone_Invoice_Automation::scheduled('issue'));
    }

    public static function reconcileScheduled(int $id): bool
    {
        if (!self::background() || !Krone_Invoice_Automation::canStart()) return false;
        $store=new Krone_Invoice_Store();
        if ($store->findByBooking($id) || $store->correctionCase($id) || Krone_Production::nativeConflict($id)) return false;
        $p=self::read($id)['payment_review'];
        if ($p['approved'] || $p['hard_stop'] || $p['review_id'] || $p['reason']!=='Noch nicht geprüft') return false;
        if (Krone_Stripe_Review::eligible($p)) {
            $result=Krone_Stripe_Review::reconcile($id);
        } elseif ($p['event']==='NO') {
            $result=self::review($id,['method'=>'channel','hash'=>$p['hash'],'review_id'=>'0'],true);
        } else {
            return false;
        }
        return !empty($result['payment_review']['approved']);
    }

    public static function review(int $id, array $input, bool $automatic=false): array
    {
        $scheduled=$automatic && self::background();
        Krone_Accounting_Profile::check($scheduled?'generator':'settings');
        if (!self::active() || (!$scheduled && !current_user_can('manage_options'))) throw new DomainException('Keine Prüfrechte.');
        return (new Krone_Invoice_Issuer())->withBookingLock($id, static function () use ($id, $input, $automatic) {
            global $wpdb;
            $draft = self::read($id);
            $state = $draft['payment_review'];
            $method = $input['method'] ?? '';
            if (!hash_equals($state['hash'], $input['hash'] ?? '')) throw new DomainException('Stand geändert.');
            if (isset($input['review_id']) && (string) $state['review_id'] !== $input['review_id']) {
                throw new DomainException('Zwischenzeitlich neu geprüft. Buchung neu laden.');
            }
            $note = ['hash'=>$state['hash'], 'method'=>$method, 'expires'=>0, 'history'=>$state['history_id']];
            $store = new Krone_Invoice_Store();
            if ($automatic && $method==='channel') {
                if (!self::background() || !Krone_OTA_Settlement::bookingCom($draft['channel']) || $state['event']!=='NO' || $state['review_id'] || $state['reason']!=='Noch nicht geprüft'
                    || $state['observed']!==$draft['original_gross'] || $store->findByBooking($id)
                    || $store->correctionCase($id) || Krone_Production::nativeConflict($id)) {
                    throw new DomainException('Importzahlung nicht eindeutig.');
                }
                // NO records when VikBooking observed the payment, not a separate bank transaction.
                $at=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$state['history_time'],new DateTimeZone('UTC'));
                if (!$at || $at->format('Y-m-d H:i:s')!==$state['history_time'] || $at->getTimestamp()>time()) {
                    throw new DomainException('Zeitpunkt des Zahlungsimports prüfen.');
                }
                $input['when']=wp_date('Y-m-d\TH:i',$at->getTimestamp(),wp_timezone());
                $input['reference']='VBO-'.$id.'-'.$state['history_id'];
                $input['verified']='1';
                $input['currency']='EUR';
                $note['verification']='vbo_channel_import';
            } elseif ($automatic) {
                if ($method!=='stripe' || !Krone_Stripe_Review::eligible($state) || $store->correctionCase($id)
                    || Krone_Production::nativeConflict($id)) throw new DomainException('Stand geändert. Buchung neu öffnen.');
                if (Krone_Accounting_Profile::live() && ($input['stripe_live'] ?? null)!==empty($state['stripe_sandbox'])) {
                    throw new DomainException('Stripe-Umgebung geändert. Abgleich wiederholen.');
                }
                $note['verification']=!empty($input['stripe_live'])?'stripe_live_api':'stripe_sandbox_api';
            }
            if (isset(self::STOP[$method])) {
                $store->audit(null, $id, 'payment_review', wp_json_encode($note));
                return self::read($id);
            }
            if ($state['hard_stop']) throw new DomainException($state['hard_stop']);
            $amount = $state['observed'];
            $ref = trim($input['reference'] ?? '');
            $when = $input['when'] ?? '';
            $ota=$state['ota']??null;
            if ($ota) {
                if ($automatic || $method!=='ota') throw new DomainException('Lokalen OTA-Nachweis bestätigen.');
                $method=$amount?'ota':'open';
                $ref='TST-OTA-'.$id;
                $when=$state['when'] ?: wp_date('Y-m-d\\TH:i');
                $note['method']=$method;
                $note['verification']='local_ota';
            }
            if (Krone_Accounting_Profile::staging() && $method==='bank') throw new DomainException('Banküberweisung wird nicht angeboten.');
            if (Krone_Accounting_Profile::live()) {
                Krone_Accounting_Profile::check('invoice');
                if (!$automatic && (!in_array($method,['open','cash','terminal','channel'],true) || stripos($ref,'TST')!==false)) throw new DomainException('Nur reale Kassen- und Terminalbelege oder geprüfter Nullstand.');
                $note['environment']=!empty($state['stripe_sandbox'])?'stripe_sandbox':'production';
            }
            $stripe = $method === 'stripe';
            if ($stripe && $ref==='') throw new DomainException('Für den manuellen Abgleich die Charge-ID (ch_…) aus dem Stripe-Bericht eintragen.');
            if ($stripe && ($input['verified'] ?? '')!=='1') throw new DomainException('Stripe-Bericht mit der Buchung vergleichen und die Quellenprüfung bestätigen.');
            if ((!$ota && !in_array($method, ['open','stripe','bank','cash','terminal','channel'], true))
                || ($method === 'open') !== ($amount === 0)
                || ($input['verified'] ?? '') !== '1' || ($input['currency'] ?? '') !== 'EUR'
                || !preg_match('/^[A-Za-z][A-Za-z0-9_.-]{4,79}$/D', $ref)
                || preg_match('/[0-9]{12,}/', preg_replace('/[._-]/', '', $ref))
                || (!$stripe && (preg_match('/^(ch|pi)_/i', $ref) || $state['intent'] || $state['charge']
                    || ($amount && !$ota && ($method==='channel' ? $state['event']!=='NO' : $state['event']!=='PU')) || ($method==='channel' && !$amount)))) throw new DomainException('Einzelnachweis oder Quellenprüfung fehlt.');
            if ($amount) {
                $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $when, wp_timezone());
                if (!$date || $date->format('Y-m-d\TH:i') !== $when || $date->getTimestamp() > time()) {
                    throw new DomainException('Zahlungszeitpunkt prüfen.');
                }
            }
            if ($stripe) {
                $intent = $input['intent'] ?? '';
                $account = $input['account'] ?? '';
                if (!preg_match('/^ch_[A-Za-z0-9]+$/D', $ref) || !preg_match('/^acct_[A-Za-z0-9]{1,64}$/D', $account)
                    || !preg_match('/^pi_[A-Za-z0-9]{1,64}$/D', $intent)
                    || preg_match('/[0-9]{12,}/', $account . ' ' . $intent)
                    || ($state['intent'] && $intent !== $state['intent'])
                    || ($state['charge'] && $ref !== $state['charge'])
                    || (!$state['intent'] && ($state['event'] !== 'PU' || ($input['report_booking'] ?? '') !== (string) $id))) {
                    throw new DomainException('Stripe-Bericht ohne eindeutigen Buchungsbezug.');
                }
                $note += compact('intent','account');
            }
            $note += ['reference'=>$ref, 'when'=>$amount ? $when : '', 'amount'=>$amount, 'currency'=>'EUR'];
            $table = $wpdb->prefix . (!empty($state['stripe_sandbox'])?'krone_invoice_test_payments':self::registerName($id));
            $doc = $store->findByBooking($id);
            // Charge uniqueness is enforced by the register. Serialize the secondary Intent check too.
            $lock = $stripe ? 'kam_pi_' . substr(hash('sha256', $intent), 0, 48) : '';
            if ($lock && (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock)) !== 1) {
                throw new DomainException('Stripe-Abgleich läuft bereits.');
            }
            try {
                if ($wpdb->query('START TRANSACTION') === false) throw new DomainException('Register gesperrt.');
                if ($stripe) {
                    $used = $wpdb->get_var($wpdb->prepare(
                        "SELECT booking_id FROM {$wpdb->prefix}krone_invoice_audit
                         WHERE event_type='payment_review' AND booking_id<>%d
                         AND BINARY JSON_UNQUOTE(JSON_EXTRACT(event_message,'$.intent'))=%s LIMIT 1", $id, $intent
                    ));
                    if ($used || $wpdb->last_error) throw new DomainException('Intent-Konflikt.');
                }
                $rows = self::rows("SELECT * FROM {$table} WHERE booking_id=%d ORDER BY id FOR UPDATE", $id);
                if ($amount && !$rows) {
                    $ok = $wpdb->query($wpdb->prepare("INSERT INTO {$table}
                        (reference,booking_id,original_id,amount_cents,currency,paid_on,source,status,confirmed_by,confirmed_at)
                        VALUES (%s,%d,%d,%d,'EUR',%s,%s,'confirmed',%d,%s) ON DUPLICATE KEY UPDATE id=id",
                        $ref,$id,$doc['id'] ?? 0,$amount,substr($when,0,10),'a4-'.$method,get_current_user_id(),gmdate('Y-m-d H:i:s')));
                    if ($ok === false) throw new DomainException('Registerkonflikt.');
                    $rows = self::rows("SELECT * FROM {$table} WHERE booking_id=%d ORDER BY id FOR UPDATE", $id);
                }
                if ($amount && (count($rows) !== 1 || $rows[0]['reference'] !== $ref || $rows[0]['source'] !== 'a4-'.$method
                    || (int) $rows[0]['amount_cents'] !== $amount || $rows[0]['currency'] !== 'EUR'
                    || $rows[0]['paid_on'] !== substr($when,0,10))) throw new DomainException('Referenzkonflikt.');
                if (!$amount && $rows) throw new DomainException('Zahlung vorhanden.');
                $note['register'] = self::registerHash($rows);
                $previous = self::rows("SELECT event_message FROM {$wpdb->prefix}krone_invoice_audit WHERE booking_id=%d AND event_type='payment_review' ORDER BY id DESC", $id);
                foreach ($previous as $entry) {
                    $old = json_decode($entry['event_message'], true);
                    if ($amount && !empty($old['amount']) && (
                        ($old['account'] ?? '') !== ($note['account'] ?? '') || ($old['intent'] ?? '') !== ($note['intent'] ?? '')
                        || $old['when'] !== $when)) throw new DomainException('Nachweis widerspricht dem Register.');
                }
                $latest = json_decode($previous[0]['event_message'] ?? '{}', true);
                if (!empty($latest['expires'])) {
                    $note['expires'] = $latest['expires'];
                }
                if ($note !== $latest) {
                    // Positive legacy timestamps remain valid while both hashes match.
                    $note['expires'] = PHP_INT_MAX;
                    $store->audit($doc ? (int) $doc['id'] : null, $id, 'payment_review', wp_json_encode($note, JSON_THROW_ON_ERROR));
                }
                if ($wpdb->query('COMMIT') === false) throw new DomainException('Abgleich fehlgeschlagen.');
            } catch (Throwable $e) {
                $wpdb->query('ROLLBACK');
                throw $e;
            } finally {
                if ($lock) $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
            }
            return self::read($id);
        });
    }

    private static function read(int $id): array
    {
        return (new Krone_Accounting_Booking_Draft())->read($id, new Krone_Accounting_Rules());
    }

    public static function bind(int $booking, int $document): void
    {
        global $wpdb;
        if (!self::active()) return;
        $table = $wpdb->prefix . self::registerName($booking);
        if ($wpdb->update($table, ['original_id'=>$document], ['booking_id'=>$booking,'original_id'=>0]) === false) {
            throw new DomainException('Zahlungszuordnung fehlgeschlagen.');
        }
        foreach (self::rows("SELECT original_id FROM {$table} WHERE booking_id=%d", $booking) as $row) {
            if ((int) $row['original_id'] !== $document) throw new DomainException('Zahlung bereits zugeordnet.');
        }
    }

    public static function mail(array $document): int
    {
        if (!self::active()) return 0;
        if ($document['document_type'] !== 'invoice' || !empty($document['original_document_id'])) return Krone_Refund_Review::mail($document);
        $saved = json_decode($document['draft_snapshot'], true);
        $draft = self::read((int) $document['booking_id']);
        self::guard($draft);
        if (($saved['payment_review']['hash'] ?? '') !== $draft['payment_review']['hash']) {
            throw new DomainException('Belegstand für den Versand ungeklärt.');
        }
        return $draft['payment_review']['review_id'];
    }

    public static function form(array $draft): void
    {
        $p = $draft['payment_review'];
        $money = static fn($cents) => number_format($cents/100, 2, ',', '.') . ' EUR';
        if (isset($p['ota']) || (!Krone_Accounting_Profile::live() && !in_array($draft['channel']??'',['direct','synthetic-local-test'],true))) {
            echo '<h3>OTA-Abgleich · '.esc_html($p['reason'] ?: 'Geprüft').'</h3>';
            if (!$p['hard_stop'] && !$p['approved'] && !Krone_Accounting_Profile::reason('settings')) {
                $customer=VikBooking::getCPinInstance()->getCustomerFromBooking((int)$draft['booking_id']);
                echo '<p>Rechnung an '.esc_html(implode(' ',array_intersect_key((array)$customer,
                    array_flip(['first_name','last_name','address','zip','city'])))).'</p>';
                echo '<form method="post">';
                wp_nonce_field('krone_accounting_admin');
                foreach (['booking_id'=>$draft['booking_id'],'krone_accounting_action'=>'payment','method'=>'ota','currency'=>'EUR',
                    'hash'=>$p['hash'],'review_id'=>$p['review_id']] as $name=>$value)
                    echo '<input type="hidden" name="'.$name.'" value="'.esc_attr((string)$value).'">';
                echo '<label><input type="checkbox" required name="verified" value="1"> Testnachweis, Gastzahlung, Leistungsempfänger und Anschrift geprüft. Keine Doppelzahlung.</label> <button class="button button-primary">OTA-Prüfung speichern</button></form>';
            }
            return;
        }
        if (!empty($p['stripe_sandbox'])) echo '<p><strong>Stripe-Sandbox · Simulierte Zahlung · Testbeleg</strong></p>';
        echo '<h3>Zahlungsabgleich · ' . esc_html($p['reason'] ?: ($p['confirmed'] ? 'Vollständig bezahlt und geprüft' : 'Offen und geprüft')) . '</h3>';
        echo '<p>' . esc_html('Gewählt ' . preg_replace('/^\d+=/', '', $p['method']) . ' · bestätigt ' . $money($p['confirmed']) . ' · offen ' . $money($p['due'])) . '</p>';
        echo '<details><summary>Zahlungsdaten aus VikBooking</summary>' . esc_html('Vorgang'
            . ' · ' . $p['event'] . ' ' . ($p['history_id'] ?: '') . ' ' . $p['history_time'] . ' ' . $p['native_status']
            . ' ' . $p['intent'] . ' ' . ($p['reference'] ?: $p['charge'])) . '</details>';
        if ($p['approved']) echo '<p>Quellenabgleich gültig, solange Buchung und Zahlungsnachweise unverändert bleiben.</p>';
        if ($p['hard_stop'] || Krone_Accounting_Profile::reason('settings')) return;
        $stripeForm=$p['intent'] && in_array($p['event'],['P0','PN'],true);
        if ($stripeForm && Krone_Accounting_Profile::live()) return;
        if ($stripeForm) {
            echo '<p>VikBooking meldet '.esc_html($money($p['observed'])).' Zahlungseingang.</p>';
            echo '<details><summary>Manuelle Prüfung bei Abweichungen</summary><p>Nur mit einzeln geprüftem Stripe-Bericht bestätigen. Bei Erstattung oder Streitfall den Vorgang offen lassen.</p>';
        }
        echo '<form method="post">';
        wp_nonce_field('krone_accounting_admin');
        echo '<input type="hidden" name="booking_id" value="' . (int) $draft['booking_id'] . '">
            <input type="hidden" name="krone_accounting_action" value="payment">
            <input type="hidden" name="review_id" value="' . (int) $p['review_id'] . '">
            <input type="hidden" name="hash" value="' . esc_attr($p['hash']) . '">
            <label>Nachweis <select name="method">';
        $options = $p['observed'] ? ['stripe'=>'Stripe eingezogen','bank'=>'Bank','cash'=>'Kasse','terminal'=>'Terminal'] : ['open'=>'Nullstand'];
        if (Krone_Accounting_Profile::live()) unset($options['stripe'],$options['bank']);
        if ($p['event']==='NO') $options=['channel'=>'Über Channel Manager bezahlt'];
        if (Krone_Accounting_Profile::staging()) unset($options['bank']);
        foreach ($options + array_unique(self::STOP) as $key=>$label) {
            echo '<option value="' . esc_attr($key) . '"' . selected($p['source'], 'a4-' . $key, false) . '>' . esc_html($label) . '</option>';
        }
        if ($p['event']==='NO' && !$p['reference']) $p['reference']='VBO-'.$draft['booking_id'].'-'.$p['history_id'];
        echo '</select></label> <label>Beleg-ID, Charge oder Prüfvermerk bei offenem Betrag <input placeholder="Belegreferenz" name="reference" value="' . esc_attr($p['reference'] ?: $p['charge']) . '"></label>';
        if ($p['observed']) {
            echo ' <label>Zahlungszeit <input type="datetime-local" name="when" value="' . esc_attr($p['when']) . '"></label>';
        }
        if ($p['observed'] && ($stripeForm || !Krone_Accounting_Profile::live())) {
            echo '<details' . ($p['intent'] ? ' open' : '') . '><summary>Stripe-Bericht</summary>
                Konto <input name="account" placeholder="acct_…" value="' . esc_attr($p['account']) . '"> Intent <input name="intent" value="' . esc_attr($p['intent']) . '">';
            if (!$p['intent']) echo ' Buchungsnummer laut Bericht <input name="report_booking">';
            echo '</details>';
        }
        echo '<input type="hidden" name="currency" value="EUR"><p><label><input type="checkbox" name="verified" value="1">
            Zahlungsquellen vollständig geprüft. Buchung und ' . esc_html($money($p['observed'])) . ' stimmen. Kein aktiver Versuch, keine Rückerstattung oder Doppelbuchung.</label></p>
            <button class="button button-primary">Prüfung speichern</button></form>';
        if ($stripeForm) echo '</details>';
    }
}
