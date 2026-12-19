<?php

declare(strict_types=1);

require_once __DIR__ . '/class-booking-draft.php';
require_once __DIR__ . '/class-invoice-issuer.php';
require_once __DIR__ . '/class-invoice-mailer.php';

final class Krone_Invoice_Generator
{
    public const OPTION = 'krone_invoice_generator_settings';
    private const APPROVAL_PHRASE = 'ABRECHNUNGSREGELN LOKAL FREIGEGEBEN';

    private $store;
    private $rules;
    private $bookingDraft;

    public function __construct(Krone_Invoice_Store $store)
    {
        $this->store = $store;
        $this->rules = new Krone_Accounting_Rules();
        $this->bookingDraft = new Krone_Accounting_Booking_Draft();
    }

    public function register(): void
    {
        if (Krone_Accounting_Profile::reason('generator') !== '' && !Krone_Accounting_Profile::live()) return;
        add_submenu_page(
            'krone-accounting',
            'Automatische Rechnungen',
            'Rechnungsgenerator',
            'manage_options',
            'krone-invoice-generator',
            [$this, 'render']
        );
    }

    public function settings(): array
    {
        $saved = get_option(Krone_Accounting_Profile::live()?'krone_live_generator':self::OPTION, []);
        // Local mail uses its own recipient binding.
        if (is_array($saved) && $saved && Krone_Accounting_Profile::mode()==='local') {
            $saved['handoff_recipient']='';
        }
        return is_array($saved) ? $saved : [];
    }

    public function sanitizeSettings(array $input): array
    {
        $date = sanitize_text_field((string) ($input['start_date'] ?? ''));
        if (!Krone_Accounting_Rules::validDate($date)) {
            throw new DomainException('Ein gültiges Startdatum ist erforderlich.');
        }

        $trigger = sanitize_key((string) ($input['trigger'] ?? ''));
        if (!in_array($trigger, ['checkout', 'checkin', 'booking_confirmation'], true)) {
            throw new DomainException('Ungültiger Ausstellungszeitpunkt.');
        }

        $statuses = $this->checkedValues($input['statuses'] ?? [], ['confirmed', 'standby', 'cancelled']);
        $payments = $this->checkedValues($input['payments'] ?? [], ['unpaid', 'partial', 'paid']);
        $channels = $this->checkedValues($input['channels'] ?? [], ['direct', 'manual', 'ota', 'synthetic_test']);
        $batchLimit = (int) ($input['batch_limit'] ?? 0);
        if ($batchLimit < 1 || $batchLimit > 50) {
            throw new DomainException('Das Batchlimit muss zwischen 1 und 50 Buchungen liegen.');
        }
        $queueHandoff = sanitize_key((string) ($input['queue_handoff'] ?? 'disabled'));
        if (!in_array($queueHandoff, ['disabled', Krone_Accounting_Profile::mode()==='production'?'invoice_queue':'local_test_queue'], true)) {
            throw new DomainException('Ungültige Versandübergabe.');
        }
        $recipient = sanitize_email((string) ($input['handoff_recipient'] ?? ''));
        $language = sanitize_key((string) ($input['handoff_language'] ?? 'de'));
        if (!in_array($language, ['de', 'en', 'auto'], true)) {
            throw new DomainException('Ungültige Sprache für die Versandübergabe.');
        }
        if (Krone_Payment_Review::active()) $recipient='';
        if (!Krone_Payment_Review::active() && $queueHandoff === 'local_test_queue' && (
            !is_email($recipient) || !preg_match('/@example\.test$/iD', $recipient)
        )) {
            throw new DomainException('Die Testübergabe ist ausschließlich an eine gültige Adresse unter @example.test zulässig.');
        }

        return [
            'trigger' => $trigger,
            'start_date' => $date,
            'statuses' => $statuses,
            'payments' => $payments,
            'channels' => $channels,
            'batch_limit' => $batchLimit,
            'policy_approved' => (string) ($input['approval_phrase'] ?? '') === self::APPROVAL_PHRASE,
            'queue_handoff' => $queueHandoff,
            'handoff_recipient' => $queueHandoff === 'local_test_queue' ? $recipient : '',
            'handoff_language' => $language,
            'timezone' => wp_timezone()->getName(),
        ];
    }

    // VikBooking writes orderhistory.dt in UTC. Creation alone is not a confirmation.
    private const CONFIRMATION_EVENTS="'NC','NB','P0','TC','AC','AN','NO'";

    public static function triggerTime(array $booking,string $trigger): int
    {
        if (in_array($trigger,['checkin','checkout'],true)) return (int)$booking[$trigger];
        if ($trigger!=='booking_confirmation') throw new DomainException('Unbekannter Ausstellungszeitpunkt.');
        if (!Krone_Accounting_Profile::live()) return (int)$booking['ts'];
        global $wpdb;
        $dt=$wpdb->get_var($wpdb->prepare("SELECT MAX(dt) FROM {$wpdb->prefix}vikbooking_orderhistory
            WHERE idorder=%d AND type IN (".self::CONFIRMATION_EVENTS.")",(int)$booking['id']));
        if ($wpdb->last_error || !$dt) return 0;
        $date=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$dt,new DateTimeZone('UTC'));
        return $date && $date->format('Y-m-d H:i:s')===$dt ? $date->getTimestamp() : 0;
    }

    public function preview(int $afterBookingId = 0, bool $syntheticOnly = false, bool $reconcile = false): array
    {
        Krone_Accounting_Profile::check('generator');
        $this->assertLocalOnly();
        $settings = $this->validatedSettings();
        if (!$settings['policy_approved']) {
            throw new DomainException('Die fachlichen Abrechnungsregeln wurden noch nicht ausdrücklich freigegeben.');
        }
        foreach (['statuses', 'payments', 'channels'] as $required) {
            if (!$settings[$required]) {
                throw new DomainException('Buchungsstatus, Zahlungsstatus und Buchungskanäle müssen ausdrücklich konfiguriert werden.');
            }
        }
        if ($syntheticOnly && !in_array('synthetic_test', $settings['channels'], true)) {
            throw new DomainException('Für einen Testlauf muss der synthetische Testkanal ausdrücklich zugelassen sein.');
        }

        global $wpdb;
        $table = $wpdb->prefix . 'vikbooking_orders';
        $timezone = wp_timezone();
        $start = (new DateTimeImmutable($settings['start_date'] . ' 00:00:00', $timezone))->getTimestamp();
        $now = time();
        $triggerColumn = [
            'checkout' => 'checkout',
            'checkin' => 'checkin',
            'booking_confirmation' => 'ts',
        ][$settings['trigger']];
        $syntheticFilter = $syntheticOnly ? " AND channel = 'synthetic-local-test'" : '';
        if (Krone_Accounting_Profile::live()) {
            if ($settings['trigger']==='booking_confirmation') {
                $triggerColumn="(SELECT TIMESTAMPDIFF(SECOND,'1970-01-01 00:00:00',MAX(h.dt))
                    FROM {$wpdb->prefix}vikbooking_orderhistory h WHERE h.idorder={$table}.id
                    AND h.type IN (".self::CONFIRMATION_EVENTS."))";
            }
            $plan=Krone_Production::plan();
            $syntheticFilter.=" AND id>".(int)$plan['cutoff']." AND ts>=".(int)$plan['since'];
            if (!in_array('ota',$settings['channels'],true)) {
                $syntheticFilter.=" AND COALESCE(channel,'')='' AND COALESCE(idorderota,'') IN ('','0')";
            }
        }
        if (Krone_Invoice_Automation::generating() && Krone_Payment_Review::active()) {
            if (!$syntheticOnly && Krone_Accounting_Profile::mode()==='local') {
                if ($target=Krone_Accounting_Desk::localTarget()) $syntheticFilter.=" AND id=".$target;
                $syntheticFilter.=" AND ((COALESCE(channel,'')='' AND COALESCE(idorderota,0)=0) OR channel='krone-ota-test_Booking.com') AND status='confirmed'
                    AND EXISTS (SELECT 1 FROM {$wpdb->prefix}krone_invoice_audit a
                        WHERE a.booking_id={$table}.id AND a.event_type='payment_review')";
            }
            // Revisit unfinished handoffs, never take ownership of manual or historical invoices.
            $syntheticFilter.=" AND NOT EXISTS (SELECT 1 FROM {$wpdb->prefix}krone_invoice_documents d
                WHERE d.booking_id={$table}.id AND d.status='issued' AND
                (d.draft_snapshot NOT LIKE '%\"cron_handoff\"%' OR EXISTS
                 (SELECT 1 FROM {$wpdb->prefix}krone_invoice_mail_jobs j WHERE j.document_id=d.id)))";
        }
        $query = $wpdb->prepare(
            "SELECT id, status, closure, checkin, checkout, ts, idorderota, channel, sid, custdata,
                    total, totpaid, refund
               FROM {$table}
              WHERE id > %d AND {$triggerColumn} >= %d AND {$triggerColumn} <= %d{$syntheticFilter}
              ORDER BY id ASC LIMIT %d",
            max(0, $afterBookingId),
            $start,
            $now,
            $settings['batch_limit'] + 1
        );
        $wpdb->last_error = '';
        $rows = $wpdb->get_results($query, ARRAY_A);
        if (!is_array($rows) || $wpdb->last_error !== '') {
            throw new RuntimeException('Buchungskandidaten konnten nicht gelesen werden: ' . $wpdb->last_error);
        }

        $hasMore = count($rows) > $settings['batch_limit'];
        if ($hasMore) {
            array_pop($rows);
        }
        $items = [];
        foreach ($rows as $booking) {
            $problem='';
            if ($reconcile && $booking['status']==='confirmed' && empty($booking['closure'])
                && in_array(self::channelType($booking),$settings['channels'],true)
                && in_array('confirmed',$settings['statuses'],true) && in_array('paid',$settings['payments'],true)
                && $this->paymentStatus($booking)==='paid') {
                try {
                    Krone_Payment_Review::reconcileScheduled((int)$booking['id']);
                } catch (DomainException $e) {
                    $problem='Zahlungsabgleich · '.$e->getMessage();
                }
            }
            $item=$this->inspectBooking($booking,$settings,$syntheticOnly);
            if ($problem && $item['outcome']==='blocked') $item['reason']=$problem;
            $items[]=$item;
        }
        $nextCursor = $hasMore && $rows ? (int) end($rows)['id'] : 0;
        $fingerprint = array_map(static function (array $item): array {
            return [
                'id' => $item['booking_id'],
                'status' => $item['booking_status'],
                'trigger' => $item['trigger_timestamp'],
                'channel' => $item['channel'],
                'payment' => $item['payment_status'],
                'gross' => $item['gross_cents'],
                'outcome' => $item['outcome'],
                'document_id' => $item['document_id'],
                'revision' => $item['draft_revision'],
            ];
        }, $items);
        $encoded = wp_json_encode([$settings, $afterBookingId, $syntheticOnly, $fingerprint]);
        if (!is_string($encoded)) {
            throw new RuntimeException('Generatorvorschau konnte nicht sicher serialisiert werden.');
        }

        return [
            'items' => $items,
            'after_booking_id' => max(0, $afterBookingId),
            'next_cursor' => $nextCursor,
            'synthetic_only' => $syntheticOnly,
            'preview_hash' => hash('sha256', Krone_Accounting_Profile::name() . ':' . $encoded),
            'eligible_count' => count(array_filter($items, static function (array $item): bool {
                return in_array($item['outcome'], ['issue', 'resume'], true);
            })),
        ];
    }

    public function execute(array $preview, string $expectedHash, bool $confirmed, int $actorId): array
    {
        Krone_Accounting_Profile::check('generator');
        if (Krone_Payment_Review::active()) Krone_Invoice_Automation::nativeGuard();
        if (!$confirmed) {
            throw new DomainException('Die Rechnungsausstellung wurde nicht ausdrücklich bestätigt.');
        }
        $current = $this->preview((int) $preview['after_booking_id'], !empty($preview['synthetic_only']));
        if ($expectedHash === '' || !hash_equals($current['preview_hash'], $expectedHash)) {
            throw new DomainException('Buchungsdaten oder Richtlinien haben sich seit der Vorschau geändert. Bitte erneut prüfen.');
        }
        if ($current['eligible_count'] < 1) {
            throw new DomainException('In dieser Vorschau gibt es keine ausstellungsfähigen Buchungen.');
        }

        global $wpdb;
        $lockName = Krone_Invoice_Automation::LOCK;
        $lock = (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 10)', $lockName));
        if ($wpdb->last_error !== '' || $lock !== 1) {
            throw new DomainException('Ein anderer Generatorlauf ist aktiv oder der Parallelitätsschutz ist nicht verfügbar.');
        }

        try {
            $current = $this->preview((int) $preview['after_booking_id'], !empty($preview['synthetic_only']));
            if (!hash_equals($current['preview_hash'], $expectedHash)) {
                throw new DomainException('Buchungsdaten oder Richtlinien haben sich während der Beanspruchung geändert. Bitte erneut prüfen.');
            }
            return $this->executeLocked($current, $actorId);
        } finally {
            $released = $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lockName));
            if ($wpdb->last_error !== '' || (string) $released !== '1') {
                throw new RuntimeException('Generator-Parallelitätssperre konnte nicht ordnungsgemäß freigegeben werden: ' . $wpdb->last_error);
            }
        }
    }

    private function executeLocked(array $current, int $actorId): array
    {
        $settings = $this->validatedSettings();
        $runId = $this->store->beginGeneratorRun([
            'mode' => Krone_Invoice_Automation::generating() ? 'cron_'.Krone_Accounting_Profile::mode()
                : (!empty($current['synthetic_only']) ? 'synthetic_test' : 'manual'),
            'trigger' => $settings['trigger'],
            'start_date' => $settings['start_date'],
            'cursor' => (int) $current['after_booking_id'],
            'config' => $settings,
            'candidate_count' => count($current['items']),
            'created_by' => max(0, $actorId),
        ]);
        $results = [];
        $counts = ['issued' => 0, 'repeated' => 0, 'queued' => 0, 'queue_failed' => 0, 'failed' => 0];
        foreach ($current['items'] as $item) {
            if (!Krone_Invoice_Automation::canStart()) {
                $current['next_cursor']=max(0,(int)$item['booking_id']-1);
                break;
            }
            if (!in_array($item['outcome'], ['issue', 'resume'], true)) {
                $results[] = [
                    'booking_id' => (int) $item['booking_id'],
                    'outcome' => $item['outcome'],
                    'document_id' => $item['document_id'],
                    'invoice_number' => '',
                    'reason' => $item['reason'],
                ];
                continue;
            }
            try {
                if (Krone_Payment_Review::active()) Krone_Invoice_Automation::nativeGuard();
                $issued = (new Krone_Invoice_Issuer($this->store))->issueBooking((int) $item['booking_id'], $item['draft_revision'],$settings);
                $counts[$issued['repeated'] ? 'repeated' : 'issued']++;
                $result = [
                    'booking_id' => (int) $item['booking_id'],
                    'outcome' => $issued['repeated'] ? 'already_issued' : 'issued',
                    'document_id' => (int) $issued['document']['id'],
                    'invoice_number' => (string) $issued['document']['invoice_number'],
                    'reason' => '',
                ];
                if ($settings['queue_handoff'] !== 'disabled') {
                    try {
                        if (Krone_Accounting_Profile::cliTest()) do_action('krone_test_issue_checkpoint','handoff',$issued['document']['id']);
                        $mailer = new Krone_Invoice_Mailer($this->store);
                        $job = $mailer->queueOnly(
                            (int) $issued['document']['id'],
                            Krone_Payment_Review::active() ? Krone_Mail_Recipient::address($issued['document']) : $settings['handoff_recipient'],
                            $settings['handoff_language'],
                            'generator-' . hash('sha256', Krone_Accounting_Profile::name().'|' . (int) $issued['document']['id']),
                            $actorId
                        );
                        if ($job['status'] === 'queued') {
                            $counts['queued']++;
                            if (Krone_Accounting_Profile::cliTest()) do_action('krone_test_issue_checkpoint','queued',$issued['document']['id']);
                            $result['mail_job_id'] = (int) $job['id'];
                        }
                    } catch (Throwable $exception) {
                        $counts['queue_failed']++;
                        $result['queue_error'] = Krone_Invoice_Automation::generating() ? 'Auftrag prüfen. Empfänger, Beleg oder Freigabe ungeklärt.' : $exception->getMessage();
                    }
                }
            } catch (Throwable $exception) {
                $counts['failed']++;
                $result = [
                    'booking_id' => (int) $item['booking_id'],
                    'outcome' => 'failed',
                    'document_id' => null,
                    'invoice_number' => '',
                    'reason' => Krone_Invoice_Automation::generating() ? 'Ausstellung fehlgeschlagen. Beleg prüfen.' : $exception->getMessage(),
                ];
            }
            $results[] = $result;
        }
        $status = $counts['failed'] > 0 || $counts['queue_failed'] > 0 ? 'completed_with_errors' : 'completed';
        if (Krone_Invoice_Automation::generating() && Krone_Invoice_Automation::stopped()) $status='budget_stop';
        $this->store->finishGeneratorRun($runId, $status, $counts, $results);

        return ['run_id' => $runId, 'counts' => $counts, 'results' => $results, 'next_cursor' => $current['next_cursor']];
    }

    public function render(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die('Keine Berechtigung.', '', ['response' => 403]);
        }

        $message = '';
        $error = '';
        $preview = null;
        $execution = null;
        $settings = $this->settings();
        if (isset($_POST['krone_generator_action'])) {
            if (!isset($_POST['_wpnonce']) || !wp_verify_nonce(
                sanitize_text_field(wp_unslash($_POST['_wpnonce'])),
                'krone_invoice_generator'
            )) {
                wp_die('Ungültiger Sicherheitsnonce.', '', ['response' => 403]);
            }
            try {
                $action = sanitize_key(wp_unslash($_POST['krone_generator_action']));
                if (in_array($action,['run_generate','run_send'],true)) {
                    $target=trim((string)($_POST['target_booking']??''));
                    if ($target!=='' && !preg_match('/^[1-9][0-9]{0,9}$/D',$target)) throw new DomainException('Bitte die interne Buchungsnummer prüfen.');
                    $message=Krone_Accounting_Desk::run(substr($action,4),$settings,(int)$target);
                } elseif (in_array($action,['pause_generate','pause_send','resume_generate','resume_send'],true)) {
                    [$command,$kind]=explode('_',$action);
                    if ($command==='resume') Krone_Accounting_Profile::check('cron');
                    update_option('krone_pause_'.$kind,$command==='pause'?'1':'0',false);
                    $this->store->audit(null,null,'automation_control',$action);
                    $message='Betriebsstopp aktualisiert. Zeitgeber und Freigaben bleiben unverändert.';
                } elseif ($action === 'save_settings') {
                    $input = isset($_POST['settings']) && is_array($_POST['settings']) ? wp_unslash($_POST['settings']) : [];
                    $settings = $this->sanitizeSettings($input);
                    $settings['policy_approved_by'] = $settings['policy_approved'] ? get_current_user_id() : 0;
                    $settings['policy_approved_at'] = $settings['policy_approved'] ? current_time('mysql', true) : '';
                    Krone_Accounting_Profile::check('settings');
                    update_option(Krone_Accounting_Profile::live()?'krone_live_generator':self::OPTION, $settings, false);
                    $message = 'Generatorregeln gespeichert. Aktive Cronjobs nutzen die bestätigten Regeln beim nächsten Lauf.';
                } elseif ($action === 'preview' || $action === 'execute') {
                    $cursor = max(0, (int) ($_POST['cursor'] ?? 0));
                    $syntheticOnly = (string) ($_POST['synthetic_test'] ?? '') === '1';
                    $preview = $this->preview($cursor, $syntheticOnly);
                    if ($action === 'execute') {
                        $execution = $this->execute(
                            $preview,
                            sanitize_text_field(wp_unslash((string) ($_POST['preview_hash'] ?? ''))),
                            (string) ($_POST['issue_confirm'] ?? '') === '1',
                            get_current_user_id()
                        );
                        $message = 'Generatorlauf ' . $execution['run_id'] . ' abgeschlossen.';
                        $preview = $this->preview($cursor, $syntheticOnly);
                    }
                }
            } catch (Throwable $exception) {
                $error = $exception->getMessage();
            }
        }

        $settings = array_merge([
            'trigger' => 'checkout',
            'start_date' => '',
            'statuses' => [],
            'payments' => [],
            'channels' => [],
            'batch_limit' => 3,
            'policy_approved' => false,
            'queue_handoff' => 'disabled',
            'handoff_recipient' => '',
            'handoff_language' => 'de',
        ], $settings);

        echo '<div class="wrap"><h1>Automatisierung</h1>';
        Krone_Accounting_Desk::nav();
        Krone_Invoice_Automation::display();
        echo '<form method="post">';
        wp_nonce_field('krone_invoice_generator');
        if (Krone_Accounting_Profile::mode()==='local') {
            echo '<p><label>Einzellauf auf Buchungsnummer begrenzen <input name="target_booking" inputmode="numeric" pattern="[1-9][0-9]{0,9}" placeholder="Optional"></label></p>';
        }
        foreach (['generate'=>'Generator','send'=>'Versand'] as $kind=>$label) {
            if (Krone_Accounting_Profile::mode()==='local') {
                echo '<button class="button button-primary" name="krone_generator_action" value="run_'.$kind.'">'.($kind==='generate'?'Jetzt Testrechnungen erstellen':'Jetzt im Testprofil versenden').'</button> ';
            }
            $paused=get_option('krone_pause_'.$kind,false);
            echo '<button class="button" name="krone_generator_action" value="'.($paused?'resume_':'pause_').$kind.'">'.$label.($paused?' fortsetzen':' pausieren').'</button> ';
        }
        echo '</form><p>Die Anzahl je Lauf stellst du unter „Vorgänge je Lauf“ ein. Bei erreichtem Zeitbudget setzt der nächste Lauf die Verarbeitung fort. <a href="admin.php?page=vikbooking&amp;view=crons">Versandparameter und Laufprotokolle in VikBooking</a>. Diese Ansicht aktiviert keine Zeitgeber. Laufende Einzelvorgänge können noch abschließen.</p>';
        if ($message !== '') echo '<div class="notice notice-success"><p>' . esc_html($message) . '</p></div>';
        if ($error !== '') echo '<div class="notice notice-error"><p>' . esc_html($error) . '</p></div>';
        if (Krone_Accounting_Profile::live()) {
            echo '<p>Produktivbetrieb seit '.esc_html(Krone_Production::plan()['start']).' · Nur bestätigte Direkt- und Rezeptionsbuchungen. Der gewählte Zeitpunkt gilt für Generatorvorschau, Sammelläufe und veröffentlichte Jobs. Manuelle Einzelrechnungen sind davon unabhängig.</p>';
        }
        $this->renderSettingsForm($settings);
        $this->renderPreviewForm();
        if ($preview) $this->renderPreview($preview, $execution);
        $this->renderRunHistory();
        echo '</div>';
    }

    private function renderSettingsForm(array $settings): void
    {
        echo '<h2>Abrechnungsregeln</h2><form method="post"><input type="hidden" name="_wpnonce" value="' . esc_attr(wp_create_nonce('krone_invoice_generator')) . '"><input type="hidden" name="krone_generator_action" value="save_settings">';
        echo '<table class="form-table"><tbody>';
        echo '<tr><th><label for="generator-trigger">Ausstellungszeitpunkt</label></th><td><select id="generator-trigger" name="settings[trigger]">';
        foreach (['checkout' => 'Check-out', 'checkin' => 'Check-in', 'booking_confirmation' => 'Buchungsbestätigung'] as $value => $label) {
            echo '<option value="' . esc_attr($value) . '"' . selected($settings['trigger'], $value, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select></td></tr><tr><th><label for="generator-start">Startdatum (einschließlich)</label></th><td><input id="generator-start" type="date" name="settings[start_date]" value="' . esc_attr($settings['start_date']) . '" required></td></tr>';
        echo '<tr><th>Buchungsstatus</th><td>';
        $this->renderChecks('statuses', ['confirmed' => 'Bestätigt', 'standby' => 'Warteliste', 'cancelled' => 'Storniert'], $settings['statuses']);
        echo '</td></tr><tr><th>Zahlungsstatus (beobachtet)</th><td>';
        $this->renderChecks('payments', ['unpaid' => 'Unbezahlt', 'partial' => 'Teilbezahlt', 'paid' => 'Vollständig bezahlt'], $settings['payments']);
        echo '<p class="description">Erstattungen und nicht lesbare Zahlungswerte bleiben unabhängig von dieser Auswahl blockiert.</p></td></tr><tr><th>Buchungskanäle</th><td>';
        $this->renderChecks('channels', ['direct' => 'Direktbuchung', 'manual' => 'Manuell erfasst'] + (Krone_Accounting_Profile::live()?['ota'=>'Channel Manager (z. B. Booking.com)']:['ota'=>'OTA','synthetic_test'=>'Synthetische lokale Testbuchung']), $settings['channels']);
        echo '</td></tr><tr><th><label for="generator-limit">Vorgänge je Lauf</label></th><td><input id="generator-limit" type="number" min="1" max="50" name="settings[batch_limit]" value="' . (int) $settings['batch_limit'] . '"></td></tr>';
        $approval = !empty($settings['policy_approved'])
            ? 'freigegeben durch Administrator #' . (int) ($settings['policy_approved_by'] ?? 0) . ' am ' . (string) ($settings['policy_approved_at'] ?? '')
            : 'nicht freigegeben';
        echo '<tr><th>Fachliche Freigabe</th><td><p>Die Auswahl filtert die Vorschau. Für eine automatische Standardrechnung muss die Buchung bestätigt und der Zahlungsstand geklärt sein. Teilzahlungen und Stornos brauchen eine separate Prüfung.</p><label><input type="checkbox" name="settings[approval_phrase]" value="' . esc_attr(self::APPROVAL_PHRASE) . '"> Regeln für die Ausstellung bestätigen</label><p>Aktueller Freigabestatus: <strong>' . esc_html($approval) . '</strong></p></td></tr>';
        echo '<tr><th>Übergabe an Versandwarteschlange</th><td><select name="settings[queue_handoff]"><option value="disabled"' . selected($settings['queue_handoff'], 'disabled', false) . '>Deaktiviert</option><option value="'.(Krone_Accounting_Profile::live()?'invoice_queue':'local_test_queue').'"' . selected($settings['queue_handoff'], Krone_Accounting_Profile::live()?'invoice_queue':'local_test_queue', false) . '>'.(Krone_Accounting_Profile::live()?'Rechnungsversand':'Testwarteschlange').'</option></select><p>' . (Krone_Payment_Review::active() ? 'Empfänger aus VikBooking' : '<label>Testempfänger <input type="email" name="settings[handoff_recipient]" value="' . esc_attr($settings['handoff_recipient']) . '"></label>') . ' <label>Sprache <select name="settings[handoff_language]"><option value="auto"' . selected($settings['handoff_language'], 'auto', false) . '>Automatisch</option><option value="de"' . selected($settings['handoff_language'], 'de', false) . '>Deutsch</option><option value="en"' . selected($settings['handoff_language'], 'en', false) . '>English</option></select></label></p><p class="description">Der Versand startet erst mit einem eigenen Lauf.</p></td></tr>';
        echo '</tbody></table><p><button class="button button-primary">Regeln speichern</button></p></form>';
    }

    private function renderPreviewForm(): void
    {
        echo '<h2>Vorschau und Rechnungsausstellung</h2><form method="post"><input type="hidden" name="_wpnonce" value="' . esc_attr(wp_create_nonce('krone_invoice_generator')) . '"><input type="hidden" name="krone_generator_action" value="preview"><label>Fortsetzen ab Buchungs-ID <input type="number" min="0" name="cursor" value="0"></label> '.(Krone_Accounting_Profile::live()?'':'<label><input type="checkbox" name="synthetic_test" value="1"> Ausschließlich synthetische lokale Testbuchungen</label>').' <button class="button">Auswahl prüfen</button></form>';
    }

    private function renderPreview(array $preview, ?array $execution): void
    {
        if ($execution) {
            echo '<h2>Laufergebnis</h2><p>Ausgestellt: ' . (int) $execution['counts']['issued'] . ' · bereits vorhanden: ' . (int) $execution['counts']['repeated'] . ' · Warteschlange: ' . (int) $execution['counts']['queued'] . ' · Fehler: ' . (int) $execution['counts']['failed'] . '</p>';
            foreach ($execution['results'] as $result) {
                echo '<p>Buchung ' . (int) $result['booking_id'] . ': ' . esc_html($result['outcome'] . ($result['invoice_number'] !== '' ? ' · ' . $result['invoice_number'] : '') . ($result['reason'] !== '' ? ' · ' . $result['reason'] : '')) . '</p>';
            }
        }
        echo '<h2>Dry-Run-Ergebnisse</h2><p>Prüfungen: ' . count($preview['items']) . ' · ausstellungsfähig: ' . (int) $preview['eligible_count'] . '</p>';
        echo '<table class="widefat striped"><thead><tr><th>Buchung</th><th>Kunde</th><th>Aufenthalt</th><th>Buchungsstatus</th><th>Zahlungsstatus</th><th>Betrag</th><th>Vorhandene Rechnungen</th><th>Prüfung / Blockierung</th><th>Vorgesehene Aktion</th></tr></thead><tbody>';
        foreach ($preview['items'] as $item) {
            echo '<tr><td>' . (int) $item['booking_id'] . '</td><td>' . esc_html($item['customer_name']) . '</td><td>' . esc_html($item['stay']) . '</td><td>' . esc_html($item['booking_status']) . '</td><td>' . esc_html($item['payment_status']) . '</td><td>' . esc_html($item['amount']) . '</td><td>' . esc_html($item['existing_invoices']) . '</td><td>' . esc_html($item['reason']) . '</td><td>' . esc_html($item['action']) . '</td></tr>';
        }
        echo '</tbody></table>';
        if ($preview['next_cursor'] > 0) {
            echo '<p>Weitere Buchungen vorhanden. Nächster Cursor: ' . (int) $preview['next_cursor'] . '</p>';
            echo '<form method="post"><input type="hidden" name="_wpnonce" value="' . esc_attr(wp_create_nonce('krone_invoice_generator')) . '"><input type="hidden" name="krone_generator_action" value="preview"><input type="hidden" name="cursor" value="' . (int) $preview['next_cursor'] . '"><input type="hidden" name="synthetic_test" value="' . (!empty($preview['synthetic_only']) ? '1' : '0') . '"><button class="button">Nächste Seite als Dry-Run prüfen</button></form>';
        }
        if ($preview['eligible_count'] > 0) {
            echo '<form method="post" style="margin-top:16px"><input type="hidden" name="_wpnonce" value="' . esc_attr(wp_create_nonce('krone_invoice_generator')) . '"><input type="hidden" name="krone_generator_action" value="execute"><input type="hidden" name="cursor" value="' . (int) $preview['after_booking_id'] . '"><input type="hidden" name="synthetic_test" value="' . (!empty($preview['synthetic_only']) ? '1' : '0') . '"><input type="hidden" name="preview_hash" value="' . esc_attr($preview['preview_hash']) . '"><label><input type="checkbox" name="issue_confirm" value="1"> Ich bestätige die Ausstellung dieses Batches. Jede ausgestellte Rechnung bleibt unverändert.</label> <button class="button button-primary">Ausstellung ausführen</button></form>';
        }
    }

    private function renderRunHistory(): void
    {
        $runs = $this->store->recentGeneratorRuns(20);
        echo '<h2>Generatorhistorie</h2><table class="widefat striped"><thead><tr><th>Lauf</th><th>Modus</th><th>Status</th><th>Kandidaten</th><th>Start</th><th>Ende</th><th>Ergebnis</th></tr></thead><tbody>';
        foreach ($runs as $run) {
            $counts = json_decode((string) $run['counts_json'], true);
            echo '<tr><td>' . (int) $run['id'] . '</td><td>' . esc_html($run['mode']) . '</td><td>' . esc_html($run['status']) . '</td><td>' . (int) $run['candidate_count'] . '</td><td>' . esc_html($run['started_at']) . '</td><td>' . esc_html((string) $run['finished_at']) . '</td><td>' . esc_html(is_array($counts) ? wp_json_encode($counts) : '');
            $results = json_decode((string) ($run['results_json'] ?? ''), true);
            if (is_array($results)) {
                echo '<details><summary>Einzelhistorie</summary>';
                foreach ($results as $result) {
                    echo '<p>Buchung ' . (int) ($result['booking_id'] ?? 0) . ': ' . esc_html((string) ($result['outcome'] ?? 'unknown'));
                    if (!empty($result['invoice_number'])) echo ' · ' . esc_html((string) $result['invoice_number']);
                    if (!empty($result['reason'])) echo '<br>' . esc_html((string) $result['reason']);
                    if (!empty($result['queue_error'])) echo '<br>Queue: ' . esc_html((string) $result['queue_error']);
                    echo '</p>';
                }
                echo '</details>';
            }
            echo '</td></tr>';
        }
        if (!$runs) echo '<tr><td colspan="7">Noch keine Ausstellungsläufe.</td></tr>';
        echo '</tbody></table>';
    }

    private function inspectBooking(array $booking, array $settings, bool $syntheticOnly): array
    {
        $id = (int) $booking['id'];
        $status = sanitize_key((string) ($booking['status'] ?? 'unknown'));
        $channel = $this->channelType($booking);
        $payment = $this->paymentStatus($booking);
        if ($channel==='ota' && !Krone_OTA_Settlement::imported($booking)) {
            $payment='unknown';
            try {
                $ota=Krone_OTA_Settlement::read($id);
                if (!$ota['stop']) $payment=$ota['guest']?'paid':'unpaid';
            } catch (DomainException $e) { /* Unverified contract. */ }
        }
        $triggerTimestamp = self::triggerTime($booking,$settings['trigger']);
        $timezone = wp_timezone();
        $stay = (new DateTimeImmutable('@' . (int) $booking['checkin']))->setTimezone($timezone)->format('Y-m-d')
            . ' – ' . (new DateTimeImmutable('@' . (int) $booking['checkout']))->setTimezone($timezone)->format('Y-m-d');
        $customer = $this->customerDetails($booking);
        $customerName = $customer['name'] !== '' ? $customer['name'] : '—';

        $existing = $this->store->findByBooking($id);
        $native = $this->nativeInvoiceExists($id);
        $existingInvoices = [];
        if ($existing) $existingInvoices[] = 'Krone ' . $existing['status'] . ' (' . $existing['invoice_number'] . ')';
        if ($native) $existingInvoices[] = 'native VikBooking';
        $item = [
            'booking_id' => $id,
            'customer_name' => $customerName,
            'stay' => $stay,
            'booking_status' => $status,
            'payment_status' => $payment,
            'amount' => '—',
            'gross_cents' => null,
            'existing_invoices' => $existingInvoices ? implode(', ', $existingInvoices) : 'keine',
            'channel' => $channel,
            'trigger_timestamp' => $triggerTimestamp,
            'document_id' => $existing ? (int) $existing['id'] : null,
            'draft_revision' => '',
            'outcome' => 'blocked',
            'reason' => '',
            'action' => 'blockiert',
        ];

        $correctionBlock = Krone_Accounting_Profile::standardBlock($this->store, $id);
        if ($correctionBlock !== '') {
            $item['reason'] = $correctionBlock;
            return $item;
        }
        $handoff=false;
        if ($existing && $existing['status']==='issued' && Krone_Invoice_Automation::generating()
            && Krone_Payment_Review::active() && !$this->store->latestMailJob((int)$existing['id'])) {
            $saved=json_decode($existing['draft_snapshot'],true);
            $handoff=($saved['cron_handoff'] ?? '')===hash('sha256',serialize($settings));
        }
        if ($existing && $existing['status'] === 'issued' && !$handoff) {
            try {
                Krone_Native_Services::assertUnchanged($existing);
            } catch (DomainException $error) {
                $item['reason'] = $error->getMessage();
                return $item;
            }
            $item['outcome'] = 'already_issued';
            $item['reason'] = 'Krone-Rechnung ist bereits ausgestellt; keine Änderung.';
            $item['action'] = 'Überspringen';
            return $item;
        }
        $problems = [];
        if (!in_array($status, $settings['statuses'], true)) $problems[] = 'Buchungsstatus nicht freigegeben';
        if ($status !== 'confirmed') $problems[] = 'Zentrale Ausstellung unterstützt nur bestätigte Buchungen';
        if (!empty($booking['closure'])) $problems[] = 'Buchung geschlossen';
        if ($syntheticOnly && $channel !== 'synthetic_test') $problems[] = 'Keine synthetische Testbuchung';
        if (!in_array($channel, $settings['channels'], true)) $problems[] = 'Buchungskanal nicht freigegeben oder ungeklärt';
        if (!in_array($payment, $settings['payments'], true)) $problems[] = $payment === 'unknown' ? 'Zahlungsstatus ungeklärt' : 'Zahlungsstatus nicht freigegeben';
        if ($payment === 'refunded') $problems[] = 'Erstattungsfall muss fachlich geprüft werden';
        if ($native) $problems[] = 'Native VikBooking-Rechnung vorhanden';
        if ($existing && !$handoff && !in_array($existing['status'], ['failed', 'rendered_pending_archive', 'number_reserved'], true)) {
            $problems[] = 'Vorhandener Krone-Beleg ist nicht wiederanlauffähig';
        }
        if (!$customer['complete']) $problems[] = 'Kundenname oder Kundenanschrift fehlt';
        if ($problems) {
            $item['reason'] = implode('; ', $problems);
            return $item;
        }

        try {
            $draft = $this->bookingDraft->read($id, $this->rules);
            Krone_Production::preflight($draft,$settings);
            Krone_Payment_Review::guard($draft);
            $item['draft_revision'] = (string) ($draft['booking_revision'] ?? '');
            if (($draft['status'] ?? '') !== 'calculated' || !is_array($draft['totals'] ?? null)) {
                $issues = array_map('strval', (array) ($draft['issues'] ?? []));
                $item['reason'] = $issues ? 'Abrechnungsprüfung blockiert: ' . implode(', ', $issues) : 'Zentrale Abrechnungsprüfung blockiert';
                return $item;
            }
            $item['gross_cents'] = (int) $draft['original_gross'];
            $item['amount'] = number_format($item['gross_cents'] / 100, 2, ',', '.') . ' ' . (string) $draft['currency'];
        } catch (DomainException $exception) {
            $item['reason'] = 'Zentrale Abrechnungsprüfung blockiert: ' . $exception->getMessage();
            return $item;
        }

        $item['outcome'] = $existing ? 'resume' : 'issue';
        $item['reason'] = 'Abrechnungsprüfung erfolgreich';
        $item['action'] = $existing ? 'Wiederanlauf über zentralen Issuer' : 'Ausstellen über zentralen Issuer';
        return $item;
    }

    private function paymentStatus(array $booking): string
    {
        try {
            $total = Krone_Accounting_Rules::decimal((string) ($booking['total'] ?? ''));
            $paid = Krone_Accounting_Rules::decimal((string) (($booking['totpaid'] ?? '') === '' ? '0' : $booking['totpaid']));
            if ($total <= 0 || $paid < 0) return 'unknown';
            $refund = Krone_Accounting_Rules::decimal((string) (($booking['refund'] ?? '') === '' ? '0' : $booking['refund']));
            if ($refund > 0) return 'refunded';
            if ($refund < 0) return 'unknown';
            if ($paid === 0) return 'unpaid';
            return $paid >= $total ? 'paid' : 'partial';
        } catch (DomainException $exception) {
            return 'unknown';
        }
    }

    public static function channelType(array $booking): string
    {
        $channel = trim((string) ($booking['channel'] ?? ''));
        $otaId = empty($booking['idorderota']) ? 0 : 1;
        if ($channel === 'synthetic-local-test') return 'synthetic_test';
        if ($otaId > 0 && $channel !== '') return 'ota';
        if ($otaId===0 && $channel==='' && !empty($booking['id'])) {
            // Both the reception and the public booking form assign a SID.
            global $wpdb;
            $events=$wpdb->get_col($wpdb->prepare("SELECT DISTINCT type FROM {$wpdb->prefix}vikbooking_orderhistory
                WHERE idorder=%d AND type IN ('NB','NC','NP','NO')",(int)$booking['id']));
            if ($wpdb->last_error || !$events || in_array('NO',$events,true)) return 'unknown';
            if (in_array('NB',$events,true)) return count($events)===1?'manual':'unknown';
            return 'direct';
        }
        return 'unknown';
    }

    private function customerDetails(array $booking): array
    {
        $data = json_decode((string) ($booking['custdata'] ?? ''), true);
        if (!is_array($data)) $data = [];
        $native = [];
        if (class_exists('VikBooking') && method_exists('VikBooking', 'getCPinInstance')) {
            $provider = VikBooking::getCPinInstance();
            if (is_object($provider) && method_exists($provider, 'getCustomerFromBooking')) {
                $native = $provider->getCustomerFromBooking((int) $booking['id']);
                if (!is_array($native)) $native = [];
            }
        }
        $name = trim(implode(' ', array_filter([
            (string) ($native['first_name'] ?? $data['custname'] ?? ''),
            (string) ($native['last_name'] ?? $data['custlastname'] ?? ''),
        ])));
        $company = trim((string) ($native['company'] ?? $data['company'] ?? ''));
        $address = trim((string) ($native['address'] ?? $data['custaddress'] ?? $data['address'] ?? ''));
        $zip = trim((string) ($native['zip'] ?? $data['zip'] ?? ''));
        $city = trim((string) ($native['city'] ?? $data['city'] ?? ''));
        return [
            'name' => $name !== '' ? $name : $company,
            'complete' => ($name !== '' || $company !== '')
                && ($address !== '' || ($zip !== '' && $city !== '')),
        ];
    }

    private function nativeInvoiceExists(int $bookingId): bool
    {
        return Krone_Production::nativeConflict($bookingId);
    }

    private function validatedSettings(): array
    {
        $settings = $this->settings();
        if (!isset($settings['trigger'], $settings['start_date'], $settings['batch_limit'])
            || !Krone_Accounting_Rules::validDate((string) $settings['start_date'])
            || !in_array($settings['trigger'], ['checkout', 'checkin', 'booking_confirmation'], true)
            || (int) $settings['batch_limit'] < 1 || (int) $settings['batch_limit'] > 50) {
            throw new DomainException('Generatorregeln sind unvollständig oder ungültig.');
        }
        $allowed = [
            'statuses' => ['confirmed', 'standby', 'cancelled'],
            'payments' => ['unpaid', 'partial', 'paid'],
            'channels' => ['direct', 'manual', 'ota', 'synthetic_test'],
        ];
        foreach ($allowed as $key => $values) {
            if (!isset($settings[$key]) || !is_array($settings[$key]) || !$settings[$key]
                || array_diff($settings[$key], $values)) {
                throw new DomainException('Generator-Allowlist für Status, Zahlung oder Kanal ist ungültig oder leer.');
            }
        }
        if (!isset($settings['queue_handoff']) || !in_array($settings['queue_handoff'], ['disabled', Krone_Accounting_Profile::mode()==='production'?'invoice_queue':'local_test_queue'], true)) {
            throw new DomainException('Versandübergabe ist nicht gültig konfiguriert.');
        }
        if (!Krone_Payment_Review::active() && $settings['queue_handoff'] === 'local_test_queue'
            && (!is_email((string) ($settings['handoff_recipient'] ?? ''))
                || !preg_match('/@example\.test$/iD', (string) $settings['handoff_recipient']))) {
            throw new DomainException('Die Testwarteschlange benötigt eine gültige @example.test-Adresse.');
        }
        if (empty($settings['policy_approved']) || (int) ($settings['policy_approved_by'] ?? 0) <= 0
            || empty($settings['policy_approved_at'])) {
            throw new DomainException('Fachliche Freigabe durch einen angemeldeten Administrator fehlt.');
        }
        return $settings;
    }

    private function assertLocalOnly(): void
    {
        if (Krone_Accounting_Profile::mode()==='production' || Krone_Accounting_Profile::staging()) {
            Krone_Accounting_Profile::check('generator');
            return;
        }
        if (!function_exists('wp_get_environment_type') || wp_get_environment_type() !== 'local') {
            throw new DomainException('Der Rechnungsgenerator ist ausschließlich in der lokalen Entwicklungsumgebung verfügbar.');
        }
        if (!defined('KRONE_ACCOUNTING_ISOLATED_TEST') || KRONE_ACCOUNTING_ISOLATED_TEST !== true) {
            throw new DomainException('Das lokale Isolationskennzeichen fehlt.');
        }
    }

    private function checkedValues($values, array $allowed): array
    {
        if (!is_array($values)) return [];
        return array_values(array_unique(array_filter(array_map('sanitize_key', $values), static function (string $value) use ($allowed): bool {
            return in_array($value, $allowed, true);
        })));
    }

    private function renderChecks(string $name, array $labels, array $checked): void
    {
        foreach ($labels as $value => $label) {
            echo '<label style="display:inline-block;margin:0 12px 8px 0"><input type="checkbox" name="settings[' . esc_attr($name) . '][]" value="' . esc_attr($value) . '"' . checked(in_array($value, $checked, true), true, false) . '> ' . esc_html($label) . '</label>';
        }
    }
}
