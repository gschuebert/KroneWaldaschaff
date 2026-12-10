<?php
/**
 * Plugin Name: Krone Accounting Manager
 * Description: Steuerliche Abrechnungsentwürfe und Vorschau für VikBooking.
 * Version: 0.2.0
 * Requires PHP: 7.4
 */

defined('ABSPATH') || exit;

add_action('admin_menu', static function () {
    require_once __DIR__ . '/includes/class-accounting-draft.php';
    require_once __DIR__ . '/includes/class-accounting-rules.php';
    require_once __DIR__ . '/includes/class-booking-draft.php';
    require_once __DIR__ . '/includes/class-accounting-admin.php';
    (new Krone_Accounting_Admin(new Krone_Accounting_Rules()))->register();
});

function krone_accounting_prototype_enabled(): bool
{
    return defined('WP_CLI') && WP_CLI === true
        && function_exists('wp_get_environment_type') && wp_get_environment_type() === 'local'
        && defined('KRONE_ACCOUNTING_ISOLATED_TEST') && KRONE_ACCOUNTING_ISOLATED_TEST === true
        && defined('KRONE_ACCOUNTING_TEST_FIXTURES') && is_array(KRONE_ACCOUNTING_TEST_FIXTURES)
        && KRONE_ACCOUNTING_TEST_FIXTURES
        && defined('VBO_ADMIN_PATH');
}

add_filter('vikbooking_load_einvoicing_drivers', static function ($drivers) {
    if (!krone_accounting_prototype_enabled()) {
        return $drivers;
    }

    require_once VBO_ADMIN_PATH . '/helpers/einvoicing/einvoicing.php';
    require_once __DIR__ . '/includes/class-invoice-driver.php';
    return array_merge((array) $drivers, ['krone_accounting_prototype.php']);
});
