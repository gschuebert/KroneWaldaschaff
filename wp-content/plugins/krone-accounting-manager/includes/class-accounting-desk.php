<?php
declare(strict_types=1);

final class Krone_Accounting_Desk
{
    private const PAGES=[
        'krone-accounting'=>'Übersicht','krone-invoices'=>'Rechnungen','krone-payments'=>'Zahlungen',
        'krone-outbox'=>'Versand','krone-invoice-generator'=>'Automatisierung','krone-settings'=>'Einstellungen',
    ];
    public const MAIL=['queued'=>'Versand ausstehend','sending'=>'Versand läuft','accepted_by_mailer'=>'Vom Mailserver angenommen',
        'failed'=>'Versand fehlgeschlagen','unknown'=>'Versandstatus ungeklärt','blocked'=>'Versand gesperrt'];

    public static function register(): void
    {
        if (!is_admin()) return;
        // VBO 1.8.23 autoloads the inactive channel manager's AI client on the first daily page.
        add_action('init',static function(){
            $page=is_string($_GET['page'] ?? null)?$_GET['page']:'';
            if (isset(self::PAGES[$page]) && class_exists('JSessionHandler') && current_user_can('manage_options')) {
                JSessionHandler::start();
            }
            if (wp_get_environment_type()==='local' && ($_GET['page'] ?? '')==='vikbooking'
                && !defined('VIKCHANNELMANAGER_SOFTWARE_VERSION') && class_exists('JFactory')) {
                JFactory::getSession()->set('vbo_nc_download',1);
            }
        },5);
        add_action('admin_menu',static function(){
            global $submenu;
            if (!current_user_can('manage_options')) return;
            foreach (['krone-payments','krone-outbox','krone-settings'] as $slug) {
                add_submenu_page('krone-accounting',self::PAGES[$slug],self::PAGES[$slug],'manage_options',$slug,[self::class,'screen']);
            }
            $items=[];
            foreach ($submenu['krone-accounting'] ?? [] as $item) $items[$item[2]]=$item;
            $ordered=[];
            foreach (self::PAGES as $key=>$name) {
                if (!isset($items[$key])) continue;
                $items[$key][0]=$name;
                $ordered[]=$items[$key];
            }
            // WordPress checks submenu membership when opening this settings subpage.
            if (isset($items['krone-email-templates'])) $ordered[]=$items['krone-email-templates'];
            $submenu['krone-accounting']=$ordered;
        },99);
        add_action('admin_enqueue_scripts',static function(){
            $page=is_string($_GET['page'] ?? null)?$_GET['page']:'';
            if (current_user_can('manage_options')) {
                wp_add_inline_style('common','#adminmenu a[href$="page=krone-email-templates"]{display:none}');
            }
            if (current_user_can('manage_options') && (isset(self::PAGES[$page]) || in_array($page,['vikbooking','krone-email-templates'],true)
                || ($_GET['option'] ?? '')==='com_vikbooking')) {
                wp_enqueue_style('krone-desk',plugins_url('desk.css',dirname(__DIR__).'/krone-accounting-manager.php'),[],KRONE_ACCOUNTING_VERSION);
            }
        });
        add_filter('vikbooking_display_view_editorder',static function($fields,$view){
            if (!current_user_can('manage_options') || empty($view->row['id'])) return $fields;
            $id=(int)$view->row['id'];
            $fields=is_array($fields)?$fields:($fields?['VBO_CUSTOM_FIELDSET'=>$fields]:[]);
            $fields['buttons']=($fields['buttons'] ?? '').'<a href="#krone-booking" class="btn vbo-config-btn">Rechnung &amp; Zahlung</a>';
            $fields['Rechnung und Zahlung']=self::panel($id);
            return $fields;
        },20,2);
        add_action('admin_footer',[self::class,'bookingList']);
        add_action('wp_ajax_krone_stripe_review',[Krone_Stripe_Review::class,'ajax']);
        add_action('admin_footer',static function(){
            if (!current_user_can('manage_options') || !in_array($_GET['page'] ?? '',['krone-payments','vikbooking'],true)) return;
            wp_enqueue_script('krone-stripe-review',plugins_url('stripe-review.js',dirname(__DIR__).'/krone-accounting-manager.php'),[],KRONE_ACCOUNTING_VERSION,true);
        });
        add_action('wp_ajax_krone_booking_states',[self::class,'states']);
    }

    private static int $jobId=0;
    private static array $parameters=[];

    public static function localSend(): bool
    {
        return self::$jobId>0 && isset(self::$parameters['test_mode']);
    }

    public static function overrides(int $id): array
    {
        return $id && self::$jobId===$id ? self::$parameters : [];
    }

    private static int $target=0;

    public static function localTarget(): int
    {
        return self::$jobId>0 ? self::$target : 0;
    }

    public static function run(string $kind,array $settings,int $target=0): string
    {
        global $wpdb;
        if (!current_user_can('manage_options') || !Krone_Accounting_Profile::testSite()
            || Krone_Accounting_Profile::mode()!=='local' || self::$jobId || !in_array($kind,['generate','send'],true)) {
            throw new DomainException('Nur für lokale Einzelläufe verfügbar.');
        }
        Krone_Accounting_Profile::check('cron');
        $file='krone_'.$kind.'_invoices';
        $ids=$wpdb->get_col($wpdb->prepare("SELECT id FROM {$wpdb->prefix}vikbooking_cronjobs WHERE class_file=%s",$file));
        $model=VBOMvcModel::getInstance('cronjob');
        $job=count($ids)===1?$model->getItem((int)$ids[0]):null;
        if (!$job || $job->class_file!==$file || (int)$job->published!==0) throw new DomainException('Eine unveröffentlichte Instanz in VikBooking einrichten.');
        self::$parameters=$kind==='generate'?['dry_run'=>'0','synthetic_only'=>'0']+$settings:['test_mode'=>'0'];
        self::$target=max(0,$target);
        self::$jobId=(int)$job->id;
        try {
            $ok=$model->dispatch($job,['strict'=>false]);
            $last=get_option('krone_last_'.$kind,[]);
            if (!$ok) throw new DomainException('Lauf prüfen. '.($last['status'] ?? '').' Siehe Laufhistorie in VikBooking.');
            return 'Lauf beendet. Bearbeitet wurden '.(int)($last['counts']['processed'] ?? 0).' Vorgänge.';
        } finally {
            self::$jobId=0;
            self::$target=0;
            self::$parameters=[];
        }
    }

    public static function booking(int $id): string
    {
        return admin_url('admin.php?page=vikbooking&task=editorder&cid[]='.$id);
    }

    public static function link(string $page,array $args=[]): string
    {
        return add_query_arg(['page'=>$page]+$args,admin_url('admin.php'));
    }

    private static function button(string $url,string $title,bool $primary=false): string
    {
        return '<a class="button'.($primary?' button-primary':'').'" href="'.esc_url($url).'">'.esc_html($title).'</a>';
    }

    public static function nav(): void
    {
        if (!Krone_Accounting_Profile::live() && Krone_Accounting_Profile::mode()!=='local') return;
        $current=$_GET['page'] ?? 'krone-accounting';
        echo '<nav class="ka-nav" aria-label="Krone Accounting">';
        foreach (self::PAGES as $slug=>$name) {
            echo '<a '.($current===$slug || ($slug==='krone-settings' && $current==='krone-email-templates')?'aria-current="page"':'')
                .' href="'.esc_url(self::link($slug)).'">'.esc_html($name).'</a>';
        }
        echo '<span>'.(Krone_Accounting_Profile::live()?'Produktion · WordPress-Mail':(Krone_Accounting_Profile::staging()?'Artfiles · TST · WordPress-Mail':'TST · Lokaler Versand')).'</span></nav>';
        if ($current!=='krone-settings' && Krone_Accounting_Profile::live() && ($reason=Krone_Accounting_Profile::reason('invoice'))!=='') {
            echo '<p class="notice notice-warning inline">Ausstellung und Versand gesperrt · '.esc_html($reason).'</p>';
        }
    }

    private static function money(int $value): string
    {
        return number_format($value/100,2,',','.').' €';
    }

    private static function state(int $id): array
    {
        global $wpdb;
        $row=$wpdb->get_row($wpdb->prepare("SELECT id,status,total,checkin,checkout,totpaid,channel,idorderota FROM {$wpdb->prefix}vikbooking_orders WHERE id=%d",$id),ARRAY_A);
        if (!$row) throw new DomainException('Buchung in VikBooking nicht verfügbar.');
        $store=new Krone_Invoice_Store();
        $case=$store->correctionCase($id);
        $doc=$case && $case['state']==='issued' ? $store->byId((int)($case['replacement_id'] ?: $case['cancellation_id'])) : $store->findByBooking($id);
        $job=$doc ? $store->latestMailJob((int)$doc['id']) : null;
        $native=Krone_Production::nativeConflict($id);
        $confirmed=$row['status']==='confirmed';
        $cancelled=$row['status']==='cancelled';
        $total=(int)round(100*(float)$row['total']);
        $paid=$returned=$pending=0;
        $reason='';
        $review=$refund=[];
        $direct=(empty($row['idorderota']) && empty($row['channel'])) || Krone_OTA_Settlement::imported($row);
        $ota=null;
        if (!$direct) {
            try {
                $ota=Krone_OTA_Settlement::read($id);
                $paid=$ota['guest'];
                $returned=$ota['refund'];
                $reason=$ota['stop'];
                $refund=Krone_Refund_Review::state($id);
                $returned=max($returned,$refund['returned']);
                $pending=$refund['pending'];
                if ($confirmed && !$case) {
                    $review=(new Krone_Accounting_Booking_Draft())->read($id,new Krone_Accounting_Rules())['payment_review'];
                    $reason=$review['hard_stop'] ?: $reason;
                }
            } catch (DomainException $e) { $reason=$e->getMessage(); }
        }
        elseif (!$confirmed && !$cancelled) $reason='Bestätigung in VikBooking abwarten.';
        else {
            try {
                $refund=Krone_Refund_Review::state($id);
                $paid=$refund['paid'];
                $returned=$refund['returned'];
                $pending=$refund['pending'];
                if ($confirmed && !$case) {
                    $draft=(new Krone_Accounting_Booking_Draft())->read($id,new Krone_Accounting_Rules());
                    $review=$draft['payment_review'];
                    $reason=$review['hard_stop'] ?: '';
                } else $reason=$refund['stop'];
            } catch (DomainException $e) { $reason=$e->getMessage(); }
        }
        $correcting=$doc && !empty($refund['approved']);
        $approved=($case || $cancelled || $correcting)?!empty($refund['approved']):!empty($review['approved']);
        $claim=$case && $case['state']==='issued' ? (int)($refund['claim'] ?? 0)
            : ($cancelled && $approved && ($refund['rule'] ?? '')==='free'?0:$total);
        $balance=$claim-$paid+$returned;
        $invoice=$doc ? $doc['invoice_number'] : ($native?'Native Rechnung vorhanden':'Rechnung noch nicht erstellt');
        if ($cancelled && !$doc && !$native && $approved && $refund['rule']==='free') $invoice='Storniert · keine Stornorechnung erforderlich';
        if ($cancelled && !empty($refund['automatic_refund']) && $approved) $total=$refund['gross'];
        $payment=$approved ? ($balance>0?'Zahlung offen':($balance<0?'Guthaben':($claim?'Vollständig bezahlt':'Ausgeglichen')))
            : ($reason?'Manuelle Prüfung erforderlich':'Zahlung noch nicht geprüft');
        $ready=false;
        if ($native) $reason='VikBooking-Rechnung vorhanden. Keine zweite Rechnung ausstellen.';
        elseif ($doc && $doc['status']!=='issued') $reason='Beleg im Archiv prüfen und dort fortsetzen.';
        elseif ($correcting && !$case) $reason='Korrektur geprüft. Im Archiv den Folgebeleg vorbereiten.';
        elseif ($doc && !$job && $approved && !$reason) {
            try {
                Krone_Mail_Recipient::address($doc);
                Krone_Payment_Review::mail($doc);
                $ready=true;
            } catch (DomainException $e) { $reason=$e->getMessage(); }
        }
        $mail=$job?(self::MAIL[$job['status']] ?? 'Versand prüfen'):($ready?'Rechnung zum Versand bereit':($doc?'Noch nicht versendet':'–'));
        if ($job && in_array($job['status'],['failed','blocked','unknown'],true) && !empty($job['last_error_message'])) $reason=$job['last_error_message'];
        $issue=$confirmed && !empty($review['approved']) && !$doc && !$native && !$reason && !$case;
        $amount=$approved ? ($balance<0?'Guthaben ':'Offen ').self::money(abs($balance)) : 'Noch zu prüfen';
        if (!$direct) $amount=!isset($ota['due']) || $pending || $returned || $case?'Keine Zahlung anfordern':'Gast offen '.self::money($ota['due']);
        if (!empty($review['stripe_sandbox']) || ($refund['proof']['environment'] ?? '')==='stripe_sandbox') {
            $payment='Stripe-Sandbox · '.$payment;
        }
        return compact('ota','id','row','doc','case','job','native','total','paid','returned','pending','invoice','payment','approved','review',
            'mail','reason','ready','issue','amount','balance','confirmed','cancelled','direct','refund');
    }

    public static function panel(int $id): string
    {
        try { $s=self::state($id); }
        catch (Throwable $e) { return '<p>Abrechnungsdaten nicht verfügbar. Buchung im Archiv prüfen.</p>'; }
        $doc=$s['doc'];
        $url=self::link('krone-payments',['booking_id'=>$id]);
        $archive=$doc?self::link('krone-invoices',['document_id'=>$doc['id']]):'';
        $html='<section id="krone-booking" class="ka-card"><div class="ka-stats">';
        if (!$s['direct']) {
            $a=$s['ota'];
            $html='<section id="krone-booking" class="ka-card">';
            $notice='Keine Zahlung anfordern · Prüfung erforderlich';
            if ($a) {
                $model=['hotel'=>'Hotel Collect','ota'=>'OTA Collect','card'=>'Virtuelle Karte · Inkassomodell prüfen'][$a['model']];
                $notice=$s['cancelled']||$s['case']||$s['returned']||$s['pending']||$a['due']===null?$notice:'Vom Gast noch zu zahlen · '.self::money($a['due']);
                $html.='<h3>Booking.com · Lokaler Test · '.esc_html($a['ext'].' · '.$model).'</h3>';
                if (!empty($s['case']['replacement_id']) && $s['approved']) {
                    $notice='Ersatzrechnung · '.($s['balance']<0?'Guthaben ':'Vom Gast noch zu zahlen · ').self::money(abs($s['balance']));
                }
                $html.='<p><strong style="font-size:19px">'.esc_html($notice).'</strong></p><div class="ka-stats">';
                $fields=['gross'=>'Buchung','guest'=>'Gastzahlung','received'=>'Eingang Hotel vor Erstattung','commission'=>'Provision'];
                if ($a['model']==='ota') $fields+=['expected'=>'Auszahlung erwartet','payout'=>'Ausgezahlt','pending'=>'Noch ausstehend','difference'=>'Differenz'];
                foreach ($fields as $key=>$name) {
                    $value=$key==='guest' && !$a['guest'] && $a['model']!=='hotel'?'Ungeklärt':self::money($a[$key]);
                    $html.='<div>'.$name.'<strong>'.esc_html($value).'</strong></div>';
                }
                $html.='</div><p>'.esc_html(['provided'=>'Karte bereitgestellt','locked'=>'Noch nicht belastbar','ready'=>'Belastbar','charging'=>'Belastung ausstehend',
                    'charged'=>'Belastung bestätigt','declined'=>'Belastung fehlgeschlagen','pending'=>'Erstattung ausstehend','returned'=>'Erstattung bestätigt',
                    'failed'=>'Zahlung fehlgeschlagen','payout'=>'Auszahlung erhalten','expected'=>'Auszahlung erwartet'][$a['state']]??$s['payment']).'</p>';
                if ($s['returned']) $html.='<p>Erstattet · '.self::money($s['returned']).'</p>';
                if ($s['pending']) $html.='<p>Erstattung ausstehend · '.self::money($s['pending']).'</p>';
                if ($s['confirmed'] && !$s['case']) {
                    try {
                        $preview=(new Krone_Accounting_Booking_Draft())->read($id,new Krone_Accounting_Rules());
                        if ($preview['status']==='calculated') {
                            $lines=array_map(static fn($line)=>$line['name'].' '.self::money($line['gross']),$preview['positions']);
                            $html.='<p>Rechenvorschau brutto · '.esc_html(implode(' · ',$lines)).'</p>';
                        }
                    } catch (DomainException $e) { $html.='<p>Rechenvorschau gesperrt.</p>'; }
                }
            } else {
                $html.='<p>'.esc_html($s['row']['channel'].' · '.$s['row']['idorderota'].' · '.$notice).'</p>';
            }
            $html.='<p>'.esc_html($s['invoice'].' · '.$s['mail'].' · '.($s['reason'] ?: ($s['issue']?'Rechnung erstellen':($doc?'Beleg prüfen':'Zahlung prüfen')))).'</p>';
            $html.='<p>VikBooking zeigt den Hotelzugang. Eine Differenz ist keine zusätzliche Gastforderung.</p>';
            if ($a && $s['confirmed']) $html.=self::button($url,'OTA-Abgleich & Vorschau',!$doc);
            if ($doc) $html.=self::button($archive,'Beleg & Versand');
            if ($a && ($doc || $s['cancelled'] || !empty($s['paid']))) $html.=self::button($url.'&refund=1','Storno, Ersatz & Erstattung prüfen');
            $selector='.vbo-bookingdet-summary-totremaining,.vbo-bookingdet-summary-totpayable';
            return $html.'<style>'.$selector.'{display:none!important}</style>
                <script>document.addEventListener("DOMContentLoaded",()=>document.querySelectorAll("'.$selector.'").forEach(row=>{
                    const cell=row.insertCell();
                    cell.colSpan=3;
                    cell.textContent='.wp_json_encode($notice).';
                    cell.style.fontWeight="bold";
                    row.replaceChildren(cell);
                    row.style.setProperty("display","table-row","important");
                }))</script></section>';
        }
        $source=Krone_Invoice_Generator::channelType($s['row']);
        $html='<section id="krone-booking" class="ka-card"><p>Buchungsquelle · '
            .(['manual'=>'Rezeption','direct'=>'Homepage','ota'=>esc_html($s['row']['channel'].' · '.$s['row']['idorderota'])][$source]??'Ungeklärt').'</p><div class="ka-stats">';
        $label=$s['cancelled'] && !empty($s['refund']['automatic_refund']) && $s['approved']?'Ursprünglicher Betrag':'Buchung '.$id;
        $simulated=!empty($s['review']['stripe_sandbox']) || ($s['refund']['proof']['environment'] ?? '')==='stripe_sandbox';
        foreach ([$label=>self::money($s['total']),($simulated?'Simulierte Zahlung':'Zahlungen bestätigt')=>self::money($s['paid']),
            ($simulated?'Simulierte Erstattung':'Erstattungen bestätigt')=>self::money($s['returned']),'Saldo'=>$s['amount']] as $label=>$value) {
            $html.='<div>'.esc_html($label).'<strong>'.esc_html($value).'</strong></div>';
        }
        $html.='</div><p>'.esc_html($s['payment'].' · '.$s['invoice'].' · '.$s['mail']).'</p>';
        if ($s['returned']) $html.='<p>Rückerstattung bestätigt</p>';
        if ($s['pending']) $html.='<p>Rückerstattung ausstehend · '.self::money($s['pending']).'</p>';
        if ($s['reason']) $html.='<p class="ka-note">'.esc_html($s['reason']).'</p>';
        if (!$s['native'] && $s['cancelled'] && Krone_Stripe_Review::refundEligible($s['refund'])) {
            $auto=($_SERVER['REQUEST_METHOD'] ?? '')==='GET';
            $html.='<div class="ka-stripe" data-kind="refund" data-booking="'.$id.'" data-nonce="'.esc_attr(wp_create_nonce('krone_stripe_'.$id)).'"
                data-auto="'.(int)$auto.'"><p role="status">VikBooking meldet eine Erstattung über '.self::money($s['refund']['native']).'.</p>
                <button type="button" class="button">Erstattung mit Stripe abgleichen</button></div>';
        } elseif (!$s['native'] && !$s['case'] && $s['direct'] && $s['review'] && empty($s['refund']['approved'])
            && Krone_Stripe_Review::eligible($s['review'])) {
            $auto=($_SERVER['REQUEST_METHOD'] ?? '')==='GET' && empty($_GET['refund']);
            $html.='<div class="ka-stripe" data-booking="'.$id.'" data-nonce="'.esc_attr(wp_create_nonce('krone_stripe_'.$id)).'"
                data-auto="'.(int)$auto.'"><p role="status">VikBooking meldet '.self::money($s['review']['observed']).' über Stripe.</p>
                <button type="button" class="button">Mit Stripe abgleichen</button></div>';
        }
        $html.='<div class="ka-actions">';
        if ($s['direct'] && $s['confirmed'] && !$s['case']) {
            $html.=self::button($url,$s['issue']?'Vorschau & Rechnung erstellen':($s['approved']?'Rechnungsvorschau':'Zahlung prüfen & Vorschau'),!$s['approved'] || $s['issue']);
        }
        if ($doc) {
            $html.=self::button($archive,'Beleg anzeigen');
            if ($doc['status']==='issued') $html.=self::button(Krone_Invoice_Archive_View::downloadUrl($doc),'PDF herunterladen');
            if ($s['ready'] || $s['job']) $html.=self::button($archive.'#ka-mail',$s['job']?'Versandhistorie':'Rechnung versenden',$s['ready']);
        }
        if ($s['direct'] && ($s['cancelled'] || ($doc && !$s['native']) || $s['paid'])) {
            $html.=self::button($url.'&refund=1','Storno, Ersatz & Erstattung prüfen');
            if ($doc && !$s['case'] && !empty($s['refund']['approved']) && !$s['native']) {
                $html.=self::button($archive.'#ka-correction',$s['refund']['rule']==='replacement'?'Ersatzrechnung erstellen':'Stornorechnung prüfen',true);
            }
        }
        return $html.'</div></section>';
    }

    public static function bookingList(): void
    {
        if (!current_user_can('manage_options') || (($_GET['page'] ?? '')!=='vikbooking' && ($_GET['option'] ?? '')!=='com_vikbooking')) return;
        ?>
        <script>
        (() => {
            const links=[...document.querySelectorAll('a.vbo-bookingid')];
            if (!links.length) return;
            const form=new URLSearchParams({action:'krone_booking_states',nonce:<?php echo wp_json_encode(wp_create_nonce('krone_states')); ?>});
            links.forEach(a=>form.append('ids[]',a.textContent.trim()));
            fetch(ajaxurl,{method:'POST',body:form}).then(r=>r.json()).then(({data})=>{
                for(const a of links){
                    const item=data?.[a.textContent.trim()];
                    if(!item) continue;
                    const el=document.createElement('a');
                    el.className='ka-badge'; el.href=item.url; el.textContent=item.label; el.title=item.title;
                    a.after(el);
                }
            }).catch(()=>{});
        })();
        </script>
        <?php
    }

    public static function states(): void
    {
        check_ajax_referer('krone_states','nonce');
        if (!current_user_can('manage_options')) wp_send_json_error([],403);
        $output=[];
        foreach (array_slice(array_unique(array_map('absint',(array)($_POST['ids'] ?? []))),0,100) as $id) {
            try {
                $s=self::state($id);
                $output[$id]=['label'=>!$s['direct']?'OTA · '.$s['amount']:($s['doc']?$s['invoice']:($s['native']?'VBO-Beleg':($s['cancelled']?'Storniert':($s['issue']?'Rechnung erstellen':'Zahlung prüfen')))),
                    'title'=>implode(' · ',[$s['payment'],$s['amount'],$s['mail'],$s['reason']]),'url'=>self::booking($id).'#krone-booking'];
            } catch (Throwable $e) { continue; }
        }
        wp_send_json_success($output);
    }

    public static function screen(): void
    {
        if (!current_user_can('manage_options')) wp_die('Keine Berechtigung.', '', ['response'=>403]);
        $page=sanitize_key($_GET['page'] ?? 'krone-accounting');
        $id=absint($_GET['booking_id'] ?? $_POST['booking_id'] ?? 0);
        if ($page==='krone-settings' || ($page==='krone-payments' && $id)) {
            (new Krone_Accounting_Admin(new Krone_Accounting_Rules()))->render();
            return;
        }
        echo '<div class="wrap ka-wrap"><h1>'.esc_html(self::PAGES[$page]).'</h1>';
        self::nav();
        if ($page==='krone-outbox') self::outbox();
        else self::overview($page);
        echo '</div>';
    }

    private static function overview(string $page): void
    {
        global $wpdb;
        $boundary='';
        if (Krone_Accounting_Profile::live()) {
            $plan=Krone_Production::plan();
            $boundary=isset($plan['cutoff'],$plan['since']) ? $wpdb->prepare(' AND id>%d AND ts>=%d',$plan['cutoff'],$plan['since']) : ' AND 1=0';
        }
        $ids=$wpdb->get_col("SELECT id FROM {$wpdb->prefix}vikbooking_orders WHERE closure=0 {$boundary}
            AND COALESCE(channel,'')<>'synthetic-local-test' ORDER BY id DESC");
        $filters=['all'=>'Alle Buchungen','invoice'=>'Ohne Rechnung','check'=>'Zahlung prüfen','due'=>'Offene Beträge',
            'refund'=>'Rückerstattungen','credit'=>'Guthaben','send'=>'Nicht versendet','error'=>'Versandprobleme'];
        $counts=array_fill_keys(array_keys($filters),0);
        $selected=sanitize_key($_GET['show'] ?? 'all');
        $rows=[];
        foreach ($ids as $id) {
            try { $s=self::state((int)$id); }
            catch (Throwable $e) {
                $rows[]='<tr><td>'.self::button(self::booking((int)$id),'#'.$id).'</td><td colspan="5">Buchung einzeln prüfen</td></tr>';
                continue;
            }
            $tags=['all'];
            if (!$s['native'] && !$s['doc'] && $s['confirmed']) $tags[]='invoice';
            if (!$s['approved']) $tags[]='check';
            if ($s['approved'] && $s['balance']>0) $tags[]='due';
            if ($s['pending'] || $s['returned'] || $s['cancelled']) $tags[]='refund';
            if ($s['approved'] && $s['balance']<0) $tags[]='credit';
            if ($s['doc'] && ($s['job']['status'] ?? '')!=='accepted_by_mailer') $tags[]='send';
            if (in_array($s['job']['status'] ?? '',['failed','unknown','blocked'],true)) $tags[]='error';
            foreach ($tags as $tag) $counts[$tag]++;
            if (!in_array($selected,$tags,true)) continue;
            $link=self::link('krone-payments',['booking_id'=>$id]+($s['cancelled'] || $s['case']?['refund'=>1]:[]));
            $title=$s['cancelled']?'Storno prüfen':($s['issue']?'Erstellen':'Prüfen');
            if (!$s['direct']) {
                $link=self::booking((int)$id).'#krone-booking';
                $title='OTA-Details';
            }
            $rows[]='<tr><td><a href="'.esc_url(self::booking((int)$id)).'"><strong>#'.(int)$id.'</strong></a><br>'
                .esc_html(wp_date('d.m.y',(int)$s['row']['checkin']).' – '.wp_date('d.m.y',(int)$s['row']['checkout'])).'</td>'
                .'<td>'.self::money($s['total']).'<br>'.esc_html($s['amount']).'</td><td>'.esc_html($s['payment'])
                .($s['pending']?'<br>Erstattung ausstehend':'').'</td><td>'.esc_html($s['invoice']).'<br>'.esc_html($s['mail']).'</td>'
                .'<td>'.esc_html($s['reason'] ?: ($s['ready']?'Versand vorbereiten':($s['issue']?'Rechnung erstellen':'–'))).'</td>'
                .'<td>'.($s['doc']?self::button(self::link('krone-invoices',['document_id'=>$s['doc']['id']]),$s['ready']?'Versenden':'Zum Beleg'):'').self::button($link,$title).'</td></tr>';
        }
        echo '<div class="ka-stats ka-links">';
        foreach ($filters as $key=>$name) echo '<a '.($key===$selected?'aria-current="page"':'').' href="'.esc_url(self::link($page,['show'=>$key])).'">'
            .esc_html($name).'<strong>'.$counts[$key].'</strong></a>';
        echo '</div><form method="get" class="ka-actions"><input type="hidden" name="page" value="krone-payments"><label>Buchung <input type="number" min="1" name="booking_id" required></label> <button class="button">Öffnen</button> '
            .self::button(admin_url('admin.php?page=vikbooking&task=orders'),'VikBooking öffnen').'</form>';
        if ($page==='krone-accounting') {
            foreach (['generate'=>'Generator','send'=>'Versand'] as $kind=>$label) {
                $last=get_option('krone_last_'.$kind,[]);
                echo '<span class="ka-run">'.esc_html($label.' · '.($last?wp_date('d.m. H:i',$last['start']).' · '.$last['status']:'Noch kein Lauf')).'</span>';
            }
        }
        echo '<div class="ka-scroll"><table class="widefat striped"><thead><tr><th>Buchung · Aufenthalt</th><th>Gesamt · Saldo</th><th>Zahlung</th><th>Rechnung · Versand</th><th>Hinweis</th><th>Aktion</th></tr></thead><tbody>'
            .($rows?implode('',$rows):'<tr><td colspan="6">Keine passenden Buchungen.</td></tr>').'</tbody></table></div>';
    }

    private static function outbox(): void
    {
        global $wpdb;
        $status=sanitize_key($_GET['status'] ?? '');
        $offset=max(0,(int)($_GET['offset'] ?? 0));
        $where=isset(self::MAIL[$status])?$wpdb->prepare('WHERE j.status=%s',$status):'';
        $rows=$wpdb->get_results("SELECT j.id,j.status,j.document_id,j.attempt_count,j.updated_at,j.last_error_message,d.booking_id,d.invoice_number
            FROM {$wpdb->prefix}krone_invoice_mail_jobs j JOIN {$wpdb->prefix}krone_invoice_documents d ON d.id=j.document_id
            $where ORDER BY j.id DESC LIMIT 31 OFFSET $offset",ARRAY_A);
        echo '<div class="ka-actions">';
        foreach ([''=>'Alle']+self::MAIL as $key=>$label) echo self::button(self::link('krone-outbox',['status'=>$key]),$label,$key===$status);
        echo '</div><p>Die Annahme durch den Mailserver bestätigt keine externe Zustellung.</p>'
            .'<table class="widefat striped"><thead><tr><th>Auftrag</th><th>Beleg</th><th>Versand</th><th>Versuche</th><th>Aktualisiert</th></tr></thead><tbody>';
        foreach (array_slice($rows,0,30) as $row) {
            echo '<tr><td>#'.(int)$row['id'].'</td><td>'.self::button(self::link('krone-invoices',['document_id'=>$row['document_id']]).'#ka-mail',$row['invoice_number'])
                .'</td><td>'.esc_html(self::MAIL[$row['status']] ?? 'Prüfen').'<br>'.esc_html($row['last_error_message'] ?? '').'</td><td>'.(int)$row['attempt_count']
                .'</td><td>'.esc_html(wp_date('d.m.Y H:i',strtotime($row['updated_at'].' UTC'))).'</td></tr>';
        }
        echo '</tbody></table>';
        foreach ([-30=>'Zurück',30=>'Weiter'] as $step=>$name) if ($step<0?$offset>0:count($rows)>30) echo self::button(self::link('krone-outbox',['status'=>$status,'offset'=>$offset+$step]),$name);
    }
}
