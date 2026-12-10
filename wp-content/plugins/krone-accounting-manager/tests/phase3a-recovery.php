<?php
if (PHP_SAPI !== 'cli' || !defined('ABSPATH')) exit(1);
require_once dirname(__DIR__) . '/includes/class-accounting-draft.php';
require_once dirname(__DIR__) . '/includes/class-invoice-store.php';
require_once dirname(__DIR__) . '/includes/class-invoice-issuer.php';

$rule=['version'=>'TEST-2026-1','valid_from'=>'2026-01-01','currency'=>'EUR','room_rate'=>700,'components'=>[['name'=>'Frühstück Speisen','unit_cents'=>700,'rate'=>700],['name'=>'Frühstück Getränke','unit_cents'=>300,'rate'=>1900]]];
$room=['id'=>'98','gross'=>7000,'guests'=>1,'nights'=>1,'first_date'=>'2026-12-09','last_date'=>'2026-12-10','breakfast'=>['included'=>true,'status'=>'resolved','included_people'=>1,'source'=>'synthetic_test']];
$draft=(new Krone_Accounting_Draft())->build(['id'=>900098,'revision'=>'recovery-test','channel'=>'synthetic','currency'=>'EUR','gross'=>7000],[$room],$rule);
$store=new Krone_Invoice_Store();
$issuer=new Krone_Invoice_Issuer($store);
$issued=$issuer->issueDraft($draft,['customer'=>['name'=>'Recovery Test','address'=>'Synthetic']]);
$id=(int)$issued['document']['id'];
$store->updateDocument($id,['status'=>'failed','failure_code'=>'archive_write_failed','failure_message'=>'Simulated local archive failure','pdf_relative_path'=>null,'pdf_sha256'=>null,'pdf_bytes'=>null,'finalized_at'=>null,'updated_at'=>gmdate('Y-m-d H:i:s')]);
try{$retried=$issuer->retry($id); echo $retried['status'].'|'.$retried['document']['invoice_number'].'|'.($retried['document']['failure_code']??'none').PHP_EOL;}catch(Throwable $e){echo 'error|'.$e->getMessage().PHP_EOL;}
