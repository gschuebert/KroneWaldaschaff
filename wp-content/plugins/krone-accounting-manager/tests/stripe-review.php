<?php
declare(strict_types=1);

if (!defined('WP_CLI') || !WP_CLI || !Krone_Accounting_Profile::cliTest()
    || wp_get_environment_type()!=='local') throw new RuntimeException('Nur lokal testen.');

$charge=['id'=>'ch_Test','payment_intent'=>'pi_Test','status'=>'succeeded','paid'=>true,
    'captured'=>true,'refunded'=>false,'disputed'=>false,'livemode'=>false,'currency'=>'eur',
    'amount'=>22000,'amount_captured'=>22000,'amount_refunded'=>0,'created'=>time()-60];
$pi=['id'=>'pi_Test','status'=>'succeeded','livemode'=>false,'currency'=>'eur','amount'=>22000,
    'amount_received'=>22000,'amount_capturable'=>0,'latest_charge'=>$charge];
$session=['mode'=>'payment','status'=>'complete','payment_status'=>'paid','metadata'=>['booking_id'=>'123'],
    'livemode'=>false,'currency'=>'eur','amount_total'=>22000,'payment_intent'=>$pi];
$check=static fn(array $s)=>Krone_Stripe_Review::evidence($s,123,'pi_Test',22000);
if ($check($session)['reference']!=='ch_Test') throw new RuntimeException('Charge fehlt');
$cases=[['metadata'=>['booking_id'=>'124']],['livemode'=>true],['currency'=>'usd'],['mode'=>'setup'],
    ['amount_total'=>20000],['payment_status'=>'unpaid'],['status'=>'open']];
foreach (['id'=>'pi_Other','amount_received'=>21000,'status'=>'requires_capture','livemode'=>true] as $k=>$v) {
    $cases[]=['payment_intent'=>[$k=>$v]];
}
foreach (['payment_intent'=>'pi_Other','disputed'=>true,'amount_refunded'=>100,'captured'=>false,
    'amount_captured'=>1,'refunded'=>true,'paid'=>false,'livemode'=>true,'created'=>null] as $k=>$v) {
    $cases[]=['payment_intent'=>['latest_charge'=>[$k=>$v]]];
}
foreach ($cases as $i=>$changes) {
    try { $check(array_replace_recursive($session,$changes)); }
    catch (DomainException $e) { continue; }
    throw new RuntimeException('Unerwartete Freigabe '.$i);
}
echo 'OK Stripe, '.count($cases).' Abweichungen gesperrt'.PHP_EOL;
