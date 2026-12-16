<?php
/**
 * Plugin Name: Krone Accounting Manager
 * Description: Steuerliche Abrechnungsentwürfe und Vorschau für VikBooking.
 * Version: 0.3.28
 * Requires PHP: 8.1
 */

defined('ABSPATH') || exit;

add_action('admin_menu', static function () {
    require_once __DIR__ . '/includes/class-accounting-draft.php';
    require_once __DIR__ . '/includes/class-accounting-rules.php';
    require_once __DIR__ . '/includes/class-booking-draft.php';
    require_once __DIR__ . '/includes/class-invoice-store.php';
    require_once __DIR__ . '/includes/class-invoice-generator.php';
    require_once __DIR__ . '/includes/class-accounting-admin.php';
    (new Krone_Accounting_Admin(new Krone_Accounting_Rules()))->register();
});

define('KRONE_ACCOUNTING_VERSION', '0.3.28');
require_once __DIR__ . '/includes/class-refund-review.php';
require_once __DIR__ . '/includes/class-ota.php';
require_once __DIR__ . '/includes/class-payment-review.php';
require_once __DIR__ . '/includes/class-accounting-profile.php';
if (defined('KRONE_ACCOUNTING_PROFILE') && KRONE_ACCOUNTING_PROFILE==='artfiles-test') {
    add_filter('pre_wp_mail',[Krone_Accounting_Profile::class,'restrictTestMail'],PHP_INT_MAX,2);
    // SMTP extensions can add copies after pre_wp_mail. Recheck the final envelope.
    add_action('phpmailer_init',static function($mailer) {
        $addresses=array_keys($mailer->getAllRecipientAddresses());
        if (count($addresses)!==1 || !Krone_Accounting_Profile::permitted($addresses[0])) {
            $mailer->clearAllRecipients();
        }
    },PHP_INT_MAX);
}
add_action('vikbooking_after_display_booking',[Krone_OTA_Settlement::class,'guestView']);
require_once __DIR__ . '/includes/class-native-services.php';
define('KRONE_ACCOUNTING_TEST_NUMBER_PREFIX', 'TST-2026');

add_action('vikbooking_create_cron_jobs_factory', static function ($factory): void {
    $jobDirectory = __DIR__ . '/cronjobs';
    if (!is_object($factory) || !method_exists($factory, 'addIncludePath')) {
        throw new RuntimeException('VikBooking-Cronjob-Factory ist nicht verfügbar; Krone-Cronjobs wurden nicht registriert.');
    }
    if (!is_dir($jobDirectory)) {
        throw new RuntimeException('Accounting-Manager-Cronjob-Verzeichnis fehlt.');
    }
    $factory->addIncludePath($jobDirectory);
}, 10, 1);

if (function_exists('register_activation_hook')) register_activation_hook(__FILE__, static function () {
    require_once __DIR__ . '/includes/class-invoice-store.php';
    (new Krone_Invoice_Store())->ensureTables();
});

add_action('plugins_loaded', static function () {
    add_filter('vikbooking_before_save_booking_history', [Krone_Native_Services::class, 'beforeInsert'], 10, 2);
    add_action('vikbooking_after_save_booking_history', [Krone_Native_Services::class, 'observe']);
    require_once __DIR__ . '/includes/class-accounting-rules.php';
    require_once __DIR__ . '/includes/class-invoice-store.php';
    require_once __DIR__ . '/includes/class-invoice-admin.php';
    $store = new Krone_Invoice_Store();
    if (wp_get_environment_type() === 'local' && defined('KRONE_ACCOUNTING_ISOLATED_TEST') && KRONE_ACCOUNTING_ISOLATED_TEST
        && defined('DISABLE_WP_CRON') && DISABLE_WP_CRON && !get_option('krone_a5_register')) {
        $store->ensureTables();
        if (!$GLOBALS['wpdb']->last_error) update_option('krone_a5_register', 1, false);
    }
    $download = new Krone_Invoice_Download($store, new Krone_Invoice_Integrity($store));
    add_action('admin_post_krone_invoice_download', [$download, 'single']);
    add_action('admin_post_krone_invoice_zip', [$download, 'bulk']);
    require_once __DIR__ . '/includes/class-invoice-generator.php';
    require_once __DIR__.'/includes/class-stripe-review.php';
    require_once __DIR__.'/includes/class-accounting-desk.php';
    if (wp_get_environment_type()==='local' && class_exists('Krone_Mailpit_Transport')) {
        add_filter('pre_wp_mail',[Krone_Mailpit_Transport::class,'capture'],PHP_INT_MAX,2);
    }
    if (Krone_Accounting_Profile::live() || (Krone_Accounting_Profile::testSite() && Krone_Accounting_Profile::mode()==='local')) Krone_Accounting_Desk::register();
    add_action('admin_init',static function()use($store){
        if (current_user_can('activate_plugins') && get_option('krone_invoice_schema')!==KRONE_ACCOUNTING_VERSION) {
            $store->ensureTables();
        }
    });
    add_action('admin_menu', static function () {
        $store = new Krone_Invoice_Store();
        (new Krone_Invoice_Admin($store))->register();
        (new Krone_Invoice_Generator($store))->register();
    });
}, 20);

if (defined('WP_CLI') && WP_CLI && is_file(__DIR__.'/local/prototype.php')) require_once __DIR__.'/local/prototype.php';
