<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli' || !defined('ABSPATH') || wp_get_environment_type() !== 'local'
    || !defined('DISABLE_WP_CRON') || DISABLE_WP_CRON !== true
    || !defined('KRONE_ACCOUNTING_ISOLATED_TEST') || KRONE_ACCOUNTING_ISOLATED_TEST !== true) {
    throw new RuntimeException('Phase-3b.4-Tests sind ausschließlich lokal mit deaktiviertem WP-Cron zulässig.');
}

require_once dirname(__DIR__) . '/includes/class-invoice-store.php';
require_once dirname(__DIR__) . '/includes/class-accounting-rules.php';
require_once dirname(__DIR__) . '/includes/class-invoice-generator.php';

function phase3b4Assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function phase3b4ProtectedSnapshot(): string
{
    global $wpdb;

    $documents = $wpdb->prefix . 'krone_invoice_documents';
    $counters = $wpdb->prefix . 'krone_invoice_number_counter';
    $mailJobs = $wpdb->prefix . 'krone_invoice_mail_jobs';
    $mailAttempts = $wpdb->prefix . 'krone_invoice_mail_attempts';
    $generatorRuns = $wpdb->prefix . 'krone_invoice_generator_runs';
    $cronState = $wpdb->prefix . 'krone_invoice_cron_state';
    $documentRows = $wpdb->get_results(
        "SELECT id,booking_id,invoice_number,customer_snapshot,draft_snapshot,positions_snapshot,tax_snapshot,pdf_sha256,pdf_bytes FROM {$documents} ORDER BY id",
        ARRAY_A
    );
    $counterRows = $wpdb->get_results("SELECT * FROM {$counters} ORDER BY invoice_prefix", ARRAY_A);
    $mailJobRows = $wpdb->get_results("SELECT * FROM {$mailJobs} ORDER BY id", ARRAY_A);
    $attemptRows = $wpdb->get_results("SELECT * FROM {$mailAttempts} ORDER BY id", ARRAY_A);
    $generatorRunRows = $wpdb->get_results("SELECT * FROM {$generatorRuns} ORDER BY id", ARRAY_A);
    $cronStateRows = $wpdb->get_results("SELECT * FROM {$cronState} ORDER BY cron_id,job_type", ARRAY_A);
    $encoded = wp_json_encode([$documentRows, $counterRows, $mailJobRows, $attemptRows, $generatorRunRows, $cronStateRows]);
    phase3b4Assert(is_string($encoded), 'Geschützte Daten konnten nicht serialisiert werden.');

    return hash('sha256', $encoded);
}

function phase3b4RunParallelDispatches(int $cronId): array
{
    $wpCli = getenv('KRONE_PHASE3B4_WPCLI');
    phase3b4Assert(is_string($wpCli) && is_file($wpCli), 'Achtfach-Dispatcher-Test benötigt KRONE_PHASE3B4_WPCLI mit dem LocalWP-WP-CLI-PHAR.');

    $phpIni = php_ini_loaded_file();
    $phpConfig = $phpIni ? ' -c ' . escapeshellarg($phpIni) : '';
    $workers = [];
    for ($index = 0; $index < 8; $index++) {
        $command = escapeshellarg(PHP_BINARY) . $phpConfig
            . ' ' . escapeshellarg($wpCli)
            . ' --path=' . escapeshellarg(ABSPATH) . ' eval-file --use-include '
            . escapeshellarg(__DIR__ . '/phase3b4-worker.php') . ' ' . $cronId;
        $pipes = [];
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) {
            throw new RuntimeException('Paralleler Phase-3b.4-Worker konnte nicht gestartet werden.');
        }
        fclose($pipes[0]);
        $workers[] = ['process' => $process, 'stdout' => $pipes[1], 'stderr' => $pipes[2]];
    }

    $results = [];
    foreach ($workers as $worker) {
        $stdout = stream_get_contents($worker['stdout']);
        $stderr = stream_get_contents($worker['stderr']);
        fclose($worker['stdout']);
        fclose($worker['stderr']);
        $exitCode = proc_close($worker['process']);
        $decoded = null;
        foreach (array_reverse(preg_split('/\R/', trim((string) $stdout))) as $line) {
            $candidate = json_decode($line, true);
            if (is_array($candidate) && isset($candidate['status'])) {
                $decoded = $candidate;
                break;
            }
        }
        phase3b4Assert($exitCode === 0 && ($decoded['status'] ?? '') === 'completed', 'Paralleler Dispatcher-Worker fehlgeschlagen: ' . trim((string) $stderr));
        $results[] = $decoded['status'];
    }

    return $results;
}

global $wpdb;
$store = new Krone_Invoice_Store();
$store->ensureTables();
$cronTable = $wpdb->prefix . 'vikbooking_cronjobs';
$temporaryCronIds = [];
$passed = [];

try {
    $factory = VBOFactory::getCronFactory();
    $jobs = $factory->getInstances();
    foreach ([
        'krone_generate_invoices' => 'Krone – Generate Invoices',
        'krone_send_invoices' => 'Krone – Send Invoices',
    ] as $jobId => $title) {
        phase3b4Assert(isset($jobs[$jobId]), "{$jobId} wurde nicht in der VikBooking-Cronjob-Fabrik gefunden.");
        phase3b4Assert($jobs[$jobId]->getTitle() === $title, "{$jobId} hat einen unerwarteten Titel.");
        $html = VikBooking::displayCronParameters($jobId);
        phase3b4Assert(strpos($html, 'vikcronparams[') !== false, "{$jobId} wurde nicht über den nativen Parameter-Renderer ausgegeben.");
        $englishMarker = $jobId === 'krone_generate_invoices' ? 'English' : 'Batch limit';
        phase3b4Assert(strpos($html, '/') !== false && strpos($html, $englishMarker) !== false, "{$jobId} enthält keine zweisprachigen Feldbezeichnungen.");
    }
    phase3b4Assert(strpos(VikBooking::displayCronParameters('krone_generate_invoices'), 'multiple="multiple"') !== false, 'Mehrfachauswahl der Generatorregeln wird nicht nativ gerendert.');
    $passed[] = 'Factory discovery, native bilingual parameter rendering, and generator multi-select';

    $settings = (new Krone_Invoice_Generator($store))->settings();
    phase3b4Assert(!empty($settings['policy_approved']) && (int) ($settings['policy_approved_by'] ?? 0) > 0, 'Es liegen keine zentral freigegebenen lokalen Generatorregeln vor.');
    $generateParams = [
        'trigger' => (string) $settings['trigger'],
        'start_date' => (string) $settings['start_date'],
        'statuses' => (array) $settings['statuses'],
        'payments' => (array) $settings['payments'],
        'channels' => (array) $settings['channels'],
        'batch_limit' => (int) $settings['batch_limit'],
        'dry_run' => '1',
        'synthetic_only' => '1',
        'queue_handoff' => (string) ($settings['queue_handoff'] ?? 'disabled'),
        'handoff_recipient' => (string) ($settings['handoff_recipient'] ?? ''),
        'handoff_language' => (string) ($settings['handoff_language'] ?? 'de'),
    ];
    $sendParams = [
        'batch_limit' => '10',
        'test_mode' => '1',
        'maximum_retries' => '2',
        'minimum_retry_delay_minutes' => '60',
    ];

    foreach ([
        ['krone_generate_invoices', $generateParams],
        ['krone_send_invoices', $sendParams],
    ] as [$jobId, $params]) {
        $ok = $wpdb->insert($cronTable, [
            'cron_name' => 'Krone 3b4 temporary test ' . $jobId,
            'class_file' => $jobId,
            'params' => wp_json_encode($params),
            'published' => 0,
        ]);
        phase3b4Assert($ok !== false, 'Unveröffentlichter Test-Cronjob konnte nicht angelegt werden: ' . $wpdb->last_error);
        $temporaryCronIds[] = (int) $wpdb->insert_id;
    }

    $model = VBOMvcModel::getInstance('cronjob');
    if (!($model instanceof VBOModelCronjob)) {
        throw new RuntimeException('VikBooking hat nicht das erwartete Cronjob-Modell zurückgegeben.');
    }
    $generateCron = $model->getItem($temporaryCronIds[0]);
    $sendCron = $model->getItem($temporaryCronIds[1]);
    phase3b4Assert($generateCron && $generateCron->published === '0' && $generateCron->params === $generateParams, 'Generatorparameter wurden nach dem VikBooking-Datenbank-Roundtrip verändert.');
    phase3b4Assert($sendCron && $sendCron->published === '0' && $sendCron->params === $sendParams, 'Versandparameter wurden nach dem VikBooking-Datenbank-Roundtrip verändert.');
    $passed[] = 'Unpublished parameter save/reload round-trip';

    $documentsBefore = phase3b4ProtectedSnapshot();
    phase3b4Assert((int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}krone_invoice_mail_jobs WHERE status='queued'") === 0, 'Live-Empty-Queue-Test übersprungen: Versandqueue enthält wartende Jobs.');
    phase3b4Assert((int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}krone_invoice_mail_jobs WHERE status='sending'") === 0, 'Live-Empty-Queue-Test übersprungen: Es existieren Versand-Leases.');

    $parallelResults = phase3b4RunParallelDispatches($temporaryCronIds[0]);
    phase3b4Assert(count($parallelResults) === 8, 'Acht parallele native Dispatcher-Ausführungen wurden nicht abgeschlossen.');
    phase3b4Assert($documentsBefore === phase3b4ProtectedSnapshot(), 'Parallele native Generator-Dry-Runs veränderten geschützte Rechnungs- oder Versanddaten.');
    $passed[] = 'Eight parallel native dispatcher runs in synthetic-only generator dry-run mode';

    $generateCron = $model->getItem($temporaryCronIds[0]);
    $sendCron = $model->getItem($temporaryCronIds[1]);
    $generatorResult = $model->dispatch($generateCron, ['strict' => false]);
    phase3b4Assert((int) $generatorResult === 1, 'Nativer Dispatcher-Dry-Run des Generators ist fehlgeschlagen.');
    $senderDryResult = $model->dispatch($sendCron, ['strict' => false]);
    phase3b4Assert((int) $senderDryResult === 1, 'Nativer Dispatcher-Dry-Run des Versandjobs ist fehlgeschlagen.');
    $passed[] = 'Native dispatcher execution in generator and sender dry-run modes';

    $sendCron->params['test_mode'] = '0';
    $sendCron->params['maximum_retries'] = '0';
    $wpdb->update($cronTable, ['params' => wp_json_encode($sendCron->params)], ['id' => $temporaryCronIds[1]]);
    $sendCron = $model->getItem($temporaryCronIds[1]);
    $senderEmptyResult = $model->dispatch($sendCron, ['strict' => false]);
    phase3b4Assert((int) $senderEmptyResult === 1, 'Nativer Versandlauf mit leerer Queue ist fehlgeschlagen.');
    phase3b4Assert($documentsBefore === phase3b4ProtectedSnapshot(), 'Generator-/Versand-Dry-Run oder leerer Versandlauf veränderte Belege, Nummern, Snapshots, Hashes oder Versandhistorie.');
    $passed[] = 'Native sender execution with an empty queue and no document or mail-history changes';
} finally {
    foreach ($temporaryCronIds as $cronId) {
        $wpdb->delete($cronTable, ['id' => $cronId], ['%d']);
    }
}

phase3b4Assert((int) $wpdb->get_var("SELECT COUNT(*) FROM {$cronTable} WHERE cron_name LIKE 'Krone 3b4 temporary test %'") === 0, 'Ein temporärer VikBooking-Cronjob wurde nicht entfernt.');
echo wp_json_encode(['status' => 'passed', 'tests' => $passed, 'temporary_cronjobs_left' => 0]) . PHP_EOL;
