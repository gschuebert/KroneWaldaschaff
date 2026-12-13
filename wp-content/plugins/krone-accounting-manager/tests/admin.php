<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli' || defined('ABSPATH')) {
    exit(1);
}
define('ABSPATH', __DIR__);
define('DISABLE_WP_CRON', true);
define('KRONE_ACCOUNTING_ISOLATED_TEST', true);
function wp_get_environment_type() { return 'local'; }
define('ARRAY_A', 'ARRAY_A');

function get_option($key, $default = false) { return $GLOBALS['options'][$key] ?? $default; }
function update_option($key, $value, $autoload = null) { $GLOBALS['options'][$key] = $value; }
function wp_timezone() { return new DateTimeZone('Europe/Berlin'); }
function wp_date($format, $time = null) { return (new DateTimeImmutable('@' . ($time ?? 1796900000)))->setTimezone(wp_timezone())->format($format); }
function current_user_can($permission) { return $permission === 'manage_options'; }
function check_admin_referer($action) { verify($action === 'krone_accounting_admin', 'Nonce action missing'); }
function wp_nonce_field($action) {}
function wp_unslash($value) { return $value; }
function sanitize_text_field($value) { return trim(strip_tags($value)); }
function esc_html($value) { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function esc_attr($value) { return esc_html($value); }
function selected($a, $b, $echo = true) { return (string) $a === (string) $b ? ' selected' : ''; }
function checked($a, $b, $echo = true) { return (string) $a === (string) $b ? ' checked' : ''; }
function submit_button($label, $type = 'primary') { echo esc_html($label); }

class VikBooking
{
    public static function getCurrencyCodePp() { return 'EUR'; }
    public static function ivaInclusa() { return true; }
}
class VBOMealplanManager
{
    public static function getInstance() { return new self(); }
    public function getPriceData($tariff) { return ['Testtarif', 63]; }
    public function ratePlanMealIncluded($id, $meal) { return $id === 63 && $meal === 'breakfast'; }
}
class AccountingTestDatabase
{
    public $prefix = 'test_';
    public function prepare($sql, $id) { return sprintf($sql, $id); }
    public function get_row($sql, $mode)
    {
        return [
            'id' => 51, 'status' => 'confirmed', 'closure' => 0, 'checkin' => 1796900000, 'checkout' => 1796986400,
            'days' => 1, 'roomsnum' => 1, 'idorderota' => null, 'channel' => null, 'chcurrency' => null,
            'total' => '70.00', 'totpaid' => '20.00', 'coupon' => '', 'refund' => '0.00',
            'tot_city_taxes' => '0.00', 'tot_fees' => '0.00', 'pkg' => null, 'split_stay' => 0,
        ];
    }
    public function get_results($sql, $mode)
    {
        if (strpos($sql, 'vikbooking_iva') !== false) {
            return [
                ['id' => 61, 'name' => 'Reduziert', 'aliq' => '7.000', 'taxcap' => '0.00'],
                ['id' => 62, 'name' => 'Regel', 'aliq' => '19.000', 'taxcap' => '0.00'],
            ];
        }
        if (strpos($sql, 'vikbooking_dispcost') !== false) {
            return [['id' => 63, 'name' => 'Testtarif', 'tariff_id' => 64]];
        }
        return [['id' => 65, 'idorder' => 51, 'idroom' => 66, 'adults' => 1, 'children' => 0,
            'idtar' => 64, 'meals' => null, 'room_cost' => '70.00', 'cust_cost' => null]];
    }
}

function verify(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function renderAccounting(Krone_Accounting_Admin $admin, array $post): string
{
    $_POST = $post;
    ob_start();
    $admin->render();
    return ob_get_clean();
}

require dirname(__DIR__, 2) . '/krone-breakfast-manager/includes/class-adapter.php';
foreach (['accounting-draft', 'accounting-rules', 'booking-draft', 'accounting-admin'] as $name) {
    require dirname(__DIR__) . '/includes/class-' . $name . '.php';
}
$wpdb = new AccountingTestDatabase();
$rules = new Krone_Accounting_Rules();
$admin = new Krone_Accounting_Admin($rules);
verify($rules->state()['test_mode'], 'Test mode defaults to enabled');
$rule = [
    'krone_accounting_action' => 'save', 'version' => 'V1', 'valid_from' => '2026-01-01',
    'food_price' => '7,00', 'drink_price' => '3,00', 'room_tax' => '61', 'food_tax' => '61', 'drink_tax' => '62', 'test_mode' => '1',
];
verify(strpos(renderAccounting($admin, $rule), 'Regelstand gespeichert') !== false, 'Rule saved');
verify($rules->effective('2026-12-09')['components'][1]['rate'] === 1900, 'Native tax rate saved as basis points');
verify(strpos(renderAccounting($admin, array_replace($rule, ['food_price' => '8,00'])), 'müssen eindeutig sein') !== false, 'Version must not be overwritten');
renderAccounting($admin, array_replace($rule, ['version' => 'V2', 'valid_from' => '2027-01-01', 'food_price' => '8,00']));
verify($rules->effective('2026-12-09')['version'] === 'V1' && $rules->effective('2027-01-01')['version'] === 'V2', 'Effective rule history');
$preview = renderAccounting($admin, [
    'krone_accounting_action' => 'preview', 'tariff_id' => '64', 'gross' => '70,00',
    'guests' => '1', 'nights' => '1', 'service_date' => '2026-12-09',
]);
verify(strpos($preview, '<td>65,14</td><td>4,86</td><td>70,00</td>') !== false, 'Synthetic preview totals');
$booking = renderAccounting($admin, ['krone_accounting_action' => 'booking', 'booking_id' => '51']);
verify(strpos($booking, 'Gebuchter Zahlungseingang 20,00') !== false, 'Read-only booking and payment observation');
verify(strpos($booking, '<td>65,14</td><td>4,86</td><td>70,00</td>') !== false, 'Read-only booking preview totals');
echo "Phase 2 admin: settings, rule history, native recognition and both preview paths passed.\n";
