<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/class-invoice-cronjob-base.php';
require_once dirname(__DIR__) . '/includes/class-invoice-generator.php';

final class VikBookingCronJobKroneGenerateInvoices extends Krone_Invoice_Cronjob_Base
{
    public function getTitle()
    {
        return 'Krone – Generate Invoices';
    }

    public function getForm()
    {
        $generator = new Krone_Invoice_Generator(new Krone_Invoice_Store());
        $settings = $generator->settings();

        return [
            'cron_info' => [
                'type' => 'custom',
                'label' => '',
                'html' => '<p><strong>Abrechnungsregeln / Billing rules:</strong> Die freigegebenen Regeln unter „Krone Accounting → Rechnungsgenerator“ sind verbindlich. / Approved settings in “Krone Accounting → Invoice Generator” are authoritative. Die Werte unten müssen übereinstimmen; dieser Job ändert keine globale Konfiguration. / Values below must match; this job never changes global settings.</p>',
            ],
            'trigger' => [
                'type' => 'select',
                'label' => 'Ausstellungszeitpunkt / Issuance trigger',
                'default' => (string) ($settings['trigger'] ?? 'checkout'),
                'options' => [
                    'booking_confirmation' => 'Buchungsbestätigung / Booking confirmation',
                    'checkin' => 'Check-in / Check-in',
                    'checkout' => 'Check-out / Check-out',
                ],
                'help' => 'Muss der freigegebenen Generatorregel entsprechen. / Must match the approved generator rule.',
            ],
            'start_date' => [
                'type' => 'text',
                'label' => 'Startdatum (YYYY-MM-DD) / Start date (YYYY-MM-DD)',
                'default' => (string) ($settings['start_date'] ?? ''),
                'help' => 'Erforderlich; Website-Zeitzone. Muss mit der freigegebenen Regel übereinstimmen. / Required; site timezone. Must match the approved rule.',
            ],
            'statuses' => [
                'type' => 'select',
                'label' => 'Buchungsstatus / Booking statuses',
                'multiple' => true,
                'default' => (array) ($settings['statuses'] ?? []),
                'options' => [
                    'confirmed' => 'Bestätigt / Confirmed',
                    'standby' => 'Warteliste / Standby',
                    'cancelled' => 'Storniert / Cancelled',
                ],
            ],
            'payments' => [
                'type' => 'select',
                'label' => 'Zahlungsstatus / Payment statuses',
                'multiple' => true,
                'default' => (array) ($settings['payments'] ?? []),
                'options' => [
                    'unpaid' => 'Unbezahlt / Unpaid',
                    'partial' => 'Teilbezahlt / Partially paid',
                    'paid' => 'Bezahlt / Paid',
                ],
            ],
            'channels' => [
                'type' => 'select',
                'label' => 'Buchungskanäle / Booking channels',
                'multiple' => true,
                'default' => (array) ($settings['channels'] ?? []),
                'options' => [
                    'direct' => 'Direkt / Direct',
                    'manual' => 'Manuell / Manual',
                    'ota' => 'OTA / OTA',
                    'synthetic_test' => 'Synthetische Tests / Synthetic tests',
                ],
                'help' => 'Muss der freigegebenen Generatorregel entsprechen. / Must match the approved generator rule.',
            ],
            'batch_limit' => [
                'type' => 'text',
                'label' => 'Batchlimit 1–50 / Batch limit 1–50',
                'default' => (string) ($settings['batch_limit'] ?? 10),
            ],
            'dry_run' => [
                'type' => 'checkbox',
                'label' => 'Dry-Run ohne Änderungen / Dry-run without changes',
                'default' => 1,
                'help' => 'Standardmäßig aktiv. Für eine Ausstellung im lokalen Testmodus deaktivieren. / Enabled by default. Disable only for local synthetic test issuance.',
            ],
            'synthetic_only' => [
                'type' => 'checkbox',
                'label' => 'Nur synthetische Testbuchungen / Synthetic test bookings only',
                'default' => 1,
                'help' => 'Für jede tatsächliche Ausstellung zwingend; filtert auf synthetic-local-test und TST-Nummern. / Required for every issuance; restricts to synthetic-local-test and TST numbers.',
            ],
            'queue_handoff' => [
                'type' => 'select',
                'label' => 'Übergabe an Versandqueue / Handoff to send queue',
                'default' => (string) ($settings['queue_handoff'] ?? 'disabled'),
                'options' => [
                    'disabled' => 'Deaktiviert / Disabled',
                    'local_test_queue' => 'Queue-only, @example.test / Queue only, @example.test',
                ],
                'help' => 'Muss der freigegebenen Generatorregel entsprechen. Kein Versand durch diesen Job. / Must match the approved rule. This job never sends email.',
            ],
            'handoff_recipient' => [
                'type' => 'text',
                'label' => 'Testempfänger / Test recipient',
                'default' => (string) ($settings['handoff_recipient'] ?? ''),
                'help' => 'Nur @example.test; muss der freigegebenen Generatorregel entsprechen. / Only @example.test; must match the approved rule.',
            ],
            'handoff_language' => [
                'type' => 'select',
                'label' => 'E-Mail-Sprache / Email language',
                'default' => (string) ($settings['handoff_language'] ?? 'de'),
                'options' => ['auto' => 'Automatisch / Automatic', 'de' => 'Deutsch / German', 'en' => 'Englisch / English'],
            ],
        ];
    }

    protected function execute()
    {
        try {
            $this->assertLocalCronEnvironment();
            $cronId = $this->cronId();
            if ($cronId <= 0) {
                throw new DomainException('Cronjob-ID fehlt; Ausführung wurde abgebrochen.');
            }

            $store = new Krone_Invoice_Store();
            $store->ensureTables();
            $generator = new Krone_Invoice_Generator($store);
            $settings = $this->approvedSettings($generator);
            $dryRun = (string) $this->cronParameter('dry_run', '1') === '1';
            $syntheticOnly = (string) $this->cronParameter('synthetic_only', '1') === '1';
            if (!$dryRun && !$syntheticOnly) {
                throw new DomainException('Tatsächliche Cron-Ausstellung ist ausschließlich für synthetische lokale Testbuchungen zulässig.');
            }

            $configHash = hash('sha256', (string) wp_json_encode([$settings, $syntheticOnly]));
            $cursor = $store->invoiceCronCursor($cronId, 'generate', $configHash);
            $preview = $generator->preview($cursor, $syntheticOnly);
            if ($dryRun) {
                $this->appendLog('Dry-Run / Dry-run: ' . count($preview['items']) . ' Kandidaten geprüft; ' . (int) $preview['eligible_count'] . ' ausstellbar. Keine Nummern, Dokumente, Queueeinträge oder Fortschrittsdaten verändert. / No records or cursor state changed.');
                return true;
            }

            if ($preview['eligible_count'] === 0) {
                $store->saveInvoiceCronCursor($cronId, 'generate', $configHash, (int) $preview['next_cursor']);
                $this->appendLog('Keine ausstellungsfähigen Buchungen / No eligible bookings: ' . count($preview['items']) . ' geprüft; Cursor fortgeschrieben. / Cursor advanced.');
                return true;
            }

            $result = $generator->execute($preview, $preview['preview_hash'], true, 0);
            $counts = $result['counts'];
            $hasErrors = (int) ($counts['failed'] ?? 0) > 0 || (int) ($counts['queue_failed'] ?? 0) > 0;
            if (!$hasErrors) {
                $store->saveInvoiceCronCursor($cronId, 'generate', $configHash, (int) $result['next_cursor']);
            }
            $this->appendLog(wp_json_encode([
                'mode' => 'synthetic_test_issue',
                'run_id' => (int) $result['run_id'],
                'counts' => $counts,
                'cursor_advanced' => !$hasErrors,
            ]));

            return !$hasErrors;
        } catch (Throwable $exception) {
            $this->appendLog('Fehler / Error: ' . $exception->getMessage());
            return false;
        }
    }

    private function approvedSettings(Krone_Invoice_Generator $generator): array
    {
        $approved = $generator->settings();
        if (empty($approved['policy_approved']) || (int) ($approved['policy_approved_by'] ?? 0) <= 0
            || empty($approved['policy_approved_at'])) {
            throw new DomainException('Im manuellen Rechnungsgenerator fehlen bestätigte Abrechnungsregeln. / Approved central billing rules are required.');
        }

        $candidate = $generator->sanitizeSettings([
            'trigger' => $this->cronParameter('trigger', ''),
            'start_date' => $this->cronParameter('start_date', ''),
            'statuses' => $this->cronParameter('statuses', []),
            'payments' => $this->cronParameter('payments', []),
            'channels' => $this->cronParameter('channels', []),
            'batch_limit' => $this->cronParameter('batch_limit', 0),
            'queue_handoff' => $this->cronParameter('queue_handoff', 'disabled'),
            'handoff_recipient' => $this->cronParameter('handoff_recipient', ''),
            'handoff_language' => $this->cronParameter('handoff_language', 'de'),
            'approval_phrase' => 'ABRECHNUNGSREGELN LOKAL FREIGEGEBEN',
        ]);
        foreach (['statuses', 'payments', 'channels'] as $key) {
            sort($candidate[$key]);
            $saved = (array) ($approved[$key] ?? []);
            sort($saved);
            $approved[$key] = $saved;
        }
        foreach (['trigger', 'start_date', 'statuses', 'payments', 'channels', 'batch_limit', 'queue_handoff', 'handoff_recipient', 'handoff_language', 'timezone'] as $key) {
            if (($candidate[$key] ?? null) !== ($approved[$key] ?? null)) {
                throw new DomainException('Cronjob-Regeln stimmen nicht mit der freigegebenen manuellen Konfiguration überein: ' . $key . '. / Update the cron parameters or approved generator settings.');
            }
        }

        return $approved;
    }
}
