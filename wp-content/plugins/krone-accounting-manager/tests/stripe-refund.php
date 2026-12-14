<?php
declare(strict_types=1);

define('KRONE_A5_FIXTURES',true);
global $store,$issuer,$orders,$history,$wpdb;
require __DIR__.'/phase3c4.php';
require __DIR__.'/stripe-review.php';

$charge['refunded']=true;
$charge['amount_refunded']=22000;
$session['payment_intent']['latest_charge']=$charge;
$refund=['id'=>'re_Test','amount'=>22000,'payment_intent'=>'pi_Test','charge'=>'ch_Test','currency'=>'eur',
    'status'=>'succeeded','created'=>time()-10];
$validate=static fn($r)=>Krone_Stripe_Review::evidence($session,123,'pi_Test',22000,$r);
a4($validate($refund)['reference']==='ch_Test','Stripe-Vollerstattung');
foreach (['charge'=>'ch_other','currency'=>'usd','payment_intent'=>'pi_other','amount'=>12000,
    'created'=>time()+1000,'status'=>'pending','id'=>'other'] as $k=>$v) {
    a4blocked(fn()=>$validate([$k=>$v]+$refund),'Vollerstattung');
}
a4blocked(fn()=>$check($session),'Erstattung');
// As in A5, retain payment and audit evidence with the archived synthetic document.
foreach ([false,true] as $withInvoice) {
    $id=fixture('200.00','P0',[],'200.00');
    if ($withInvoice) {
        proof($id,'stripe');
        $doc=$issuer->issueBooking($id)['document'];
    }
    $wpdb->update($orders,['channel'=>'','status'=>'cancelled','idpayment'=>'1=Stripe','paymcount'=>1,
        'total'=>'0','totpaid'=>'0','refund'=>'200'],['id'=>$id]);
    $wpdb->insert($history,['idorder'=>$id,'type'=>'RF','dt'=>'2025-10-12 13:15:00','total'=>0,'totpaid'=>0,'data'=>'{"amount_paid":200}']);
    $s=Krone_Refund_Review::state($id);
    $input=['reference'=>'ch_TST'.$id,'account'=>'acct_TST','intent'=>'pi_TST'.$id,'refund'=>'re_TST'.$id,
        'when'=>'2025-10-10T13:15','refunded_at'=>'2025-10-12T13:15'];
    a4blocked(fn()=>Krone_Refund_Review::acceptStripe($s,['refunded_at'=>'2025-10-01T10:00']+$input),'Zeitpunkt');
    a4(Krone_Refund_Review::state($id)['hash']===$s['hash'],'Rollback');
    $result=Krone_Refund_Review::acceptStripe($s,$input);
    a4($result['approved'] && $result['balance']===0 && $result['returned']===20000,'Saldo');
    a4(count(Krone_Stripe_Review::reconcileRefund($id)['rows'])===1,'Keine Doppelbuchung');
    if ($withInvoice) {
        ob_start();
        (new Krone_Invoice_Correction_Admin($store))->render($doc);
        $html=ob_get_clean();
        a4(str_contains($html,'Korrekturvorschau') && str_contains($html,'Korrektur ausstellen') && !$store->correctionCase($id),'Vorschau ohne Ausstellung');
    } else a4(!$store->findByBooking($id),'Keine Rechnung');
}
ob_end_flush();
