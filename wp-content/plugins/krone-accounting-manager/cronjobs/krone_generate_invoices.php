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

        $form=[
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
                'default' => (string) ($settings['batch_limit'] ?? 3),
            ],
            'dry_run' => [
                'type' => 'checkbox',
                'label' => 'Dry-Run ohne Änderungen / Dry-run without changes',
                'default' => 1,
                'help' => 'Nur Vorschau. Ausschalten erlaubt die tatsächliche Ausstellung.',
            ],
            'synthetic_only' => [
                'type' => 'checkbox',
                'label' => 'Nur synthetische Testbuchungen / Synthetic test bookings only',
                'default' => 1,
                'help' => 'Für Produktion ausschalten. Nur im Testprofil für synthetische Buchungen verwenden.',
            ],
            'queue_handoff' => [
                'type' => 'select',
                'label' => 'Übergabe an Versandqueue / Handoff to send queue',
                'default' => (string) ($settings['queue_handoff'] ?? 'disabled'),
                'options' => [
                    'disabled' => 'Deaktiviert / Disabled',
                    (Krone_Accounting_Profile::live()?'invoice_queue':'local_test_queue') => 'Nur Warteschlange / Queue only',
                ],
                'help' => 'Muss der freigegebenen Generatorregel entsprechen. Kein Versand durch diesen Job. / Must match the approved rule. This job never sends email.',
            ],
            'handoff_recipient' => [
                'type' => 'text',
                'label' => 'Testempfänger / Test recipient',
                'default' => (string) ($settings['handoff_recipient'] ?? ''),
                'help' => 'Bei aktivem Zahlungsabgleich aus der Buchung. / From the booking when payment review is active.',
            ],
            'handoff_language' => [
                'type' => 'select',
                'label' => 'E-Mail-Sprache / Email language',
                'default' => (string) ($settings['handoff_language'] ?? 'de'),
                'options' => ['auto' => 'Automatisch / Automatic', 'de' => 'Deutsch / German', 'en' => 'Englisch / English'],
            ],
        ];
        if (Krone_Accounting_Profile::live()) {
            $form['synthetic_only']['default']=0;
            $form['synthetic_only']['help']='Nur für lokale Testdaten. Für VikBooking-Buchungen ausgeschaltet lassen, auch bei Stripe-Sandbox.';
            $form=array_intersect_key($form,array_flip(['cron_info','dry_run','synthetic_only']));
            $form['cron_info']['html']='<p>Die bestätigten Regeln unter Krone Accounting → Automatisierung bestimmen Auswahl, Zeitpunkt, Anzahl und Versandübergabe. Den Zeitplan legst du hier in VikBooking fest.</p>';
        }
        return $form;
    }

    protected const KIND='generate';

    protected function runBatch(): bool
    {
        $store=new Krone_Invoice_Store();
        $store->ensureTables();
        $generator=new Krone_Invoice_Generator($store);
        $settings=$this->approvedSettings($generator);
        $dry=(string)$this->cronParameter('dry_run','1')==='1';
        $synthetic=(string)$this->cronParameter('synthetic_only',Krone_Accounting_Profile::live()?'0':'1')==='1';
        $production=Krone_Accounting_Profile::mode()==='production';
        if ($production && $synthetic) {
            if (!$dry) throw new DomainException('In VikBooking „Nur synthetische Testbuchungen“ ausschalten, um reguläre Buchungen zu verarbeiten.');
            $this->appendLog('Vorschau der freigegebenen Buchungskanäle. Für die spätere Ausstellung „Nur synthetische Testbuchungen“ ausschalten.');
            $synthetic=false;
        }
        if (!$dry && $production===$synthetic && !Krone_Accounting_Desk::overrides($this->cronId())) throw new DomainException('Betriebsart und Buchungsauswahl widersprechen sich.');
        if ($production && array_diff($settings['channels'],['direct','manual','ota'])) {
            throw new DomainException('Produktionsplan oder Kanalauswahl prüfen.');
        }
        $config=hash('sha256',wp_json_encode([$settings,$synthetic,Krone_Accounting_Profile::name()]));
        $target=Krone_Accounting_Desk::localTarget();
        $cursor=$target?0:$store->invoiceCronCursor($this->cronId(),self::KIND,$config);
        $preview=$generator->preview($cursor,$synthetic,$production && !$dry);
        $blocked=array_filter($preview['items'],static fn($item)=>$item['outcome']==='blocked');
        $this->summary=['counts'=>['processed'=>count($preview['items']),'blocked'=>count($blocked)],
            'reasons'=>array_values(array_unique(array_map(static function($item) {
                $reason=$item['reason'];
                foreach (['Zahlung','Buchungsstatus','Buchungskanal','Native VikBooking','Kundenname','Erstattung','Leistung'] as $label) {
                    if (stripos($reason,$label)!==false) return $label.' prüfen';
                }
                return 'Abrechnung prüfen';
            },$blocked)))];
        if ($dry) {
            $this->appendLog('Dry-Run · ausstellbar '.(int)$preview['eligible_count']);
            return true;
        }
        $store->recoverGeneratorRuns();
        $next=$preview['next_cursor'];
        if ($preview['eligible_count']) {
            $result=$generator->execute($preview,$preview['preview_hash'],true,get_current_user_id());
            $counts=$result['counts'];
            $counts['failed']+=$counts['queue_failed'];
            $this->summary['counts']+=$counts;
            $this->summary['run_id']=$result['run_id'];
            $next=$result['next_cursor'];
        }
        if (!$target) $store->saveInvoiceCronCursor($this->cronId(),self::KIND,$config,(int)$next);
        if ($production) $this->summary['counts']['prepayments']=$this->reconcileUpcoming($settings);
        return empty($this->summary['counts']['failed']);
    }

    // Prepayments can arrive long before the invoice trigger. No issue or queue handoff here.
    private function reconcileUpcoming(array $settings): int
    {
        global $wpdb;
        if (!in_array($settings['trigger'],['checkin','checkout'],true)
            || !in_array('paid',$settings['payments'],true) || !in_array('confirmed',$settings['statuses'],true)
            || !Krone_Payment_Review::background() || !Krone_Invoice_Automation::canStart()) return 0;
        $plan=Krone_Production::plan();
        $key='krone_prepaid_cursor_'.$this->cronId();
        $cursor=(int)get_option($key,0);
        $limit=(int)$settings['batch_limit'];
        $trigger=$settings['trigger'];
        $rows=$wpdb->get_results($wpdb->prepare(
            "SELECT o.id,o.channel,o.idorderota FROM {$wpdb->prefix}vikbooking_orders o
             WHERE o.id>%d AND o.ts>=%d AND o.status='confirmed' AND COALESCE(o.closure,0)=0
               AND o.{$trigger}>%d AND o.total>0 AND o.totpaid=o.total AND COALESCE(o.refund,0)=0
               AND EXISTS (SELECT 1 FROM {$wpdb->prefix}vikbooking_orderhistory h
                   WHERE h.idorder=o.id AND h.type IN ('NO','PN','P0'))
               AND NOT EXISTS (SELECT 1 FROM {$wpdb->prefix}krone_invoice_audit a
                   WHERE a.booking_id=o.id AND a.event_type='payment_review')
             ORDER BY o.id LIMIT %d",max($cursor,(int)$plan['cutoff']),(int)$plan['since'],
            max(time(),(new DateTimeImmutable($settings['start_date'],wp_timezone()))->getTimestamp()-1),$limit),ARRAY_A);
        if ($wpdb->last_error) throw new RuntimeException('Vorauszahlungen nicht lesbar.');
        $count=0;
        foreach ($rows as $row) {
            if (!Krone_Invoice_Automation::canStart()) break;
            $cursor=(int)$row['id'];
            if (!in_array(Krone_Invoice_Generator::channelType($row),$settings['channels'],true)) continue;
            try {
                if (Krone_Payment_Review::reconcileScheduled($cursor)) ++$count;
            } catch (DomainException $e) {
                $this->summary['reasons'][]='Vorauszahlung für Buchung '.$cursor.' prüfen.';
            }
        }
        update_option($key,count($rows)<$limit ? 0 : $cursor,false);
        return $count;
    }

    private function approvedSettings(Krone_Invoice_Generator $generator): array
    {
        $approved = $generator->settings();
        if (empty($approved['policy_approved']) || (int) ($approved['policy_approved_by'] ?? 0) <= 0
            || empty($approved['policy_approved_at'])) {
            throw new DomainException('Im manuellen Rechnungsgenerator fehlen bestätigte Abrechnungsregeln. / Approved central billing rules are required.');
        }

        // The generator validates the approved rules on each preview and again before issue.
        if (Krone_Accounting_Profile::live()) return $approved;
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
        foreach (['trigger', 'start_date', 'statuses', 'payments', 'channels', 'batch_limit', 'queue_handoff', 'handoff_recipient', 'handoff_language'] as $key) {
            if (($candidate[$key] ?? null) !== ($approved[$key] ?? null)) {
                throw new DomainException('Cronjob-Regeln stimmen nicht mit der freigegebenen manuellen Konfiguration überein: ' . $key . '. / Update the cron parameters or approved generator settings.');
            }
        }

        return $approved;
    }
}
