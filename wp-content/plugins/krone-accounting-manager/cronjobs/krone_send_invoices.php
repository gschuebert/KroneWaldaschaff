<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/class-invoice-cronjob-base.php';
require_once dirname(__DIR__) . '/includes/class-invoice-mailer.php';

final class VikBookingCronJobKroneSendInvoices extends Krone_Invoice_Cronjob_Base
{
    public function getTitle()
    {
        return 'Krone – Send Invoices';
    }

    public function getForm()
    {
        return [
            'batch_limit' => [
                'type' => 'text',
                'label' => 'Batchlimit 1–50 / Batch limit 1–50',
                'default' => 10,
            ],
            'test_mode' => [
                'type' => 'checkbox',
                'label' => 'Testmodus – nur Vorschau, kein Versand / Test mode – preview only, do not send',
                'default' => 1,
                'help' => 'Standardmäßig aktiv. Tatsächlicher Versand bleibt auf lokalen Mailpit-Transport und @example.test beschränkt. / Enabled by default. Live processing is limited to local Mailpit and @example.test.',
            ],
            'maximum_retries' => [
                'type' => 'select',
                'label' => 'Maximale kontrollierte Wiederholungen / Maximum controlled retries',
                'default' => 2,
                'options' => [
                    0 => 'Keine Wiederholung / None',
                    1 => '1',
                    2 => '2',
                    3 => '3',
                    4 => '4',
                    5 => '5',
                ],
                'help' => 'Nur nach eindeutigem Mailerfehler. `unknown` wird niemals wiederholt. / Only after explicit mailer failure; `unknown` is never retried.',
            ],
            'minimum_retry_delay_minutes' => [
                'type' => 'text',
                'label' => 'Mindestabstand (Minuten) / Minimum retry delay (minutes)',
                'default' => 60,
                'help' => 'Zulässig: 1–10080 Minuten. / Allowed: 1–10080 minutes.',
            ],
        ];
    }

    protected function execute()
    {
        try {
            $this->assertLocalCronEnvironment();
            $store = new Krone_Invoice_Store();
            $store->ensureTables();
            $batchLimit = (int) $this->cronParameter('batch_limit', 0);
            $testMode = (string) $this->cronParameter('test_mode', '1') === '1';
            $maximumRetries = (int) $this->cronParameter('maximum_retries', 0);
            $delayMinutes = (int) $this->cronParameter('minimum_retry_delay_minutes', 0);
            if ($delayMinutes < 1 || $delayMinutes > 10080) {
                throw new DomainException('Mindestabstand muss zwischen 1 und 10080 Minuten liegen. / Minimum retry delay must be 1–10080 minutes.');
            }

            $mailer = new Krone_Invoice_Mailer($store);
            $result = $mailer->processQueuedBatch(
                $batchLimit,
                $testMode,
                $maximumRetries,
                $delayMinutes * 60
            );
            $this->appendLog(wp_json_encode($result));

            return $testMode || ((int) ($result['counts']['failed'] ?? 0) === 0
                && (int) ($result['counts']['unknown'] ?? 0) === 0
                && (int) ($result['counts']['blocked'] ?? 0) === 0);
        } catch (Throwable $exception) {
            $this->appendLog('Fehler / Error: ' . $exception->getMessage());
            return false;
        }
    }
}
