<?php
declare(strict_types=1);

// No WordPress bootstrap, database, network or real environment switch.
if (PHP_SAPI !== 'cli' || defined('ABSPATH')) exit(1);
require dirname(__DIR__) . '/includes/class-accounting-profile.php';
function current_user_can($permission) {
    return $permission === ($GLOBALS['role'] === 'admin' ? 'manage_options' : 'krone_' . $GLOBALS['role']);
}
function get_current_user_id() { return $GLOBALS['role'] === 'job' ? 0 : 7; }
function wp_get_environment_type() { return $GLOBALS['mode']; }
function expectAction(string $action, bool $allowed): void {
    if ((Krone_Accounting_Profile::reason($action) === '') !== $allowed) {
        throw new RuntimeException($GLOBALS['mode'] . '/' . $GLOBALS['role'] . '/' . $action);
    }
}
$mode = 'local';
$role = 'admin';
putenv('KRONE_ACCOUNTING_CLI_TEST=1');
putenv('KRONE_ACCOUNTING_TEST_PROFILE=krone');
expectAction('invoice', false);
define('DISABLE_WP_CRON', true);
expectAction('invoice', false);
define('KRONE_ACCOUNTING_ISOLATED_TEST', true);
expectAction('invoice', true);
expectAction('unknown', false);
foreach (['reception', 'accounting', 'job'] as $role) {
    foreach (['archive', 'correction', 'settings', 'deposit', 'final'] as $action) expectAction($action, false);
    expectAction('cron', $role === 'job');
    expectAction('generator', $role === 'job');
}
$role = 'admin';
foreach (['invalid', ' ', 'production'] as $profile) {
    putenv('KRONE_ACCOUNTING_TEST_PROFILE=' . $profile);
    expectAction('invoice', false);
    expectAction('archive', true);
}
putenv('KRONE_ACCOUNTING_TEST_PROFILE=regression');
expectAction('deposit', true);
foreach (['production', 'staging', 'development', ''] as $mode) {
    foreach (['deposit','invoice','mail','cron','settings','correction'] as $action) expectAction($action, false);
}
$mode = 'local';
define('KRONE_ACCOUNTING_PROFILE', 'krone');
expectAction('invoice', false);
putenv('KRONE_ACCOUNTING_CLI_TEST');
expectAction('deposit', false);
$role = 'job';
expectAction('mail', false);
echo "OK T02 isolated policy matrix\n";
