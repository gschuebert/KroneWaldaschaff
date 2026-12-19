<?php
declare(strict_types=1);
// No WordPress bootstrap, database, network or mail transport.
if (PHP_SAPI!=='cli' || defined('ABSPATH')) exit(1);
require __DIR__.'/../includes/class-accounting-profile.php';
require __DIR__.'/../includes/class-production.php';
define('ABSPATH',__DIR__.'/');
require __DIR__.'/../includes/class-ota.php';
require __DIR__.'/../includes/class-mail-recipient.php';
function is_email($mail) {return filter_var($mail,FILTER_VALIDATE_EMAIL);}
require __DIR__.'/../includes/class-accounting-rules.php';
require __DIR__.'/../includes/class-stripe-review.php';
function wp_get_environment_type(): string {return 'production';}
function wp_timezone(): DateTimeZone {return new DateTimeZone("Europe/Berlin");}
function wp_date($format): string {return '2026-12-16';}
function get_option($key,$default=[]) {return ['cutoff'=>55,'since'=>100];}
function expectBlocked(callable $fn): void {
    try {$fn();} catch (DomainException $e) {return;}
    throw new RuntimeException('Unexpected approval');
}
define('KRONE_ACCOUNTING_PROFILE','production');
$plan=Krone_Production::plan();
foreach (['booking.com_Booking.com'=>true,'bookingcom_Booking.com'=>true,'other_Booking.com'=>false,'krone-ota-test_Booking.com'=>false] as $channel=>$expected) {
    if (Krone_OTA_Settlement::bookingCom($channel)!==$expected) throw new RuntimeException('Automatic channel selection');
}
$ota=['id'=>56,'ts'=>101,'channel'=>'bookingcom_Booking.com','idorderota'=>'123456','custmail'=>'guest@guest.booking.com'];
if (!Krone_Production::eligible($ota) || Krone_Mail_Recipient::resolve($ota,['email'=>'prior@example.org'],false)!==$ota['custmail']) throw new RuntimeException('Channel Manager import');
foreach ([['idorderota'=>''],['channel'=>''],['channel'=>Krone_OTA_Settlement::CHANNEL],['ts'=>99]] as $change) {
    if (Krone_Production::eligible($change+$ota)) throw new RuntimeException('Incomplete, simulated or historic import');
}
expectBlocked(fn()=>Krone_Mail_Recipient::resolve(['custmail'=>'invalid']+$ota,[],false));
$stay=['booked'=>'2026-12-16','confirmed'=>'2026-12-16','arrival'=>'2026-12-19',
    'departure'=>'2026-12-20','status'=>'confirmed','channel'=>'direct'];
foreach (['checkout'=>'2026-12-20','checkin'=>'2026-12-19','booking_confirmation'=>'2026-12-16'] as $trigger=>$date) {
    $policy=array_replace($plan,['trigger'=>$trigger]);
    Krone_Production::checkPeriod($policy,$stay,'2026-12-16','2026-12-16',true);
    Krone_Production::checkPeriod($policy,$stay,$date,'2026-12-16');
    if ($trigger!=='booking_confirmation') expectBlocked(fn()=>Krone_Production::checkPeriod($policy,$stay,'2026-12-16'));
}
foreach (['cancelled','standby'] as $status) {
    expectBlocked(fn()=>Krone_Production::checkPeriod($plan,['status'=>$status]+$stay,'2026-12-16',null,true));
}
expectBlocked(fn()=>Krone_Production::checkPeriod($plan,$stay,'2026-12-16','2026-12-17',true));
expectBlocked(fn()=>Krone_Production::checkPeriod($plan,['booked'=>'2026-12-15']+$stay,'2026-12-16',null,true));
foreach ([2026,2027] as $year) {
    foreach (['invoice'=>'RE','cancellation'=>'ST','replacement'=>'ER'] as $type=>$prefix) {
        if (Krone_Production::series($plan,$type,$year)!==['prefix'=>$prefix.'-'.$year,'start'=>1,'width'=>6]) throw new RuntimeException('Series');
    }
}
foreach ([2025,2028] as $year) expectBlocked(fn()=>Krone_Production::series($plan,'invoice',$year));
foreach ([[55,101,'',false],[56,99,'',false],[56,101,'OTA',false],[56,101,'',true]] as [$id,$ts,$channel,$ok]) {
    if (Krone_Production::eligible(compact('id','ts','channel'))!==$ok) throw new RuntimeException('Boundary');
}
$proof=['environment'=>'production','source'=>'cash','reference'=>'Bar-123','approved'=>true,'expires'=>time()+60];
Krone_Production::checkProof($proof);
Krone_Production::checkProof(['expires'=>time()-86400]+$proof); // unchanged approval from yesterday
foreach ([['reference'=>'TST-123'],['environment'=>'local'],['approved'=>false],['expires'=>0]] as $bad) expectBlocked(fn()=>Krone_Production::checkProof($bad+$proof));
$charge=['id'=>'ch_Test','payment_intent'=>'pi_Test','status'=>'succeeded','paid'=>true,
    'captured'=>true,'refunded'=>false,'disputed'=>false,'livemode'=>false,'currency'=>'eur',
    'amount'=>22000,'amount_captured'=>22000,'amount_refunded'=>0,'created'=>time()-60];
$pi=['id'=>'pi_Test','status'=>'succeeded','livemode'=>false,'currency'=>'eur','amount'=>22000,
    'amount_received'=>22000,'amount_capturable'=>0,'latest_charge'=>$charge];
$session=['mode'=>'payment','status'=>'complete','payment_status'=>'paid','metadata'=>['booking_id'=>'123'],
    'livemode'=>false,'currency'=>'eur','amount_total'=>22000,'payment_intent'=>$pi];
$check=static fn(array $s)=>Krone_Stripe_Review::evidence($s,123,'pi_Test',22000);

expectBlocked(fn()=>$check($session));
foreach (['test'=>false,'live'=>true] as $mode=>$live) {
    if (Krone_Stripe_Review::keyMode('sk_'.$mode.'_Fixture')!==$live) throw new RuntimeException('Key mode');
}
if (Krone_Stripe_Review::keyMode('invalid')!==null) throw new RuntimeException('Invalid key');
$sandbox=static fn(array $s,?array $r=null)=>Krone_Stripe_Review::evidence($s,123,'pi_Test',22000,$r,false);
if ($sandbox($session)['reference']!=='ch_Test') throw new RuntimeException('Sandbox fixture');
$refunded=$session;
$refunded['payment_intent']['latest_charge']['refunded']=true;
$refunded['payment_intent']['latest_charge']['amount_refunded']=22000;
$refund=['id'=>'re_Test','amount'=>22000,'payment_intent'=>'pi_Test','charge'=>'ch_Test','livemode'=>false,
    'created'=>time(),'currency'=>'eur','status'=>'succeeded'];
$sandbox($refunded,$refund);
expectBlocked(fn()=>$sandbox($refunded,['livemode'=>true]+$refund));
$session['livemode']=true;
expectBlocked(fn()=>$sandbox($session));
$session['payment_intent']['livemode']=true;
expectBlocked(fn()=>$check($session));
$session['payment_intent']['latest_charge']['livemode']=true;
if ($check($session)['reference']!=='ch_Test') throw new RuntimeException('Live fixture');
define('KRONE_TEST_FROM','');
if (Krone_Accounting_Profile::live()) throw new RuntimeException('Mixed profile');
echo "OK 4.2".PHP_EOL;
