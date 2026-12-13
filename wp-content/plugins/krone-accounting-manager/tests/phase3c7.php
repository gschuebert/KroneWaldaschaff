<?php
declare(strict_types=1);

define('KRONE_A7_FIXTURES',true);
require __DIR__.'/phase3c5.php';
require_once __DIR__.'/mailpit-assertions.php';

use Krone_Invoice_Mailer as Mail;
use Krone_Mail_Recipient as Recipient;
use PHPMailer\PHPMailer\PHPMailer;

$mailer=new Mail($store);
$jobs=$wpdb->prefix.'krone_invoice_mail_jobs';
$audit=$wpdb->prefix.'krone_invoice_audit';
$dispatch=new ReflectionMethod(Mail::class,'dispatch');
$queue=fn($doc)=>$mailer->queueOnly((int)$doc['id'],Recipient::address($doc),'de',wp_generate_uuid4(),$admin);
$attempt=fn($job)=>$dispatch->invoke($mailer,(int)$job['id'],$admin);
$fixture=static function(string $case,bool $paid,string $gross='90.00') use($wpdb,$orders): int {
    $id=fixture($paid?$gross:'0.00',$paid?'P0':'',[],$gross);
    $wpdb->update($orders,['custmail'=>'a7-'.$case.'@example.test','custdata'=>wp_json_encode([
        'custname'=>'Mira','custlastname'=>'Test','address'=>'Testweg 1','salutation'=>'Frau'])],['id'=>$id]);
    proof($id,$paid?'stripe':'open');
    return $id;
};
$verify=static function(array $doc,array $job,string $term): void {
    a4($job['status']==='accepted_by_mailer',$job['last_error_message'] ?? 'Mailer');
    $rows=phase3b2ApiJson('/api/v1/messages?limit=30')['messages'];
    $e=phase3b2VerifyMail($rows,$job['recipient_email'],$job['subject'],$doc);
    $detail=phase3b2ApiJson('/api/v1/message/'.$e['id']);
    $html=$detail['HTML'];
    a4(str_contains($html,$doc['service_from']) && str_contains($html,$doc['service_to'])
        && ($doc['document_type']==='cancellation' || str_contains($html,$doc['issue_date']))
        && count($detail['To'])===1 && empty($detail['Cc']) && empty($detail['Bcc']) && count($detail['Inline'] ?? [])===1
        && str_contains($html,'cid:krone-hotel-logo') && str_contains($html,$term)
        && ($job['language']==='de' ? preg_match('/Frau (Mira )?Test/',wp_strip_all_tags($html)) : str_contains($html,'Mira Test'))
        && !preg_match('/erstatt|refund|please pay|überweisen/iu',$html),'Mailpit '.$job['recipient_email'].' '.$doc['invoice_number'].' '.$term);
};
foreach ([[],['custmail'=>'bad'],['custmail'=>'x@guest.booking.com'],['channel'=>'OTA','custmail'=>'x@example.test'],
    ['custmail'=>'x@example.test','custdata'=>'{"billing_email":"y@example.test"}']] as $invalid) {
    a4blocked(fn()=>Recipient::resolve($invalid,[],true),'');
}
a4(Recipient::resolve(['custmail'=>'firma@example.test'],['company'=>'TST','email'=>'firma@example.test'],true)==='firma@example.test','Firma');
a4blocked(fn()=>Recipient::resolve(['custmail'=>'x@example.test'],['email'=>'y@example.test'],true),'');
foreach (['deposit','final'] as $type) a4blocked(fn()=>Krone_Accounting_Profile::document(['document_type'=>$type]),'');
$production=new Krone_Production_Mail();
a4blocked(fn()=>$production->send([], '', '',0),'');
$id=$fixture('paid',true);
$doc=$issuer->issueBooking($id)['document'];
$m=$mailer->preview($doc,Recipient::address($doc),'de');
a4blocked(fn()=>$mailer->preview($doc,'other@example.test','de'),'');
$token=Mail::token($m['content_hash']);
a4(Mail::token($m['content_hash'],$token)===$token,'Vorschau');
a4blocked(fn()=>Mail::token('wrong',$token),'');
$prefix=(time()-901).'.'.wp_generate_uuid4();
$expired=$prefix.'.'.hash_hmac('sha256',$prefix.'|'.$admin.'|'.$m['content_hash'],wp_salt('nonce'));
a4blocked(fn()=>Mail::token($m['content_hash'],$expired),'15 Minuten');
$config=new PHPMailer(true);
$config->isSMTP();
$config->Host='offline.invalid';
$config->SMTPAuth=true;
$config->Username='fixture';
$config->Password=wp_generate_password();
$config->Port=587;
$config->SMTPSecure='tls';
$bytes=file_get_contents(WP_CONTENT_DIR.'/krone-private-invoices/'.$doc['pdf_relative_path']);
$prepare=new ReflectionMethod($production,'prepare');
$probe=fn($pdf)=>$prepare->invoke($production,$config,$m,$pdf,$doc['pdf_sha256'],(int)$doc['pdf_bytes']);
$mime=$probe($bytes);
a4($mime->preSend() && str_contains($mime->getSentMIMEMessage(),'Content-ID: <krone-hotel-logo>')
    && $mime->Sender===$m['from_email'] && count($mime->getReplyToAddresses())===1
    && count($mime->getAllRecipientAddresses())===1 && count($mime->getAttachments())===2,'Offline MIME');
a4blocked(fn()=>$probe(substr($bytes,0,-1).'X'),'');
$config->addBCC('bcc@example.test');
a4blocked(fn()=>$probe($bytes),'');
$job=$queue($doc);
$verify($doc,$attempt($job),'Sehr geehrte Frau');
a4(str_contains($m['body'],'Offen 0,00 EUR'),'Saldo');
$open=$fixture('open',false);
$wpdb->query("UPDATE $audit SET created_at=DATE_SUB(UTC_TIMESTAMP(), INTERVAL 31 MINUTE) WHERE booking_id=$open AND event_type='payment_review'");
$preview=$generator->preview($open-1,true);
$generator->execute($preview,$preview['preview_hash'],true,$admin);
$doc=$store->findIssuedByBooking($open);
a4((int)$doc['booking_id']===$open,'Verzögerter Generator');
$job=$mailer->requestSend((int)$doc['id'],Recipient::address($doc),'en',wp_generate_uuid4(),$admin);
$verify($doc,$job,'Outstanding 90.00 EUR');
foreach (['pending','confirmed','due','credit'] as $case) {
    $replace=in_array($case,['due','credit'],true);
    $id=$fixture($case,$case!=='due',$replace?'200.00':'90.00');
    $original=$issuer->issueBooking($id)['document'];
    if (!$replace) {
        cancelBooking($id);
        refundTest($id,'90',$case);
    } elseif ($case==='credit') refundTest($id,'50');
    decide($id,$replace?'replacement':'free');
    $result=$issuer->issueCorrectionCase(...correctionArgs($original,$replace?'discount':'paid'));
    $doc=$store->byId((int)$result[$replace?'replacement_id':'cancellation_id']);
    $job=$queue($doc);
    $verify($doc,$attempt($job),['due'=>'Offen 140,00 EUR','credit'=>'Guthaben 10,00 EUR'][$case] ?? 'Frau');
}
foreach (['recipient','payment','refund','content','source'] as $case) {
    $id=$fixture($case,true);
    $doc=$issuer->issueBooking($id)['document'];
    if ($case==='refund') {
        cancelBooking($id);
        refundTest($id,'90','pending');
        decide($id);
        $chain=$issuer->issueCorrectionCase(...correctionArgs($doc,'paid'));
        $doc=$store->byId((int)$chain['cancellation_id']);
    }
    $job=$queue($doc);
    if ($case==='refund') {
        refundTest($id,'90','confirmed');
        decide($id);
    }
    if ($case==='recipient') $wpdb->update($orders,['custmail'=>'changed@example.test'],['id'=>$id]);
    if ($case==='payment') $wpdb->update($orders,['totpaid'=>'0.00'],['id'=>$id]);
    if ($case==='content') {
        $message=json_decode($job['message_snapshot'],true);
        $message['body'].=' X';
        $wpdb->update($jobs,['message_snapshot'=>wp_json_encode($message)],['id'=>$job['id']]);
    }
    if ($case==='source') {
        $note=json_decode($wpdb->get_var("SELECT event_message FROM $audit WHERE booking_id=$id AND event_type='payment_review' ORDER BY id DESC LIMIT 1"),true);
        $note['expires']=time()-1;
        $store->audit(null,$id,'payment_review',wp_json_encode($note));
    }
    a4($attempt($job)['status']==='blocked','Sperre '.$case);
}
proof($id,'stripe');
$next=$mailer->resume((int)$job['id'],$admin);
$verify($doc,$next,'Frau');
a4($next['message_snapshot']===$job['message_snapshot'] && $wpdb->get_var("SELECT COUNT(*) FROM $audit WHERE booking_id=$id AND event_type='mail_review_rebound'")==1,'Identische Freigabe');
a4($mailer->resume((int)$job['id'],$admin)['id']===$next['id'],'Kein Doppelversand');
echo "T13 A7 OK\n";
