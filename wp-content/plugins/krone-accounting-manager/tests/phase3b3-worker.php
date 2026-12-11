<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli' || !defined('ABSPATH')) {
    exit(1);
}

register_shutdown_function(static function (): void {
    $error = error_get_last();
    if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        fwrite(STDERR, 'Fatal: ' . $error['message'] . ' at ' . $error['file'] . ':' . $error['line'] . PHP_EOL);
    }
});

if (!defined('KRONE_ACCOUNTING_ISOLATED_TEST')) define('KRONE_ACCOUNTING_ISOLATED_TEST', true);
if (!defined('KRONE_ACCOUNTING_TEST_NUMBER_PREFIX')) define('KRONE_ACCOUNTING_TEST_NUMBER_PREFIX', 'TST-2026');

if (!class_exists('VikBooking')) {
    final class VikBooking
    {
        public static function getCurrencyCodePp(): string { return 'EUR'; }
        public static function ivaInclusa(): bool { return true; }
    }
}

if (!class_exists('Krone_Breakfast_Adapter')) {
    final class Krone_Breakfast_Adapter
    {
        public function getBreakfastDetails(array $row): array
        {
            $included = !empty($row['test_breakfast']);
            return ['status' => 'resolved', 'included' => $included, 'included_people' => $included ? 1 : 0];
        }
    }
}

require_once dirname(__DIR__) . '/includes/class-accounting-draft.php';
require_once dirname(__DIR__) . '/includes/class-accounting-rules.php';
require_once dirname(__DIR__) . '/includes/class-invoice-store.php';
require_once dirname(__DIR__) . '/includes/class-invoice-generator.php';

$arguments = isset($_SERVER['argv']) && is_array($_SERVER['argv']) ? $_SERVER['argv'] : [];
$bookingId = (int) end($arguments);
try {
    if ($bookingId <= 0) throw new RuntimeException('Worker benötigt eine synthetische Buchungs-ID.');
    $store = new Krone_Invoice_Store();
    $generator = new Krone_Invoice_Generator($store);
    $preview = $generator->preview($bookingId - 1, true);
    $result = $generator->execute($preview, $preview['preview_hash'], true, 0);
    echo wp_json_encode(['status' => 'completed', 'run_id' => $result['run_id']]) . PHP_EOL;
} catch (Throwable $exception) {
    echo wp_json_encode(['status' => 'blocked', 'message' => $exception->getMessage()]) . PHP_EOL;
}
