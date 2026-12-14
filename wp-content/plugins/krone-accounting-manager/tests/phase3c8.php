<?php
declare(strict_types=1);

define('KRONE_A7_FIXTURES',true);
require __DIR__.'/phase3c5.php';
require_once __DIR__.'/mailpit-assertions.php';

use Krone_Invoice_Automation as Auto;

$seed=(int)getenv('KRONE_A8_RESTART') ?: random_int(810000000,849999900);
if ($seed<810000000 || $seed>849999900) throw new RuntimeException('Fixture range');
define('KRONE_TEST_MAIL_PREFIX','a8'.$seed);
$config=['trigger'=>'checkout','timezone'=>'Europe/Berlin','start_date'=>'2025-01-01','batch_limit'=>3,'statuses'=>['confirmed'],
    'payments'=>['unpaid','paid'],'channels'=>['synthetic_test'],'policy_approved'=>true,'policy_approved_by'=>$admin,
    'policy_approved_at'=>'2026-01-01 00:00:00','queue_handoff'=>'local_test_queue','handoff_language'=>'de','handoff_recipient'=>''];
add_filter('pre_option_'.Krone_Invoice_Generator::OPTION,static fn()=>$config,99);
add_filter('pre_option_timezone_string',static fn()=>'Europe/Berlin');
$clock=(new DateTimeImmutable('2026-12-14 17:50',new DateTimeZone('Europe/Berlin')))->getTimestamp();
add_filter('krone_test_review_time',static function()use(&$clock){return $clock;});
$paused=['generate'=>false,'send'=>false];
foreach ($paused as $kind=>$value) {
    add_filter('pre_option_krone_pause_'.$kind,static function()use(&$paused,$kind){return (int)$paused[$kind];});
}
$cron=$wpdb->prefix.'vikbooking_cronjobs';
$jobs=$wpdb->prefix.'krone_invoice_mail_jobs';
$attempts=$wpdb->prefix.'krone_invoice_mail_attempts';
$model=VBOMvcModel::getInstance('cronjob');
$ids=[];
foreach ([$cron,$wpdb->prefix.'vikbooking_invoices'] as $t) {
    $ddl=$wpdb->get_row("SHOW CREATE TABLE $t",ARRAY_N)[1];
    if ($wpdb->query('CREATE TEMPORARY TABLE '.substr($ddl,13))===false) throw new RuntimeException('Isolation fehlt');
}
foreach (['generate'=>$config+['dry_run'=>'0','synthetic_only'=>'1'],
    'send'=>['batch_limit'=>'3','minimum_retry_delay_minutes'=>'15','maximum_retries'=>'2','test_mode'=>'0']] as $kind=>$params) {
    $id=$seed+count($ids);
    if (!$wpdb->insert($cron,['id'=>$id,'cron_name'=>'A8 isolated '.$kind,'class_file'=>'krone_'.$kind.'_invoices',
        'published'=>0,'params'=>wp_json_encode($params)])) throw new RuntimeException($wpdb->last_error);
    $ids[$kind]=$id;
}
$run=static function(string $kind,bool $expected=true)use($ids,$model):array {
    $job=$model->getItem($ids[$kind]);
    if (!$job || (int)$job->published || $job->class_file!=='krone_'.$kind.'_invoices') throw new RuntimeException('Testinstanz fehlt');
    $ok=$model->dispatch($job,['strict'=>false]);
    echo 'RUN '.$kind.' '.(int)$ok.' '.$model->get('log')."\n";
    if ((bool)$ok!==$expected) throw new RuntimeException('Dispatcher '.$kind.' '.$model->get('log'));
    return get_option('krone_last_'.$kind,[]);
};
$make=static function(int $index,bool $paid=true,bool $approved=true)use($seed,$orders,$wpdb):int {
    $id=fixture($paid?'90.00':'0.00',$paid?'P0':'',[],'90.00',$seed+$index);
    $wpdb->update($orders,['custmail'=>KRONE_TEST_MAIL_PREFIX.'-'.$index.'@example.test'],['id'=>$id]);
    if ($approved) proof($id,$paid?'stripe':'open');
    return $id;
};
$get=static function(int $id)use($store):array {
    $doc=$store->findIssuedByBooking($id);
    if (!$doc) throw new RuntimeException('Kein Beleg '.$id);
    $list=$store->mailJobsForDocument((int)$doc['id']);
    if (count($list)!==1) throw new RuntimeException('Queue '.$id.' '.count($list));
    return [$doc,$list[0]];
};
$verify=static function(int $id)use($get):void {
    [$doc,$job]=$get($id);
    $rows=phase3b2ApiJson('/api/v1/messages?limit=100')['messages'];
    $e=phase3b2VerifyMail($rows,$job['recipient_email'],$job['subject'],$doc);
    $detail=phase3b2ApiJson('/api/v1/message/'.$e['id']);
    a4($job['status']==='accepted_by_mailer' && count(array_filter($rows,static fn($r)=>$r['To'][0]['Address']===$job['recipient_email']))===1
        && str_contains($detail['Text'],'Offen '.($id===((int)substr(KRONE_TEST_MAIL_PREFIX,2)+2)?'90':'0').',00 EUR')
        && !preg_match('/überweis|bitte zahlen/iu',$detail['Text']),'Einzelannahme');
    echo "SAMPLE $id ".$doc['invoice_number'].' '.$job['id'].' '.$e['id']."\n";
};
$worker=getenv('KRONE_A8_WORKER');
if (getenv('KRONE_A8_RESTART')) {
    $clock+=6*3600+1200;
    $make(31);
    add_action('krone_test_issue_checkpoint',static function($stage){
        if ($stage==='reserved') exit("A8 disconnected\n");
    });
    $run('generate');
    throw new RuntimeException('Abbruch fehlt');
}
if ($worker) {
    if ($worker==='manual') {
        $make(1);
        $preview=$generator->preview(0,true);
        a4blocked(fn()=>$generator->execute($preview,$preview['preview_hash'],true,$admin),'Parallelitätsschutz');
    } else {
        $run($worker,false);
        if (!str_contains($model->get('log'),'Krone-Lauf aktiv')) throw new RuntimeException('Falsche Sperre');
    }
    echo "A8 worker OK\n";
    return;
}
if (getenv('KRONE_A8_PARALLEL')) {
    $parallel=static function($elapsed) {
        static $tested=[];
        $owner=Auto::generating()?'generate':'send';
        if (isset($tested[$owner])) return $elapsed;
        $tested[$owner]=true;
        foreach (($owner==='generate'?['generate','send','manual']:['send']) as $kind) {
            putenv('KRONE_A8_WORKER='.$kind);
            $workers=[];
            for ($n=0;$n<($kind==='manual'?1:8);$n++) {
                $proc=proc_open([PHP_BINARY,getenv('KRONE_PHASE3B4_WPCLI'),'eval-file','--use-include',__FILE__],
                    [1=>['pipe','w'],2=>['pipe','w']],$pipes,ABSPATH);
                $workers[]=[$proc,$pipes];
            }
            foreach ($workers as [$proc,$pipes]) {
                $output=stream_get_contents($pipes[1]);
                $err=stream_get_contents($pipes[2]);
                fclose($pipes[1]);
                fclose($pipes[2]);
                if (proc_close($proc)!==0 || !str_contains($output,'A8 worker OK')) throw new RuntimeException($output.$err);
            }
            echo 'A8 parallel '.$owner.' vs '.$kind.' '.count($workers)." OK\n";
        }
        putenv('KRONE_A8_WORKER');
        return $elapsed;
    };
    add_filter('krone_test_elapsed',$parallel);
}
$paid=$make(1);
$open=$make(2,false);
$clock+=4*3600;
$run('generate');
$get($paid);
$run('send');
if (isset($parallel)) remove_filter('krone_test_elapsed',$parallel);
$verify($paid);
$verify($open);
$nine=[];
for ($n=3;$n<=11;$n++) $nine[]=$make($n);
$paused['generate']=true;
$run('generate',false);
$paused['generate']=false;
$noTime=static fn()=>59;
add_filter('krone_test_elapsed',$noTime);
a4($run('generate')['status']==='Zeitbudget erreicht' && !$store->findByBooking($nine[0]),'Budget vor Reservierung');
remove_filter('krone_test_elapsed',$noTime);
for ($page=0;$page<3;$page++) a4($run('generate')['counts']['issued']===3,'Dreierbatch');
$run('generate');
$paused['send']=true;
$run('send',false);
$paused['send']=false;
add_filter('krone_test_elapsed',$noTime);
a4($run('send')['counts']['processed']===0,'Budget vor Transport');
remove_filter('krone_test_elapsed',$noTime);
for ($page=0;$page<3;$page++) a4($run('send')['counts']['accepted_by_mailer']===3,'Drei angenommen');
foreach ($nine as $id) $verify($id);
$late=$make(12,true,false);
$run('generate');
a4(!$store->findByBooking($late),'Fehlende Freigabe');
proof($late,'stripe');
$run('generate');
$run('send');
$verify($late);
foreach (['reserved','pdf','handoff','queued'] as $index=>$point) {
    $id=$make(13+$index);
    $fail=static function($stage)use($point){ if ($stage===$point) throw new RuntimeException('Test interruption'); };
    add_action('krone_test_issue_checkpoint',$fail);
    $run('generate',false);
    remove_action('krone_test_issue_checkpoint',$fail);
    $first=$store->findByBooking($id);
    $run('generate');
    a4($get($id)[0]['invoice_number']===$first['invoice_number'],'Wiederanlauf '.$point);
    $run('send');
    $verify($id);
}
$clock+=2*3600;
$mid=$make(17);
$changed=$make(18);
$refund=$make(19);
$run('generate');
[$original,$frozen]=$get($mid);
a4(wp_date('H:i',$clock,new DateTimeZone('Europe/Berlin'))==='23:50','Kontrollzeit');
$clock+=1200;
$wpdb->update($orders,['totpaid'=>'0.00'],['id'=>$changed]);
refundTest($refund,'90','pending');
a4($run('send',false)['counts']['blocked']===3,'Mitternacht, Zahlung und Refund gesperrt');
$run('generate');
proof($mid,'stripe');
$mailer=new Krone_Invoice_Mailer($store);
$again=$mailer->resume((int)$frozen['id'],$admin);
a4($again['status']==='accepted_by_mailer' && $again['message_snapshot']===$frozen['message_snapshot']
    && $store->findIssuedByBooking($mid)===$original,'Folgetag');
$e=phase3b2VerifyMail(phase3b2ApiJson('/api/v1/messages?limit=30')['messages'],$again['recipient_email'],$again['subject'],$original);
echo "SAMPLE $mid ".$original['invoice_number'].' '.$frozen['id'].'->'.$again['id'].' '.$e['id']."\n";
foreach (['2026-03-29'=>23,'2026-10-25'=>25] as $date=>$hours) {
    $ts=(new DateTimeImmutable($date,new DateTimeZone('Europe/Berlin')))->getTimestamp();
    a4(Krone_Payment_Review::sourceDeadline($ts)-$ts===$hours*3600,'Zeitwechsel '.$date);
}
$bad=$make(20);
$recipient=$make(21);
$run('generate');
[$doc]=$get($bad);
$path=WP_CONTENT_DIR.'/krone-private-invoices/'.$doc['pdf_relative_path'];
$copy=file_get_contents($path);
$wpdb->update($orders,['custmail'=>'changed@example.test'],['id'=>$recipient]);
try {
    file_put_contents($path,'%PDF-test');
    a4($run('send',false)['counts']['blocked']===2,'Empfänger und Integrität');
} finally {
    file_put_contents($path,$copy);
}
$temporary=$make(22);
$unclear=$make(23);
$aborted=$make(24);
$run('generate');
[$d,$j]=$get($aborted);
$store->claimMailJob((int)$j['id'],wp_generate_uuid4(),(int)$d['id'],$d);
$store->releaseMailDocumentLock((int)$d['id']);
$wpdb->query("UPDATE $jobs SET lease_expires_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 SECOND) WHERE id=".(int)$j['id']);
$fake=static fn()=>new class implements Krone_Invoice_Mail_Transport {
    public function send(array $m,string $path,string $hash,int $size): array {
        return str_contains($m['recipient'],'-22@') ? ['status'=>'failed','error_code'=>'smtp_temporary']
            : ['status'=>'unknown','error_code'=>'smtp_result_unknown'];
    }
};
add_filter('krone_test_transport',$fake);
$report=$run('send',false);
a4($report['counts']['unknown']===2 && $report['counts']['failed']===1,'Lease und unklare Annahme');
$retry=(int)$get($temporary)[1]['id'];
for ($i=0;$i<3;$i++) {
    a4($run('send')['counts']['processed']===0,'Kein früher Retry');
    $wpdb->query("UPDATE $attempts SET finished_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 16 MINUTE) WHERE job_id=$retry");
    $run('send',$i===2);
}
remove_filter('krone_test_transport',$fake);
a4((int)$get($temporary)[1]['attempt_count']===3 && (int)$get($unclear)[1]['attempt_count']===1,'Retrylimit');
$smtp=new Krone_Tracked_SMTP();
(new ReflectionProperty($smtp,'deadline'))->setValue($smtp,0);
a4(!(new ReflectionMethod($smtp,'sendCommand'))->invoke($smtp,'DATA','DATA',354),'SMTP-Zeitgrenze');
$future=$make(25);
$wpdb->update($orders,['checkout'=>time()+86400],['id'=>$future]);
$cancel=$make(26);
cancelBooking($cancel);
$ota=$make(27);
$wpdb->update($orders,['channel'=>'ota','idorderota'=>123],['id'=>$ota]);
$native=$make(28);
$wpdb->query("INSERT INTO {$wpdb->prefix}vikbooking_invoices (idorder,number) VALUES ($native,123)");
$wpdb->insert($cron,['id'=>$seed+3,'class_file'=>'invoices_generator','cron_name'=>'A8 simulation','published'=>1]);
$run('generate',false);
$run('send',false);
$wpdb->delete($cron,['id'=>$seed+3]);
$run('generate');
foreach ([$future,$cancel,$ota,$native] as $id) a4(!$store->findByBooking($id),'Ausgeschlossen '.$id);
$delayed=$make(29,true,false);
$next=$make(30);
$run('generate');
a4(!$store->findByBooking($delayed) && !$store->findByBooking($next),'Cursor hinter ungeprüfter Buchung');
proof($delayed,'stripe');
$run('generate');
$run('generate');
$run('send');
$verify($delayed);
$verify($next);
putenv('KRONE_A8_RESTART='.$seed);
$proc=proc_open([PHP_BINARY,getenv('KRONE_PHASE3B4_WPCLI'),'eval-file','--use-include',__FILE__],
    [1=>['pipe','w'],2=>['pipe','w']],$pipes,ABSPATH);
$out=stream_get_contents($pipes[1]);
$err=stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
putenv('KRONE_A8_RESTART');
if (proc_close($proc)!==0 || !str_contains($out,'A8 disconnected')) throw new RuntimeException($out.$err);
$before=$store->findByBooking($seed+31);
a4($before['status']==='number_reserved','Abbruch nach Commit');
$restart=$make(31,true,false);
$run('generate');
$run('generate');
a4($get($restart)[0]['invoice_number']===$before['invoice_number'],'Prozesswechsel ohne Nummernverlust');
$run('send');
$verify($restart);
foreach (['deposit','final'] as $type) a4blocked(fn()=>Krone_Accounting_Profile::document(['document_type'=>$type]),'');
ob_start();
Auto::display();
$panel=ob_get_clean();
a4(str_contains($panel,'Angenommen') && str_contains($panel,'Blockiert') && !str_contains($panel,'@example.test'),'Übersicht ohne Kundendaten');
a4(Krone_Accounting_Profile::productionReason('cron')!=='' && Krone_Accounting_Profile::productionReason('issue')!==''
    && Krone_Accounting_Profile::productionReason('mail')!=='','Produktionssperren');
echo "END OK\n";
