<?php
// Run only with WP-CLI eval-file --use-include on the isolated krone42 fixture.
if (!defined('WP_CLI') || !WP_CLI || DB_NAME!=='krone42') exit(1);
wp_set_current_user(1);
VBOFactory::getPlatform()->getDispatcher();

class Fake431 extends \PHPMailer\PHPMailer\PHPMailer {
 public static $sent=[];
 public function postSend(){ self::$sent[]=$this;return true; }
}
add_filter('pre_wp_mail',function($v){$GLOBALS['phpmailer']=new Fake431(true);return null;},PHP_INT_MAX);
add_action('phpmailer_init',function($m){if(!($m instanceof Fake431)) throw new Exception('unsafe');},-999);
$store=new Krone_Invoice_Store;
$m=new Krone_Invoice_Mailer($store);
$doc=$store->byId(13);
$to=Krone_Mail_Recipient::address($doc);
$p=$m->preview($doc,$to,'auto');

$v=(new Krone_Invoice_Integrity($store))->check($doc);
$send=static fn($hash)=>(new Krone_Production_Mail())->send($p,$v['path'],$hash,(int)$doc['pdf_bytes']);
$hash=$doc['pdf_sha256'];
$check=static function($ok,$msg){if (!$ok) throw new RuntimeException($msg);};
$previous=$GLOBALS['phpmailer'] ?? null;
$check($send(str_repeat('0',64))['status']==='blocked','PDF integrity');
$check($send($hash)['status']==='accepted_by_mailer','WordPress mail');
$f=Fake431::$sent[0];
$check($f->Mailer==='mail' && $f->AltBody===$p['body'] && $f->Body===$p['html'],'MIME');
$check($f->getToAddresses()[0][0]===$to && $f->From===$p['from_email'],'address');
$a=$f->getAttachments();
$check(count($a)===2 && $a[1][2]===$p['filename'] && hash('sha256',$a[1][0])===$hash,'attachment');
$check(str_contains($f->getSentMIMEMessage(),'cid:krone-hotel-logo'),'logo');
$extra=static function($mail){$mail->addBCC('extra@example.org');};
add_action('phpmailer_init',$extra);
$check($send($hash)['status']==='blocked','unexpected copy');
remove_action('phpmailer_init',$extra);
add_filter('pre_wp_mail','__return_false',PHP_INT_MAX);
$check($send($hash)['status']==='failed','rejection');
remove_filter('pre_wp_mail','__return_false',PHP_INT_MAX);
$fail=static function(){throw new RuntimeException();};
add_action('wp_mail_succeeded',$fail);
$check($send($hash)['status']==='unknown','uncertain');
remove_action('wp_mail_succeeded',$fail);
$check(($GLOBALS['phpmailer'] ?? null)===$previous,'mailer cleanup');
wp_mail('ordinary@example.org','ordinary','body');
$check(count(Fake431::$sent)===3 && !Fake431::$sent[2]->getAttachments(),'isolation');
echo "OK WordPress mail\n";
