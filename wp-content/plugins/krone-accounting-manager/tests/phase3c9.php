<?php
declare(strict_types=1);

// Read-only smoke test against the prepared LocalWP booking set.
if (!defined('WP_CLI') || !WP_CLI || wp_get_environment_type()!=='local'
    || Krone_Accounting_Profile::mode()!=='local' || !Krone_Accounting_Profile::cliTest()) {
    throw new RuntimeException('Nur für das lokale Testprofil.');
}
global $wpdb;
ob_start();
wp_set_current_user(get_users(['role'=>'administrator','number'=>1])[0]->ID);
$check=static function(bool $ok,string $label): void {
    if (!$ok) throw new RuntimeException($label);
    echo "OK $label\n";
};
$store=new Krone_Invoice_Store();
foreach ([760051301=>'manual',760051309=>'direct',760051323=>'ota'] as $id=>$source) {
    $row=$wpdb->get_row($wpdb->prepare("SELECT id,sid,channel,idorderota FROM {$wpdb->prefix}vikbooking_orders WHERE id=%d",$id),ARRAY_A);
    $check($row && Krone_Invoice_Generator::channelType($row)===$source,'Quelle '.$source);
}
$panel=Krone_Accounting_Desk::panel(760051323);
$check(str_contains($panel,'Vom Gast noch zu zahlen · 0,00 €') && str_contains($panel,'Differenz<strong>7,00 €'),'OTA-Differenz bleibt beim Vermittler');
$sent=$store->findByBooking(760051299);
$panel=Krone_Accounting_Desk::panel(760051299);
$check($sent && str_contains($panel,$sent['invoice_number']) && str_contains($panel,'Versandhistorie')
    && !str_contains($panel,'Rechnung erstellen'),'Beleg und Historie ohne Doppelausstellung');
$check(str_contains(Krone_Accounting_Desk::panel(700096788),'VikBooking-Rechnung vorhanden'),'Nativer Bestand');
$case=$store->correctionCase(760051304);
$check($case && $case['state']==='issued' && $case['cancellation_id'] && $case['replacement_id']
    && str_contains(Krone_Accounting_Desk::panel(760051304),$store->byId((int)$case['replacement_id'])['invoice_number']),'Korrekturkette');
$check(Krone_Mail_Recipient::address($sent)==='krone-Probe@hotel.invalid'
    && has_filter('pre_wp_mail',[Krone_Mailpit_Transport::class,'capture'])!==false,'Gebundene lokale Adresse und Mailpit');
$jobs=$wpdb->get_results("SELECT class_file,published FROM {$wpdb->prefix}vikbooking_cronjobs
    WHERE class_file IN ('krone_generate_invoices','krone_send_invoices')",OBJECT_K);
$check(count($jobs)===2 && !array_sum(array_column($jobs,'published')) && DISABLE_WP_CRON,'Nur gezielte Läufe');
wp_set_current_user(0);
try {
    Krone_Accounting_Desk::run('generate',[]);
    throw new RuntimeException('Unautorisierter Start');
} catch (DomainException $e) {
    $check(!Krone_Accounting_Desk::localSend(),'Start ohne Anmeldung gesperrt');
}
ob_end_flush();
