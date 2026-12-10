<?php
if (PHP_SAPI !== 'cli' || !defined('ABSPATH')) exit(1);
require_once dirname(__DIR__) . '/includes/class-accounting-draft.php';
require_once dirname(__DIR__) . '/includes/class-invoice-store.php';
require_once dirname(__DIR__) . '/includes/class-invoice-issuer.php';
$rule=['version'=>'TEST-2026-1','valid_from'=>'2026-01-01','currency'=>'EUR','room_rate'=>700,'components'=>[['name'=>'Frühstück Speisen','unit_cents'=>700,'rate'=>700],['name'=>'Frühstück Getränke','unit_cents'=>300,'rate'=>1900]]];
$room=['id'=>'99','gross'=>7000,'guests'=>1,'nights'=>1,'first_date'=>'2026-12-09','last_date'=>'2026-12-10','breakfast'=>['included'=>true,'status'=>'resolved','included_people'=>1,'source'=>'synthetic_test']];
$draft=(new Krone_Accounting_Draft())->build(['id'=>900099,'revision'=>'parallel-test','channel'=>'synthetic','currency'=>'EUR','gross'=>7000],[$room],$rule);
try{$r=(new Krone_Invoice_Issuer())->issueDraft($draft,['customer'=>['name'=>'Parallel Test','address'=>'Synthetic']]); echo $r['status'].'|'.$r['repeated'].'|'.$r['document']['invoice_number'].PHP_EOL;}catch(Throwable $e){echo 'error|'.$e->getMessage().PHP_EOL;}
