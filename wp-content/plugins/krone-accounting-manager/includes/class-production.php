<?php
declare(strict_types=1);

final class Krone_Production
{
    private const OPTION = 'krone_production_plan';
    public const TYPES = ['invoice'=>'Standard','cancellation'=>'Storno','replacement'=>'Ersatz'];
    private const FIELDS = [
        'legal'=>'Juristische Bezeichnung','address'=>'Geschäftsanschrift','tax'=>'Steuer- oder USt-ID',
        'hotel'=>'Hotelname','phone'=>'Telefon','email'=>'E-Mail (leer für VBO adminemail)',
        'terms'=>'Zahlungsinformationen / Ziel','bank'=>'Bankverbindung (nur bei Überweisung)',
    ];
    private const APPROVALS = [
        'company'=>'Unternehmensdaten und Logo','rules'=>'Steuerregeln und Vorauszahlungen (A1)',
        'series'=>'Nummernkreise und Altbestand','timing'=>'Auslöser, Leistungszeitraum und Stichtag',
        'payments'=>'Reale Zahlungswege und Rückflüsse','extras'=>'Angebotsliste Zusatzleistungen',
        'native'=>'Native Rechnungsausstellung gesperrt','archive'=>'Privates Archiv und Hostprüfung',
        'rights'=>'Rollen und Zugriffsrechte',
    ];

    public static function plan(): array
    {
        if (Krone_Accounting_Profile::live()) {
            return (array)get_option('krone_live_plan',[]) + self::defaults();
        }
        return (array)get_option(self::OPTION, []) + [
            'start'=>'2027-01-01','year'=>'2027','trigger'=>'checkout','transfer'=>false,
            'invoice'=>'RE','cancellation'=>'ST','replacement'=>'ER',
            'invoice_start'=>1,'cancellation_start'=>1,'replacement_start'=>1,
        ] + array_fill_keys(array_keys(self::FIELDS),'');
    }

    private static function defaults(): array
    {
        return [
            'start'=>wp_date('Y-m-d'),'year'=>'2026','years'=>[2026,2027],'trigger'=>'checkout','transfer'=>false,
            'invoice'=>'RE','cancellation'=>'ST','replacement'=>'ER',
            'invoice_start'=>1,'cancellation_start'=>1,'replacement_start'=>1,
        ] + array_fill_keys(array_keys(self::FIELDS),'');
    }

    private static function fingerprint(array $plan,array $native,array $rules): string
    {
        unset($plan['approval']);
        return hash('sha256',serialize([$plan,self::identity($plan,$native),$rules,home_url(),KRONE_ACCOUNTING_ARCHIVE_ROOT]));
    }

    private static function saveLive(array $input): void
    {
        global $wpdb;
        $plan=self::defaults();
        foreach (self::FIELDS as $key=>$label) $plan[$key]=trim((string)($input[$key] ?? ''));
        if (($input['activate'] ?? '')!=='1') throw new DomainException('Betriebsdaten und Umstellung bestätigen.');
        $old=self::plan();
        if (isset($old['cutoff'])) {
            $plan['cutoff']=$old['cutoff'];
            $plan['start']=$old['start'];
            $plan['since']=$old['since'];
        } else {
            $max=$wpdb->get_var("SELECT COALESCE(MAX(id),0) FROM {$wpdb->prefix}vikbooking_orders");
            if ($max===null || $wpdb->last_error) throw new DomainException('Altbestand nicht bestimmbar.');
            $plan['cutoff']=(int)$max;
            $plan['since']=time();
        }
        $native=self::native();
        $manager=new Krone_Accounting_Rules();
        $rules=$manager->proposed($input);
        $errors=self::liveChecks($plan,$native,$rules,false);
        if ($errors) throw new DomainException(implode(' · ',$errors));
        // Validate both sections before writing either one.
        $manager->save($input);
        if ($manager->state()!==$rules) throw new DomainException('Regelstand zwischenzeitlich geändert. Bitte erneut prüfen.');
        $plan['approved_by']=get_current_user_id();
        $plan['approved_at']=time();
        $plan['approval']=self::fingerprint($plan,$native,$rules);
        if (!isset($old['cutoff'])) {
            if (!add_option('krone_live_plan',$plan,'',false)) throw new DomainException('Betriebsstart bereits gespeichert. Seite neu laden.');
        } else {
            update_option('krone_live_plan',$plan,false);
        }
        if (self::plan()!==$plan) throw new DomainException('Betriebsdaten nicht gespeichert.');
    }

    private static function liveChecks(array $plan,array $native,array $rules,bool $approved=true): array
    {
        try {
            self::identity($plan,$native);
            self::series($plan,'invoice',(int)wp_date('Y'));
            if (wp_timezone()->getName()!=='Europe/Berlin') return ['timing'=>'Zeitzone Europe/Berlin einstellen'];
            if (!empty($rules['test_mode']) || empty($rules['versions'])) return ['rules'=>'Bitte unter Aufteilungsregeln den Testmodus deaktivieren und die Regeln bestätigen.'];
            (new Krone_Accounting_Rules())->effective(wp_date('Y-m-d'),$rules);
            Krone_Invoice_Integrity::privateRoot(defined('KRONE_ACCOUNTING_ARCHIVE_ROOT') ? KRONE_ACCOUNTING_ARCHIVE_ROOT : '');
            Krone_Invoice_Automation::nativeGuard();
            if ($approved && (!isset($plan['cutoff'],$plan['since'],$plan['approval'])
                || !hash_equals($plan['approval'],self::fingerprint($plan,$native,$rules)))) {
                return ['company'=>'Betriebsdaten unter Einstellungen bestätigen'];
            }
            return [];
        } catch (Throwable $e) { return ['company'=>$e->getMessage()]; }
    }

    public static function eligible(array $order): bool
    {
        $plan=self::plan();
        return isset($plan['cutoff'],$plan['since']) && (int)($order['id'] ?? 0)>$plan['cutoff']
            && (int)($order['ts'] ?? 0)>=$plan['since'] && empty($order['channel']) && empty($order['idorderota']);
    }

    public static function series(array $plan,string $type,int $year): array
    {
        $approvedYear=isset($plan['years']) ? in_array($year,$plan['years'],true) : (string)$year===(string)($plan['year'] ?? '');
        if (!isset(self::TYPES[$type]) || !$approvedYear || $year<2000 || $year>9999) {
            throw new DomainException('Kein bestätigter Nummernplan für das Ausstellungsjahr.');
        }
        $used=[];
        foreach (self::TYPES as $key=>$label) {
            $code=$plan[$key] ?? '';
            if (!preg_match('/^[A-Z][A-Z0-9]{1,11}$/D',$code) || strpos($code,'TST')===0 || isset($used[$code])
                || !preg_match('/^[1-9][0-9]{0,5}$/D',(string)($plan[$key.'_start'] ?? ''))) {
                throw new DomainException('Nummernkreise müssen verschieden, ohne TST und mit Start 1 bis 999999 definiert sein.');
            }
            $used[$code]=true;
        }
        return ['prefix'=>$plan[$type].'-'.$year,'start'=>(int)$plan[$type.'_start'],'width'=>6];
    }

    public static function save(array $input): void
    {
        Krone_Accounting_Profile::check('settings');
        if (Krone_Accounting_Profile::live()) { self::saveLive($input); return; }
        if (Krone_Accounting_Profile::name()!=='krone') throw new DomainException('Nur lokaler Planungsentwurf.');
        $plan=array_intersect_key($input,self::plan());
        $plan['transfer']=($input['transfer'] ?? '')==='1';
        if (!Krone_Accounting_Rules::validDate($plan['start'] ?? '') || !in_array($plan['trigger'] ?? '',['checkout','checkin','booking_confirmation'],true)
            || (int)($plan['year'] ?? 0)<(int)substr($plan['start'],0,4)) throw new DomainException('Stichtag, Jahr und Auslöser prüfen.');
        foreach (self::TYPES as $type=>$label) {
            $series=self::series($plan,$type,(int)$plan['year']);
            global $wpdb;
            $existing=$wpdb->get_var($wpdb->prepare("SELECT last_value FROM {$wpdb->prefix}krone_invoice_number_counter WHERE invoice_prefix=%s",$series['prefix']));
            $old=self::plan();
            if ($wpdb->last_error || ($existing!==null && ($plan['year']!==$old['year'] || $plan[$type]!==$old[$type]
                || $series['start']!==(int)$old[$type.'_start']))) throw new DomainException('Bereits verwendeter Nummernkreis gesperrt.');
        }
        foreach (self::FIELDS as $key=>$label) $plan[$key]=trim((string)($input[$key] ?? ''));
        update_option(self::OPTION,$plan,false);
    }

    public static function identity(array $plan,array $native): array
    {
        $company=array_intersect_key($plan,self::FIELDS);
        if (empty($company['email'])) $company['email']=$native['adminemail'] ?? '';
        foreach (self::FIELDS as $key=>$label) {
            if ($key==='bank' && empty($plan['transfer'])) continue;
            if (trim($company[$key] ?? '')==='') throw new DomainException('Pflichtangabe fehlt · '.$label);
        }
        if (!is_email($company['email']) || empty($native['invcompanyinfo']) || empty($native['sitelogo'])
            || empty($native['logo_sha256'])) throw new DomainException('E-Mail, VBO-Firmenkopf oder Logo prüfen.');
        return $company + ['header'=>$native['invcompanyinfo'],'logo_sha256'=>$native['logo_sha256'],'transfer'=>!empty($plan['transfer'])];
    }

    public static function native(): array
    {
        global $wpdb;
        $rows=$wpdb->get_results("SELECT param,setting FROM {$wpdb->prefix}vikbooking_config WHERE param IN ('sitelogo','invcompanyinfo','adminemail')",ARRAY_A);
        $data=array_column($rows ?: [],'setting','param');
        $logo=WP_PLUGIN_DIR.'/vikbooking/admin/resources/'.basename($data['sitelogo'] ?? '');
        if (is_file($logo) && is_readable($logo)) $data['logo_sha256']=hash_file('sha256',$logo);
        return $data;
    }

    public static function checks(array $plan,array $native,array $rules): array
    {
        if (Krone_Accounting_Profile::live()) return self::liveChecks($plan,$native,$rules);
        $result=[];
        foreach (self::APPROVALS as $key=>$label) $result[$key]='Bestätigung ausstehend';
        try { self::identity($plan,$native); }
        catch (DomainException $e) { $result['company']=$e->getMessage(); }
        try { self::series($plan,'invoice',(int)$plan['year']); }
        catch (DomainException $e) { $result['series']=$e->getMessage(); }
        if (!empty($rules['test_mode']) || empty($rules['versions'])) $result['rules']='Nur Teststand oder keine gültige Version';
        else $result['rules']='A1-Nachweis für Regelversionen und Leistungszeitraum fehlt';
        $result['payments']='A4/A5 enthalten ausschließlich Testnachweise';
        $result['native']='Keine gemeinsame Sperre mit VBO';
        $result['archive']='Hostingnachweis außerhalb des Webroots fehlt';
        return $result;
    }

    // VBO ts is creation time. A confirmation timestamp must come from verified history.
    public static function checkPeriod(array $plan,array $booking,string $issueDate,?string $paymentDate=null,bool $manual=false): void
    {
        $start=$plan['start'];
        foreach (['booked','arrival','departure'] as $key) {
            if (!Krone_Accounting_Rules::validDate($booking[$key] ?? '') || $booking[$key]<$start) {
                throw new DomainException('Übergangsfall vor dem Stichtag manuell prüfen.');
            }
        }
        if (!Krone_Accounting_Rules::validDate($issueDate) || $booking['departure']<=$booking['arrival']
            || $booking['booked']>$issueDate || $booking['booked']>$booking['arrival'] || ($booking['status'] ?? '')!=='confirmed'
            || !in_array($booking['channel'] ?? '',['direct','manual'],true)) throw new DomainException('Buchungsstatus, Kanal oder Zeitraum ungeklärt.');
        if ($paymentDate!==null && (!Krone_Accounting_Rules::validDate($paymentDate) || $paymentDate<$start || $paymentDate>$issueDate)) {
            throw new DomainException('Zahlungsdatum außerhalb des zulässigen Zeitraums.');
        }
        self::series($plan,'invoice',(int)substr($issueDate,0,4));
        if ($manual) return;
        $field=['checkout'=>'departure','checkin'=>'arrival','booking_confirmation'=>'confirmed'][$plan['trigger']] ?? '';
        $date=$booking[$field] ?? '';
        if (!Krone_Accounting_Rules::validDate($date) || $date<$booking['booked'] || $date>$issueDate) {
            throw new DomainException('Ausstellungszeitpunkt fehlt oder ist noch nicht erreicht.');
        }
    }

    public static function checkProof(array $proof): void
    {
        if (($proof['environment'] ?? '')!=='production' || empty($proof['approved']) || ($proof['expires'] ?? 0)<=time()
            || empty($proof['reference']) || empty($proof['source']) || stripos($proof['reference'],'TST')!==false
            || !in_array($proof['source'],['bank','cash','stripe','terminal','open'],true)) {
            throw new DomainException('Kein produktiver Zahlungsnachweis. Testnachweise sind gesperrt.');
        }
    }

    public static function preflight(array $draft,?array $generator=null): void
    {
        if (Krone_Accounting_Profile::mode()!=='production') return;
        Krone_Accounting_Profile::check('invoice');
        global $wpdb;
        $order=$wpdb->get_row($wpdb->prepare("SELECT id,ts,checkin,checkout,status,channel,idorderota,sid FROM {$wpdb->prefix}vikbooking_orders WHERE id=%d",$draft['booking_id']),ARRAY_A);
        if (!$order || !self::eligible($order) || $order['idorderota'] || $order['channel'] || empty($order['ts'])) throw new DomainException('Buchungsquelle oder Zeitpunkt ungeklärt.');
        $proof=$draft['payment_review'] ?? [];
        if (empty($proof['observed']) && empty($proof['confirmed']) && ($proof['source'] ?? '')==='') $proof['source']='open';
        if (!in_array($proof['source'] ?? '',['a4-cash','a4-terminal','a4-stripe','open'],true)) throw new DomainException('Zahlungsart nicht freigegeben.');
        $proof['source']=str_replace('a4-','',$proof['source']);
        if (!empty($proof['stripe_sandbox'])) {
            if ($proof['source']!=='stripe' || $proof['environment']!=='stripe_sandbox' || empty($proof['approved'])
                || empty($proof['reference']) || $proof['expires']<=time()
                || Krone_Payment_Review::registerName((int)$draft['booking_id'])!=='krone_invoice_test_payments') {
                throw new DomainException('Verifizierter Stripe-Testnachweis fehlt.');
            }
        } else {
            self::checkProof($proof);
        }
        $manual=$generator===null;
        $plan=self::plan();
        $confirmed=null;
        if ($manual) {
            if (!current_user_can('manage_options') || Krone_Invoice_Automation::generating() || wp_doing_cron()) {
                throw new DomainException('Einzelausstellung nur durch angemeldete Administratoren.');
            }
        } else {
            if ($generator!==get_option('krone_live_generator',[]) || empty($generator['policy_approved'])) {
                throw new DomainException('Generatorregeln geändert. Vorschau erneut prüfen.');
            }
            $plan['trigger']=$generator['trigger'];
            $due=Krone_Invoice_Generator::triggerTime($order,$plan['trigger']);
            if ($due<=0) throw new DomainException('Zeitpunkt in der VikBooking-Buchungshistorie fehlt.');
            if ($due>time()) throw new DomainException('Generator frühestens am '.wp_date('d.m.Y H:i',$due).' Uhr.');
            if (wp_date('Y-m-d',$due)<$generator['start_date']) throw new DomainException('Zeitpunkt vor dem Startdatum des Generators.');
            if ($plan['trigger']==='booking_confirmation') $confirmed=wp_date('Y-m-d',$due);
        }
        self::checkPeriod($plan,[
            'confirmed'=>$confirmed,
            'booked'=>wp_date('Y-m-d',(int)$order['ts']),'arrival'=>wp_date('Y-m-d',(int)$order['checkin']),
            'departure'=>wp_date('Y-m-d',(int)$order['checkout']),'status'=>$order['status'],
            'channel'=>$order['sid'] ? 'direct' : 'manual',
        ],wp_date('Y-m-d'),$proof['paid_on'] ?? null,$manual);
    }

    public static function design(array $design,array $identity): array
    {
        if ($design['logo_sha256']!==$identity['logo_sha256'] || $design['company_info']!==$identity['header']) {
            throw new DomainException('VBO-Stammdaten seit Prüfung geändert.');
        }
        $design['identity']=$identity;
        $design['footer']=[
            'business'=>[$identity['hotel'],$identity['address']],
            'contact'=>['Kontakt',$identity['phone'],$identity['email']],
            'operator'=>[$identity['legal'],$identity['tax']],
        ];
        return $design;
    }

    public static function nativeConflict(int $id,string $number=''): bool
    {
        global $wpdb;
        $sql="SELECT id FROM {$wpdb->prefix}vikbooking_invoices WHERE idorder=%d";
        $query=$number==='' ? $wpdb->prepare($sql,$id) : $wpdb->prepare($sql.' OR number=%s',$id,$number);
        $found=$wpdb->get_var($query.' LIMIT 1');
        if ($wpdb->last_error) throw new DomainException('Native Rechnungen nicht prüfbar.');
        return $found!==null;
    }

    public static function display(Krone_Accounting_Rules $rules, array $input=[]): void
    {
        $plan=self::plan();
        $native=self::native();
        if (Krone_Accounting_Profile::live()) {
            $values=array_intersect_key($input,self::FIELDS)+$plan;
            echo '<h2>Rechnungsaussteller · Produktion</h2><p>RE, ST und ER · 2026 und 2027 je ab 000001</p>';
            echo '<p>Einzelrechnungen sind nach Buchungsbestätigung und Zahlungsabgleich möglich. Den Zeitpunkt für den Generator wählen Sie unter <a href="'.esc_url(admin_url('admin.php?page=krone-invoice-generator')).'">Automatisierung</a>.</p>';
            if (!$input && isset($plan['approval'])) {
                foreach (self::checks($plan,$native,$rules->state()) as $error) echo '<p>'.esc_html($error).'</p>';
            }
            foreach (self::FIELDS as $key=>$label) {
                if ($key==='bank') continue;
                echo '<p><label>'.esc_html($label).' <input class="regular-text" name="'.$key.'" value="'.esc_attr($values[$key]).'"'.($key==='email'?'':' required').'></label></p>';
            }
            echo '<p><label><input required type="checkbox" name="activate" value="1"> Aussteller, VBO-Kopf und Logo, Nummernkreise, Preise, Steuerregeln und Privatarchiv geprüft. Native Rechnungsprozesse ausgeschaltet. Echte Belege und Versand an Buchungsadressen freigeben.</label></p>';
            echo '<button type="submit" name="krone_accounting_action" value="plan" class="button button-primary">Regeln speichern und Produktivdaten bestätigen</button>';
            if (isset($plan['cutoff'])) echo '<p>Altbestand bis einschließlich Buchungs-ID '.(int)$plan['cutoff'].' ausgeschlossen.</p>';
            return;
        }
        echo '<details><summary><strong>Produktionsvorbereitung · Ausstellung, Versand und Jobs gesperrt</strong></summary><ul>';
        foreach (self::checks($plan,$native,$rules->state()) as $key=>$reason) {
            echo '<li>'.esc_html(self::APPROVALS[$key].' · '.$reason).'</li>';
        }
        echo '</ul><p>VBO-Firmenkopf und Logo bleiben in VikBooking. Alle folgenden Werte sind Entwürfe ohne Freigabewirkung.</p>';
        if (Krone_Accounting_Profile::reason('settings')!=='' || Krone_Accounting_Profile::name()!=='krone') {
            echo '</details>';
            return;
        }
        echo '<form method="post"><input type="hidden" name="krone_accounting_action" value="plan">';
        wp_nonce_field('krone_accounting_admin');
        foreach (self::FIELDS+['start'=>'Startstichtag','year'=>'Ausstellungsjahr'] as $key=>$label) {
            echo '<label>'.esc_html($label).' <input name="'.$key.'" value="'.esc_attr((string)$plan[$key]).'"></label> ';
        }
        echo '<p><label><input type="checkbox" name="transfer" value="1" '.checked($plan['transfer'],true,false).'> Überweisung vorgesehen</label> <select name="trigger">';
        foreach (['checkout'=>'Check-out','checkin'=>'Check-in','booking_confirmation'=>'Bestätigung'] as $key=>$label) {
            echo '<option value="'.$key.'" '.selected($plan['trigger'],$key,false).'>'.$label.'</option>';
        }
        echo '</select></p>';
        foreach (self::TYPES as $key=>$label) {
            echo '<label>'.$label.' <input size="6" name="'.$key.'" value="'.esc_attr($plan[$key]).'"></label> <label>Start <input size="6" name="'.$key.'_start" value="'.(int)$plan[$key.'_start'].'"></label> ';
        }
        echo '<p><button class="button">Entwurf speichern</button></p></form></details>';
    }
}
