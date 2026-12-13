<?php
declare(strict_types=1);

define('KRONE_A5_FIXTURES', true);
global $store;
require __DIR__.'/phase3c4.php';

use Krone_Refund_Review as Refund;

function cancelBooking(int $id): void {
    global $wpdb,$orders;
    $wpdb->update($orders,['status'=>'cancelled'],['id'=>$id]);
}
function refundTest(int $id,string $amount,string $status='confirmed',string $suffix='',array $extra=[]): array {
    $s = Refund::state($id);
    $p = $s['payment'];
    $stripe = ($p['source'] ?? '')==='a4-stripe';
    return Refund::save($id,$extra+['hash'=>$s['hash'],'payment'=>$p['reference'] ?? '','verified'=>'1',
        'reference'=>($stripe?'re_TST':'TST-R').$id.$suffix,'amount'=>$amount,'status'=>$status,
        'when'=>'2025-10-12T13:15','source'=>$stripe?'dashboard':substr($p['source'] ?? '',3),
        'intent'=>'pi_TST'.$id,'account'=>'acct_TST','currency'=>'EUR']);
}
function decide(int $id,string $rule='free'): array {
    return Refund::save($id,['hash'=>Refund::state($id)['hash'],'verified'=>'1','rule'=>$rule,'evidence'=>'TST-A5']);
}
function correctionArgs(array $doc,string $type): array {
    global $store;
    $change = $type==='discount' ? ['position'=>'0','gross_cents'=>'6000'] : ['claim_cancelled'=>'1'];
    $p = (new Krone_Invoice_Correction_Case($store))->preview($doc,$type,'TST Anspruch geprüft','TST-A5',$change);
    return [(int)$doc['id'],$type,$p['reason'],$p['evidence'],$change,$p['hash']];
}
function parallelTest(int $id,string $mode): void {
    putenv('KRONE_A5_WORKER='.$id);
    putenv('KRONE_A5_MODE='.$mode);
    $workers = [];
    for ($i=0;$i<2;$i++) {
        $proc=proc_open([PHP_BINARY,getenv('KRONE_3B7_WPCLI'),'eval-file','--use-include',__FILE__],
            [1=>['pipe','w'],2=>['pipe','w']],$pipes,ABSPATH);
        $workers[]=[$proc,$pipes];
    }
    putenv('KRONE_A5_WORKER');
    foreach ($workers as [$proc,$pipes]) {
        $out=stream_get_contents($pipes[1]);
        $err=stream_get_contents($pipes[2]);
        if (proc_close($proc) || strpos($out,'worker OK')===false) throw new RuntimeException($out.$err);
    }
}
if (defined('KRONE_A7_FIXTURES')) return;
$worker=(int)getenv('KRONE_A5_WORKER');
if ($worker) {
    fixture('200.00','P0',[],'200.00',$worker);
    cancelBooking($worker);
    if (getenv('KRONE_A5_MODE')==='refund') refundTest($worker,'200');
    else $issuer->issueCorrectionCase(...json_decode(getenv('KRONE_A5_ARGS'),true));
    echo "worker OK\n";
    return;
}
$id=fixture('0.00');
$wpdb->update($orders,['checked'=>-1],['id'=>$id]);
a4blocked(fn()=>decide($id),'Nichtantritt');
a4blocked(fn()=>proof($id,'open'),'Nichtantritt');
$id=fixture('90.00','P0');
proof($id,'stripe');
cancelBooking($id);
decide($id);
$wpdb->update($orders,['totpaid'=>'89.99'],['id'=>$id]);
a4(!Refund::state($id)['approved'],'Geänderter Zahlungsstand');
wp_set_current_user(0);
a4blocked(fn()=>refundTest($id,'10'),'');
wp_set_current_user($admin);
$id=fixture('0.00');
cancelBooking($id);
cancelBooking($id);
a4(decide($id)['balance']===0 && !$store->findByBooking($id),'T08 ohne Original');
a4blocked(fn()=>$issuer->issueBooking($id),'');
a4blocked(fn()=>refundTest($id,'1'),'');
$preview=$generator->preview($id-1,true);
a4(!$preview['eligible_count'],'Generator gesperrt');
$id=fixture('200.00','P0',[],'200.00');
proof($id,'stripe');
cancelBooking($id);
a4(decide($id)['credit']===20000,'T08 vor Rechnung');
a4(refundTest($id,'200')['balance']===0 && !$store->findByBooking($id),'Gast-Refund');
foreach (['open','pending','confirmed','partial','failed'] as $test) {
    $free=$test==='open';
    $id=fixture($free?'0.00':'90.00',$free?'':'P0');
    proof($id,$free?'open':'stripe');
    $original=$issuer->issueBooking($id)['document'];
    cancelBooking($id);
    if (!$free) refundTest($id,$test==='partial'?'50':'90',$test==='partial'?'confirmed':$test);
    $s=decide($id);
    $params=correctionArgs($original,$free?'unpaid':'paid');
    $case=$issuer->issueCorrectionCase(...$params);
    $storno=$store->byId((int)$case['cancellation_id']);
    a4((int)$storno['original_gross_cents']===-9000 && (int)$storno['tax_cents']===-(int)$original['tax_cents']
        && $store->byId((int)$original['id'])===$original && (int)$issuer->issueCorrectionCase(...$params)['id']===(int)$case['id']
        && $s['credit']===['open'=>0,'pending'=>9000,'confirmed'=>0,'partial'=>4000,'failed'=>9000][$test],
        "MUSTER $test $id ".$original['invoice_number'].' '.$storno['invoice_number']);
    a4(Krone_Payment_Review::mail($storno)>0,'Korrekturversand geprüft');
    if ($test==='pending') {
        $mailer = new Krone_Invoice_Mailer($store,null,new class implements Krone_Invoice_Mail_Transport {
            public function send(array $message,string $pdfPath,string $expectedHash,int $expectedBytes): array {
                throw new RuntimeException('Transport trotz geändertem Prüfstand erreicht.');
            }
        });
        $job=$mailer->queueOnly((int)$storno['id'],'a4@example.test','de',wp_generate_uuid4(),$admin);
        Refund::save($id,['hash'=>Refund::state($id)['hash'],'verified'=>'1','rule'=>'free','evidence'=>'TST-CHANGED']);
        $dispatch=new ReflectionMethod($mailer,'dispatch');
        $dispatch->setAccessible(true);
        a4($dispatch->invoke($mailer,(int)$job['id'],$admin)['status']==='blocked','Veralteter Stornoversand');
    }
}
$id=fixture('200.00','P0',[],'200.00');
proof($id,'stripe');
$doc=$issuer->issueBooking($id)['document'];
cancelBooking($id);
decide($id);
$args=correctionArgs($doc,'paid');
putenv('KRONE_A5_ARGS='.json_encode($args));
parallelTest($id,'correction');
parallelTest($id,'refund');
$s=Refund::state($id);
a4($s['balance']===0 && count($s['rows'])===1 && $s['case']['state']==='issued','T09 parallel, Refund zuletzt');
a4blocked(fn()=>Krone_Payment_Review::mail($store->byId((int)$s['case']['cancellation_id'])),'erneut');
a4blocked(fn()=>refundTest($id,'199'),'Referenz');
a4blocked(fn()=>refundTest($id,'200','confirmed','',['currency'=>'USD']),'');
$ref='re_TST'.$id;
$id=fixture('200.00','P0',[],'200.00');
proof($id,'stripe');
$doc=$issuer->issueBooking($id)['document'];
cancelBooking($id);
$wpdb->update($orders,['total'=>'0','totpaid'=>'0','refund'=>'200'],['id'=>$id]);
$wpdb->insert($history,['idorder'=>$id,'type'=>'RF','dt'=>'2025-10-12 13:15:00','total'=>0,'totpaid'=>0,'data'=>'{"amount_paid":200}']);
a4blocked(fn()=>decide($id),'');
a4blocked(fn()=>refundTest($id,'200','confirmed','',['reference'=>$ref]),'Referenz');
refundTest($id,'200','confirmed','',['source'=>'vbo']);
a4(count(refundTest($id,'200')['rows'])===1,'Dashboard und VBO identisch');
decide($id);
$case=$issuer->issueCorrectionCase(...correctionArgs($doc,'paid'));
a4((int)$store->byId((int)$case['cancellation_id'])['original_gross_cents']===-20000,'T09 RF zuerst');
$id=fixture('200.00','P0',[],'200.00');
proof($id,'stripe');
$doc=$issuer->issueBooking($id)['document'];
decide($id,'replacement');
$args=correctionArgs($doc,'discount');
$s=refundTest($id,'50');
a4(!$s['case'] && $s['booking']==='confirmed' && !$s['approved'],'Dashboard unabhängig');
a4blocked(fn()=>$issuer->issueCorrectionCase(...$args),'');
a4blocked(fn()=>refundTest($id,'151','confirmed','X'),'');
a4blocked(fn()=>refundTest($id,'1','confirmed','',['reference'=>'']),'');
$s=refundTest($id,'30','pending','B');
a4($s['balance']===15000 && $s['pending']===3000,'T10 vorgemerkt');
a4(Refund::remaining($s['balance'],$s['pending'],4000)===8000,'T10 Rechenbeispiel 80');
a4blocked(fn()=>decide($id,'fee'),'Gebühr');
$s=refundTest($id,'30','failed','B');
a4($s['balance']===15000 && !$s['pending'],'T10 fehlgeschlagen');
a4(Refund::remaining($s['balance'],$s['pending'],4000)===11000,'T10 Rechenbeispiel 110');
ob_start();
Refund::form($s);
$form=ob_get_clean();
a4(strpos($form,'fehlgeschlagen')!==false && strpos($form,'ch_TST'.$id)!==false,'Rückflussmaske');
decide($id,'replacement');
$args=correctionArgs($doc,'discount');
$failure=static function(){throw new RuntimeException('T11');};
add_action('krone_correction_case_checkpoint',$failure);
try { $issuer->issueCorrectionCase(...$args); throw new LogicException('Abbruch fehlt'); }
catch (RuntimeException $e) { a4($e->getMessage()==='T11','Abbruch'); }
remove_action('krone_correction_case_checkpoint',$failure);
$case=$issuer->resumeCorrectionCase($id);
$preview=json_decode($case['snapshot'],true);
a4($preview['allocated']===14000 && $preview['excess']===1000 && $case['state']==='issued','T11 Ersatz');
$replacement=$store->byId((int)$case['replacement_id']);
$snapshot=json_decode($replacement['draft_snapshot'],true);
a4(!isset($snapshot['payment_review']) && $snapshot['correction']['payment']['paid']===15000,
    "MUSTER Ersatz $id ".$doc['invoice_number'].' '.$store->byId((int)$case['cancellation_id'])['invoice_number'].' '.$replacement['invoice_number']);
a4(Krone_Payment_Review::mail($store->byId((int)$case['replacement_id']))>0,'Ersatzversand');
foreach (['bank','cash','terminal'] as $method) {
    $id=fixture('90.00','PU');
    proof($id,$method);
    a4(refundTest($id,'90','pending')['balance']===9000,$method.' offen');
    a4(refundTest($id,'90','confirmed')['balance']===0,$method.' bestätigt');
    $wpdb->insert($history,['idorder'=>$id,'type'=>'RU','dt'=>'2025-10-12 13:15:00','total'=>90,'totpaid'=>90]);
    $wpdb->update($orders,['refund'=>'90.00'],['id'=>$id]);
    a4(Refund::state($id)['returned']===9000,'RU ohne Doppelabzug');
    if ($method==='terminal') {
        $id=fixture('90.00','PU');
        proof($id,$method);
        a4(refundTest($id,'90','failed')['balance']===9000,'Terminalabbruch');
    }
}
echo "T08 T09 T10 T11 OK\n";
ob_end_flush();
