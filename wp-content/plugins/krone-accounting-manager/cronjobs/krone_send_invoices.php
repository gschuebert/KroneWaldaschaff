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
                'label' => 'Batchlimit 1–3 / Batch limit 1–3',
                'default' => 3,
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
                ],
                'help' => 'Nur nach eindeutigem Mailerfehler. `unknown` wird niemals wiederholt. / Only after explicit mailer failure; `unknown` is never retried.',
            ],
            'minimum_retry_delay_minutes' => [
                'type' => 'text',
                'label' => 'Mindestabstand (Minuten) / Minimum retry delay (minutes)',
                'default' => 15,
                'help' => 'Zulässig: 15–10080 Minuten. / Allowed: 15–10080 minutes.',
            ],
        ];
    }

    protected const KIND='send';

    protected function runBatch(): bool
    {
        $store=new Krone_Invoice_Store();
        $store->ensureTables();
        $batch=(int)$this->cronParameter('batch_limit',3);
        $dry=(string)$this->cronParameter('test_mode','1')==='1';
        $retries=(int)$this->cronParameter('maximum_retries',2);
        $delay=(int)$this->cronParameter('minimum_retry_delay_minutes',15);
        if (Krone_Payment_Review::active() && ($batch>3 || $delay<15 || $retries>2)) {
            throw new DomainException('Höchstens drei Nachrichten, zwei Wiederholungen und mindestens 15 Minuten Abstand.');
        }
        $result=(new Krone_Invoice_Mailer($store))->processQueuedBatch($batch,$dry,$retries,$delay*60);
        if ($dry) {
            $this->appendLog(wp_json_encode($result));
            return true;
        }
        $counts=$result['counts'];
        $this->summary=['counts'=>['processed'=>$result['processed']]+$counts,'reasons'=>$result['reasons']];
        return !$counts['failed'] && !$counts['unknown'] && !$counts['blocked'];
    }
}
