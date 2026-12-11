<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli' || !defined('ABSPATH') || wp_get_environment_type() !== 'local'
    || !defined('DISABLE_WP_CRON') || DISABLE_WP_CRON !== true
    || !defined('KRONE_ACCOUNTING_ISOLATED_TEST') || KRONE_ACCOUNTING_ISOLATED_TEST !== true) {
    throw new RuntimeException('Phase-3b.4-Worker ist ausschließlich lokal mit deaktiviertem WP-Cron zulässig.');
}

$cronId = isset($_SERVER['argv']) && is_array($_SERVER['argv'])
    ? (int) end($_SERVER['argv'])
    : 0;
if ($cronId <= 0) {
    throw new RuntimeException('Worker benötigt die ID eines temporären VikBooking-Cronjobs.');
}

$model = VBOMvcModel::getInstance('cronjob');
if (!($model instanceof VBOModelCronjob)) {
    throw new RuntimeException('VikBooking hat nicht das erwartete Cronjob-Modell zurückgegeben.');
}
$cron = $model->getItem($cronId);
if (!$cron || (int) $cron->published !== 0 || $cron->class_file !== 'krone_generate_invoices'
    || (string) ($cron->params['dry_run'] ?? '') !== '1'
    || (string) ($cron->params['synthetic_only'] ?? '') !== '1') {
    throw new RuntimeException('Worker verweigert nicht-synthetische oder veröffentlichte Cronjob-Daten.');
}

$result = $model->dispatch($cron, ['strict' => false]);
if ((int) $result !== 1) {
    throw new RuntimeException('Nativer Generator-Dry-Run wurde vom Dispatcher abgelehnt.');
}

echo wp_json_encode(['status' => 'completed']) . PHP_EOL;
