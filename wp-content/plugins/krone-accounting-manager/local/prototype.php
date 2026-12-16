<?php
defined('ABSPATH') || exit;
function krone_accounting_prototype_enabled(): bool
{
    return Krone_Accounting_Profile::reason('invoice') === '' && defined('WP_CLI') && WP_CLI === true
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
    require_once dirname(__DIR__) . '/includes/class-invoice-driver.php';
    return array_merge((array) $drivers, ['krone_accounting_prototype.php']);
});
