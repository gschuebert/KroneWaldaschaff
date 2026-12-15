<?php
defined('ABSPATH') || exit;
if (!Krone_OTA::local()) return;
add_action('admin_menu',static function(){
    add_menu_page('Krone OTA Simulator','Krone OTA Simulator','manage_options','krone-ota','krone_ota_screen','dashicons-admin-site-alt3',57);
});
add_action('admin_post_krone_ota',static function(){
    check_admin_referer('krone_ota');
    $id=absint($_POST['id']??0);
    try {
        $in=wp_unslash($_POST);
        unset($in['_wpnonce'],$in['_wp_http_referer']);
        [$id,$message]=Krone_OTA::apply($in);
    } catch(Throwable $e){
        wp_die(esc_html($e instanceof DomainException?$e->getMessage():'VikBooking konnte den Vorgang nicht speichern.'),'OTA-Test',['back_link'=>true]);
    }
    wp_safe_redirect(add_query_arg(['page'=>'krone-ota','id'=>$id,'notice'=>$message],admin_url('admin.php')),303);
    exit;
});
function krone_ota_url($id=0){
    return add_query_arg(['page'=>'krone-ota','id'=>$id],admin_url('admin.php'));
}

function krone_ota_form($op,$id=0,$previous=''){
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
    wp_nonce_field('krone_ota');
    foreach(['action'=>'krone_ota','op'=>$op,'id'=>$id,'previous'=>$previous,
        'event'=>$op==='replay'?$previous:wp_generate_uuid4()] as $k=>$v){
        echo '<input type="hidden" name="'.$k.'" value="'.esc_attr($v).'">';
    }
}

function krone_ota_select($name,$items,$value){
    echo '<select name="'.esc_attr($name).'">';
    foreach($items as $k=>$label) echo '<option value="'.esc_attr($k).'" '.selected($k,$value,false).'>'.esc_html($label).'</option>';
    echo '</select>';
}

function krone_ota_input($name,$label,$value,$type='text',$required=true){
    echo '<label>'.esc_html($label).'<input name="'.esc_attr($name).'" type="'.$type.'" value="'.esc_attr($value).'" '.($required?'required':'').'></label>';
}

function krone_ota_details($id){
    [$o,$rooms,$d]=Krone_OTA::read($id);
    $lines=[];
    $breakfast=[];
    if (class_exists('Krone_Breakfast_Adapter')){
        $bf=new Krone_Breakfast_Adapter();
        foreach($bf->getReservationRows(null,null,$id) as $row){
            $b=$bf->getBreakfastDetails($row);
            $breakfast[$row['order_room_id']]=$b['included']===null?'Verpflegung ungeklärt':($b['included']?$b['breakfast_count'].' Frühstücke':'ohne Frühstück');
        }
    }
    foreach($rooms as $r){
        $lines[]=$r['name'].' · '.((int)$r['adults']+(int)$r['children']).' Pers. · '.($breakfast[$r['id']]??'keine aktive Frühstücksplanung').' · '.Krone_OTA::eur(Krone_OTA::cents($r['room_cost']));
    }
    $html='<div class="kota-detail"><strong>Booking.com · Simulation · '.esc_html($o['idorderota']).'</strong><p>'
        .esc_html(wp_date('d.m.Y',$o['checkin']).' – '.wp_date('d.m.Y',$o['checkout']).' · '.$o['days'].' Nächte · '.($o['status']==='cancelled'?'Storniert':'Bestätigt'))
        .'<br>'.implode('<br>',array_map('esc_html',$lines)).'</p><p>'.esc_html(Krone_OTA::MODELS[$d['model']].' · '.Krone_OTA::STATES[$d['state']]).'</p>';
    $figures=['gross'=>'Brutto','guest'=>'Gastzahlung','received'=>'Eingang Hotel vor Erstattung','commission'=>'Provision',
        'expected'=>'Auszahlung laut Plan','payout'=>'Auszahlung bestätigt','refund'=>'Erstattung'];
    foreach($figures as $key=>$name){
        $amount=Krone_OTA::eur($d[$key]);
        if ($key==='guest' && !$d[$key] && $d['model']!=='hotel') $amount='nicht nachgewiesen';
        if (in_array($key,['expected','payout'],true) && $d['model']!=='ota') $amount='–';
        $html.='<span style="display:inline-block;margin:0 20px 10px 0">'.esc_html($name).'<br><b>'.esc_html($amount).'</b></span>';
    }
    if ($d['payout'] && $d['expected']!==$d['payout']) $html.='<p>Abweichende Auszahlung prüfen. Keine automatische Gastforderung.</p>';
    if ($d['guest'] && $d['guest']!==$d['gross']) $html.='<p>Preis nach Zahlung geändert. Beträge prüfen.</p>';
    return $html.'<p>Alle Zahlungsdaten sind simuliert. Den Abrechnungsstatus zeigt VikBooking unter „Rechnung und Zahlung“.</p></div>';
}

add_filter('krone_accounting_ota_panel',static function($html,$id){
    if (!current_user_can('manage_options')) return $html;
    try {
        return krone_ota_details($id).'<a class="button" href="'.esc_url(krone_ota_url($id)).'">Im Simulator öffnen</a>';
    }catch(Throwable $e){return $html;}
},10,2);

function krone_ota_screen(){
    global $wpdb;
    try{
        Krone_OTA::guard();
        $id=absint($_GET['id']??0);
        $o=$rooms=$d=[];
        if ($id) [$o,$rooms,$d]=Krone_OTA::read($id);
    }catch(Throwable $e){wp_die(esc_html($e->getMessage()));}
    echo '<div class="wrap kota"><h1>Krone OTA Simulator <a class="page-title-action" href="'.esc_url(krone_ota_url()).'">Neue OTA-Testbuchung</a></h1>
    <p>Booking.com · LocalWP · Nur Testdaten in EUR · Keine Übertragung an Anbieter</p>
    <style>.kota section{background:white;border:1px solid #c3c4c7;padding:16px;margin:14px 0}
    .kota h2{margin:0 0 12px}.kota .line,.kota .actions,.kota .room{display:flex;gap:12px;flex-wrap:wrap;align-items:end;margin:10px 0}
    .kota label{display:flex;flex-direction:column;gap:5px;font-weight:500}.kota .room{background:#f0f6fc;padding:12px}
    .kota .room input{width:105px}.kota td{vertical-align:middle}.kota details{margin:14px 0}.kota summary{cursor:pointer;color:#135e96}
    .kota .scroll{overflow:auto}.kota .selected{box-shadow:inset 4px 0 #2271b1}</style>';
    if(isset($_GET['notice'])) echo '<div class="notice notice-success"><p>'.esc_html(sanitize_text_field(wp_unslash($_GET['notice']))).'</p></div>';
    $states=static function($model,$all=false){
        $keys=Krone_OTA::OPTIONS[$model];
        if ($all) $keys=array_merge($keys,['pending','returned']);
        return array_intersect_key(Krone_OTA::STATES,array_flip($keys));
    };
    $link=static fn($bid)=>admin_url('admin.php?page=vikbooking&task=editorder&cid[]='.$bid);
    if ($id){
        echo '<section><h2>Buchung <a href="'.esc_url($link($id)).'">#'.$id.' in VikBooking ↗</a></h2>'.krone_ota_details($id);
        $active=$o['status']==='confirmed';
        if ($d['state']!=='returned' && ($active || $d['guest'] || $d['received'])){
            krone_ota_form('status',$id,$d['event']);
            echo '<div class="line"><label>Zahlung, Auszahlung oder Erstattung';
            $choices=$states($d['model'],true);
            foreach($choices as $k=>$label){
                if (!$active && !in_array($k,['pending','returned'],true)){unset($choices[$k]);continue;}
                try{Krone_OTA::transition($d,$k,$d['expected']===123?'2':'1.23');}
                catch(Throwable $e){unset($choices[$k]);}
            }
            krone_ota_select('state',$choices,'');
            echo '</label>';
            if (isset($choices['different'])) krone_ota_input('payout','Nur abweichende Auszahlung (€)','','text',false);
            if ($choices) echo '<button class="button button-primary">Ereignis simulieren</button>';
            echo '</div></form>';
        }
        echo '<div class="actions">';
        krone_ota_form('replay',$id,$d['event']);
        echo '<button class="button">Letztes Ereignis erneut übertragen</button></form>';
        if ($active){
            krone_ota_form('cancel',$id,$d['event']);
            echo '<button class="button" onclick="return confirm(&quot;Diese Testbuchung stornieren und Zimmer freigeben?&quot;)">Testbuchung stornieren</button></form>';
        }
        echo '</div><details><summary>Ereignisreferenz</summary>'.esc_html($d['event']).'</details></section>';
    }
    if (!$id || $active){
        $catalog=[];
        foreach(Krone_OTA::catalog() as $key=>$r) $catalog[$key]=$r['name'].' · '.$r['plan'];
        echo '<section><h2>'.($id?'Buchung ändern':'Neue OTA-Testbuchung').'</h2>';
        krone_ota_form($id?'edit':'new',$id,$d['event']??'');
        echo '<div class="line">';
        if (!$id) krone_ota_input('external','Testnummer (leer oder TST-…)','','text',false);
        krone_ota_input('start','Anreise',$id?wp_date('Y-m-d',$o['checkin']):'','date');
        krone_ota_input('end','Abreise',$id?wp_date('Y-m-d',$o['checkout']):'','date');
        echo '</div><div id="kota-rooms">';
        foreach($rooms?:[[]] as $r){
            echo '<div class="room"><label>Zimmer · Preisplan';
            krone_ota_select('room[]',$catalog,$r?($r['idroom'].'-'.$r['idprice']):'');
            echo '</label>';
            krone_ota_input('adults[]','Erwachsene',$r['adults']??1,'number');
            krone_ota_input('children[]','Kinder',$r['children']??0,'number');
            echo '<label>Frühstück';
            krone_ota_select('meal[]',['yes'=>'Inklusive','no'=>'Ohne Frühstück','conflict'=>'Test: Widerspruch'],
                $r?(str_contains($o['custdata'],'Breakfast Included: yes')?'conflict':($r['meals']==='[]'?'no':'yes')):'yes');
            echo '</label>';
            krone_ota_input('cost[]','Aufenthalt (€)',$r['room_cost']??'');
            echo '<button type="button" class="button remove">Entfernen</button></div>';
        }
        echo '</div><button type="button" id="kota-add" class="button">+ Weiteres Zimmer</button>
            <p>Zimmerpreis für alle Nächte eingeben. Die Summe wird automatisch übernommen. Laut Zimmerbestand sind aktuell keine Kinder zugelassen.</p><div class="line">';
        krone_ota_input('total','Gesamtbetrag (€)',$o['total']??'');
        krone_ota_input('commission','Provision',$id?(($d['percent']??$d['commission'])/100):15);
        echo '<label>Einheit';
        krone_ota_select('unit',['percent'=>'Prozent','eur'=>'Euro'],$id&&!isset($d['percent'])?'eur':'percent');
        echo '</label></div><div class="line">';
        preg_match('/^Name: (.*)$/m',$o['custdata']??'',$name);
        preg_match('/^Adresse: (.*)$/m',$o['custdata']??'',$address);
        krone_ota_input('guest','Vor- und Nachname',$name[1]??'Mira TestProbe');
        krone_ota_input('address','Rechnungsanschrift',$address[1]??'Testweg 1, 63857 Waldaschaff');
        krone_ota_input('email','Test-E-Mail',$o['custmail']??'krone-Probe@hotel.invalid','email');
        echo '</div>';
        if (!$id){
            echo '<div class="line"><label>Zahlungsmodell';
            krone_ota_select('model',Krone_OTA::MODELS,'hotel');
            echo '</label><label>Ausgangsstatus';
            krone_ota_select('state',$states('hotel'),'open');
            echo '</label>';
            krone_ota_input('payout','Nur abweichende Auszahlung (€)','','text',false);
            echo '</div>';
        }
        echo '<button class="button button-primary">'.($id?'Änderung übertragen':'Testbuchung anlegen').'</button></form></section>';
        ?>
        <script>
        (() => {
            const box=document.querySelector('#kota-rooms'), form=box.closest('form');
            const total=form.elements.total;
            const sum=()=>total.value=([...box.querySelectorAll('[name="cost[]"]')].reduce((n,i)=>n+Math.round(Number(i.value.replace(',','.'))*100),0)/100).toFixed(2);
            box.oninput=e=>{if(e.target.name==='cost[]') sum()};
            total.oninput=()=>{if(box.children.length===1) box.querySelector('[name="cost[]"]').value=total.value};
            box.onclick=e=>{if(e.target.matches('.remove')&&box.children.length>1){e.target.closest('.room').remove();sum()}};
            document.querySelector('#kota-add').onclick=()=>{
                const copy=box.firstElementChild.cloneNode(true);
                copy.querySelector('[name="cost[]"]').value='';
                box.append(copy);
            };
            const models=<?php echo wp_json_encode(Krone_OTA::OPTIONS); ?>, labels=<?php echo wp_json_encode(Krone_OTA::STATES); ?>;
            if(form.elements.model) form.elements.model.onchange=e=>form.elements.state.replaceChildren(...models[e.target.value].map(k=>new Option(labels[k],k)));
        })();
        </script>
        <?php
    }
    echo '<h2>Simulierte Buchungen</h2><div class="scroll"><table class="widefat striped"><thead><tr><th>Testnummer · VikBooking</th><th>Gast · Aufenthalt</th><th>Zimmer</th><th>Brutto</th><th>Zahlung</th><th>Status</th><th>Aktion</th></tr></thead><tbody>';
    $ids=$wpdb->get_col($wpdb->prepare('SELECT id FROM '.Krone_OTA::table('orders').' WHERE channel=%s ORDER BY id DESC',Krone_OTA::CHANNEL));
    foreach ($ids as $bid){
        try{[$b,$rs,$info]=Krone_OTA::read($bid);}catch(Throwable $e){continue;}
        echo '<tr class="'.($id===$bid?'selected':'').'"><td>'.esc_html($b['idorderota']).'<br><a href="'.esc_url($link($bid)).'">#'.$bid.' ↗</a></td><td>'
            .esc_html(preg_replace('/^Name: /','',strtok($b['custdata'],"\n"))).'<br>'.esc_html(wp_date('d.m.y',$b['checkin']).' – '.wp_date('d.m.y',$b['checkout'])).'</td><td>'
            .esc_html(implode(', ',array_column($rs,'name'))).'</td><td>'.Krone_OTA::eur($info['gross']).'</td><td>'.esc_html(Krone_OTA::MODELS[$info['model']].' · '.Krone_OTA::STATES[$info['state']])
            .'</td><td>'.($b['status']==='cancelled'?'Storniert':'Bestätigt').'</td><td><a class="button" href="'.esc_url(krone_ota_url($bid)).'">Öffnen</a></td></tr>';
    }
    echo '</tbody></table></div></div>';
}
