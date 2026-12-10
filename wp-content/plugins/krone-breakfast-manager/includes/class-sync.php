<?php

defined('ABSPATH') || exit;

final class Krone_Breakfast_Sync
{
    private $adapter;

    public function __construct(Krone_Breakfast_Adapter $adapter)
    {
        $this->adapter = $adapter;
    }

    public function register()
    {
        add_filter('cron_schedules', [$this, 'cronSchedules']);
        add_action('krone_breakfast_sync', [$this, 'cronSync']);

        // VikBooking dispatches these booking-history and task events through WordPress actions.
        add_action('vikbooking_after_save_booking_history', [$this, 'bookingEvent'], 10, 1);
    }

    public function cronSchedules($schedules)
    {
        $schedules['krone_15_minutes'] = [
            'interval' => 15 * MINUTE_IN_SECONDS,
            'display' => __('Alle 15 Minuten', 'krone-breakfast'),
        ];
        $schedules['krone_30_minutes'] = [
            'interval' => 30 * MINUTE_IN_SECONDS,
            'display' => __('Alle 30 Minuten', 'krone-breakfast'),
        ];
        return $schedules;
    }

    public function bookingEvent($record)
    {
        if (!in_array($record->type ?? '', ['NC', 'NP', 'NO', 'AN', 'MW', 'MB', 'MC', 'AM', 'CC', 'CB', 'CW', 'AR', 'TC', 'AC', 'P0', 'PN'], true)) {
            return;
        }
        if (!empty($record->idorder) && class_exists('VBOMealplanManager')) {
            try {
                foreach ($this->adapter->getReservationRows(null, null, (int) $record->idorder) as $row) {
                    if (empty($row['idorderota'])) {
                        $this->adapter->getBreakfastDetails($row, [], true);
                    }
                }
            } catch (Throwable $error) {
                error_log('[Krone Breakfast] ' . $error->getMessage());
            }
        }
        $settings = $this->settings();
        if (empty($settings['auto_sync'])) {
            return;
        }
        $this->run(false);
    }

    public function cronSync()
    {
        $settings = $this->settings();
        if (empty($settings['auto_sync'])) {
            return;
        }
        $this->run(false);
    }

    public function settings()
    {
        $defaults = [
            'project_id' => 2,
            'task_time' => '07:00',
            'interval' => 'hourly',
            'horizon' => 14,
            'auto_sync' => 1,
            'auto_assignment' => 0,
            'notify_sms' => 0,
            'operator_ids' => [],
        ];
        $settings = array_merge($defaults, (array) get_option('krone_breakfast_settings', []));
        $settings['extra_ids'] = array_values(array_unique(array_filter(array_map('intval', (array) ($settings['extra_ids'] ?? [])))));
        return $settings;
    }

    public function reschedule()
    {
        wp_clear_scheduled_hook('krone_breakfast_sync');
        $settings = $this->settings();
        if (!empty($settings['auto_sync'])) {
            $allowed = ['krone_15_minutes', 'krone_30_minutes', 'hourly', 'twicedaily', 'daily'];
            $interval = in_array($settings['interval'], $allowed, true) ? $settings['interval'] : 'hourly';
            wp_schedule_event(time() + 300, $interval, 'krone_breakfast_sync');
        }
    }

    public function preview()
    {
        return $this->run(true);
    }

    public function run($preview = false)
    {
        $result = [
            'created' => 0,
            'updated' => 0,
            'unchanged' => 0,
            'deleted' => 0,
            'closed' => 0,
            'warnings' => [],
            'errors' => [],
            'items' => [],
            'preview' => (bool) $preview,
        ];

        if (!$this->adapter->vikBookingAvailable()) {
            $result['errors'][] = __('VikBooking ist deaktiviert oder die VikBooking-Klassen sind nicht verfügbar.', 'krone-breakfast');
            $this->storeLastSync($result);
            return $result;
        }
        if (!$this->adapter->taskManagerAvailable()) {
            $result['errors'][] = __('Der VikBooking-Aufgabenmanager ist nicht verfügbar.', 'krone-breakfast');
            $this->storeLastSync($result);
            return $result;
        }

        $settings = $this->settings();
        $project_id = (int) $settings['project_id'];
        $horizon = max(1, min(365, (int) $settings['horizon']));
        $auto_assignment = $this->adapter->isProjectAutoAssignmentEnabled($project_id);

        if (!$project_id) {
            $result['errors'][] = __('Das Frühstücksprojekt ist nicht konfiguriert.', 'krone-breakfast');
            $this->storeLastSync($result);
            return $result;
        }

        global $wpdb;
        $lock_key = 'krone_breakfast_' . sha1(DB_NAME . ':' . $wpdb->prefix . ':' . $project_id);
        if (!$preview) {
            $locked = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock_key));
            if ((string) $locked !== '1') {
                if ((string) $locked === '0') {
                    $result['warnings'][] = __('Eine andere Synchronisierung läuft gerade. Dieser Durchlauf wurde übersprungen.', 'krone-breakfast');
                } else {
                    $result['errors'][] = __('Die Synchronisierungssperre konnte nicht gesetzt werden.', 'krone-breakfast');
                }
                $this->storeLastSync($result);
                return $result;
            }
        }

        try {
            $projects = $this->adapter->getProjects();
            $project_exists = false;
            foreach ($projects as $project) {
                if ((int) $project['id'] === $project_id) {
                    $project_exists = true;
                    break;
                }
            }
            if (!$project_exists) {
                $result['errors'][] = __('Das Projekt „Frühstücksservice“ wurde nicht gefunden oder wurde gelöscht.', 'krone-breakfast');
                $this->storeLastSync($result);
                return $result;
            }

            $tz = wp_timezone();
            $today = new DateTimeImmutable('today', $tz);
            $end = $today->modify('+' . ($horizon - 1) . ' days')->setTime(23, 59, 59);

            $protected = [];
            $desired = $this->buildDesired($today->format('Y-m-d'), $end->format('Y-m-d'), $settings, $preview, $result, $protected);

            $mapping_table = $wpdb->prefix . 'krone_breakfast_tasks';

            foreach ($desired as $date => $data) {
                $title = 'Frühstück vorbereiten – ' . $this->formatDate($date);
                $notes = $this->buildNotes($date, $data);
                $hash = hash('sha256', $title . "\n" . $notes . "\n" . $date . ' ' . $settings['task_time']);

                $row = $wpdb->get_row($wpdb->prepare(
                    "SELECT * FROM {$mapping_table} WHERE project_id = %d AND breakfast_date = %s",
                    $project_id,
                    $date
                ), ARRAY_A);
                if (!empty($wpdb->last_error)) {
                    throw new RuntimeException(__('Aufgabenzuordnungen konnten nicht gelesen werden.', 'krone-breakfast'));
                }

                $task_id = $row ? (int) $row['task_id'] : 0;
                $task = $task_id ? $this->adapter->getTask($task_id) : null;
                if (!$task) {
                    $task_id = $this->findTaskByReference($project_id, $this->reference($date));
                    $task = $task_id ? $this->adapter->getTask($task_id) : null;
                }
                if ($task && isset($protected[$date])) {
                    $this->preserveUncertainTask($date, $result);
                    continue;
                }
                $needs_assignee = !$task;
                if ($task && $auto_assignment) {
                    $needs_assignee = $this->adapter->taskNeedsAssignee($task_id);
                }
                $assignee = null;
                if ($auto_assignment && $needs_assignee) {
                    $assignee = $this->resolveAssignee($project_id, $date, $settings['task_time'], $result);
                }

                if ($preview) {
                    if (!$task) {
                        $result['created']++;
                        $action = 'create';
                    } elseif ($row && $row['state_hash'] === $hash) {
                        if ($assignee) {
                            $result['updated']++;
                            $action = 'assign';
                        } else {
                            $result['unchanged']++;
                            $action = 'unchanged';
                        }
                    } else {
                        $result['updated']++;
                        $action = 'update';
                    }
                    $result['items'][] = [
                        'date' => $date,
                        'action' => $action,
                        'rooms' => $data['room_count'],
                        'guests' => $data['guest_count'],
                        'room_names' => $data['room_names'],
                        'assignee' => $assignee['name'] ?? '',
                    ];
                    continue;
                }

                if (!$task) {
                    try {
                        $assignees = $assignee ? [$assignee['id']] : [];
                        $task_id = $this->adapter->saveTask($project_id, $title, $notes, $date, $settings['task_time'], $this->reference($date), $assignees);
                        $result['created']++;
                        $this->upsertMapping($mapping_table, $date, $project_id, $task_id, $hash);
                        if ($assignee) {
                            $this->notifyAssignedOperator($assignee['id'], $date, $data, !empty($settings['notify_sms']), $result);
                        }
                        $result['items'][] = [
                            'date' => $date,
                            'action' => 'create',
                            'rooms' => $data['room_count'],
                            'guests' => $data['guest_count'],
                            'room_names' => $data['room_names'],
                            'assignee' => $assignee['name'] ?? '',
                        ];
                    } catch (Throwable $error) {
                        $result['errors'][] = $error->getMessage();
                        error_log('[Krone Breakfast] ' . $error->getMessage());
                    }
                } elseif ($row && $row['state_hash'] === $hash) {
                    $result['unchanged']++;
                    if ($assignee) {
                        if ($this->assignExistingTask($task_id, $assignee['id'], $date, $result) === 'assigned') {
                            $result['unchanged']--;
                            $result['updated']++;
                            $this->notifyAssignedOperator($assignee['id'], $date, $data, !empty($settings['notify_sms']), $result);
                            $result['items'][] = [
                                'date' => $date,
                                'action' => 'assign',
                                'rooms' => $data['room_count'],
                                'guests' => $data['guest_count'],
                                'room_names' => $data['room_names'],
                                'assignee' => $assignee['name'] ?? '',
                            ];
                        }
                    }
                } else {
                    $outcome = $this->adapter->updateTask($task_id, $title, $notes, $date, $settings['task_time']);
                    if ($outcome === 'closed') {
                        $result['closed']++;
                        $result['warnings'][] = sprintf(__('Abgeschlossene Aufgabe für %s wurde nicht überschrieben.', 'krone-breakfast'), $this->formatDate($date));
                    } elseif ($outcome === true) {
                        $result['updated']++;
                        $this->upsertMapping($mapping_table, $date, $project_id, $task_id, $hash);
                        if ($assignee) {
                            if ($this->assignExistingTask($task_id, $assignee['id'], $date, $result) === 'assigned') {
                                $this->notifyAssignedOperator($assignee['id'], $date, $data, !empty($settings['notify_sms']), $result);
                            }
                        }
                        $result['items'][] = [
                            'date' => $date,
                            'action' => 'update',
                            'rooms' => $data['room_count'],
                            'guests' => $data['guest_count'],
                            'room_names' => $data['room_names'],
                            'assignee' => $assignee['name'] ?? '',
                        ];
                    } else {
                        $result['errors'][] = sprintf(__('Aufgabe für %s konnte nicht aktualisiert werden.', 'krone-breakfast'), $this->formatDate($date));
                        error_log('[Krone Breakfast] Update failed for ' . $date);
                    }
                }
            }

            // Abgelaufene oder nicht mehr gebuchte Tage aus dem konfigurierten Horizont entfernen.
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$mapping_table} WHERE project_id = %d AND breakfast_date BETWEEN %s AND %s",
                $project_id,
                $today->format('Y-m-d'),
                $end->format('Y-m-d')
            ), ARRAY_A);
            if (!empty($wpdb->last_error)) {
                throw new RuntimeException(__('Aufgabenzuordnungen konnten nicht gelesen werden.', 'krone-breakfast'));
            }

            foreach ((array) $rows as $row) {
                $date = (string) $row['breakfast_date'];
                if (isset($desired[$date])) {
                    continue;
                }
                if (isset($protected[$date])) {
                    $this->preserveUncertainTask($date, $result);
                    continue;
                }
                $task_id = (int) $row['task_id'];
                if ($preview) {
                    $result['deleted']++;
                    $result['items'][] = ['date' => $date, 'action' => 'delete', 'rooms' => 0, 'guests' => 0, 'room_names' => []];
                    continue;
                }
                $outcome = $this->adapter->deleteTask($task_id);
                if ($outcome === 'closed') {
                    $result['closed']++;
                    $result['warnings'][] = sprintf(__('Abgeschlossene Aufgabe für %s wurde nicht gelöscht.', 'krone-breakfast'), $this->formatDate($date));
                } elseif ($outcome === true || $outcome === 'missing') {
                    $result['deleted']++;
                    $wpdb->delete($mapping_table, ['id' => (int) $row['id']], ['%d']);
                } else {
                    $result['errors'][] = sprintf(__('Aufgabe für %s konnte nicht entfernt werden.', 'krone-breakfast'), $this->formatDate($date));
                }
            }
        } catch (Throwable $error) {
            $result['errors'][] = $error->getMessage();
            error_log('[Krone Breakfast] Synchronization error: ' . $error->getMessage());
        } finally {
            if (!$preview) {
                $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock_key));
            }
        }

        $this->storeLastSync($result);
        return $result;
    }

    private function resolveAssignee($project_id, $date, $time, &$result)
    {
        try {
            $assignee = $this->adapter->getAvailableAssignee($project_id, $date, $time);
        } catch (Throwable $error) {
            $message = sprintf(
                __('Operator-Verfügbarkeit für %s konnte nicht geprüft werden: %s', 'krone-breakfast'),
                $this->formatDate($date),
                $error->getMessage()
            );
            $result['warnings'][] = $message;
            error_log('[Krone Breakfast] ' . $message);
            return null;
        }

        if (!$assignee) {
            $result['warnings'][] = sprintf(
                __('Für den %s ist kein Operator gemäß Arbeitstagen und verfügbarer Arbeitszeit verfügbar. Die Aufgabe bleibt unzugewiesen.', 'krone-breakfast'),
                $this->formatDate($date)
            );
            return null;
        }

        return $assignee;
    }

    private function assignExistingTask($task_id, $operator_id, $date, &$result)
    {
        try {
            $outcome = $this->adapter->assignTaskIfUnassigned($task_id, $operator_id);
            if ($outcome === 'failed') {
                $result['warnings'][] = sprintf(
                    __('Der Operator konnte der Frühstücksaufgabe für %s nicht zugewiesen werden.', 'krone-breakfast'),
                    $this->formatDate($date)
                );
            }

            return $outcome;
        } catch (Throwable $error) {
            $result['warnings'][] = sprintf(
                __('Operator-Zuweisung für %s fehlgeschlagen: %s', 'krone-breakfast'),
                $this->formatDate($date),
                $error->getMessage()
            );
            error_log('[Krone Breakfast] Operator assignment error: ' . $error->getMessage());
            return 'failed';
        }
    }

    private function notifyAssignedOperator($operator_id, $date, array $data, $notify_sms, &$result)
    {
        $rooms = implode(', ', $data['room_names']);
        $subject = sprintf(__('Frühstücksaufgabe am %s', 'krone-breakfast'), $this->formatDate($date));
        $message = sprintf(
            __('Frühstücksaufgabe am %1$s: %2$d Gäste, Zimmer: %3$s.', 'krone-breakfast'),
            $this->formatDate($date),
            (int) $data['guest_count'],
            $rooms !== '' ? $rooms : '–'
        );

        $delivery = $this->adapter->notifyOperator((int) $operator_id, $subject, $message, (bool) $notify_sms);
        foreach ($delivery['errors'] as $error) {
            $warning = sprintf(
                __('Benachrichtigung für die Frühstücksaufgabe am %1$s fehlgeschlagen: %2$s', 'krone-breakfast'),
                $this->formatDate($date),
                $error
            );
            $result['warnings'][] = $warning;
            error_log('[Krone Breakfast] ' . $warning);
        }
        if (!$delivery['sent']) {
            $warning = sprintf(
                __('Für den zugewiesenen Operator (ID %1$d) ist kein verwendbarer Benachrichtigungskanal hinterlegt.', 'krone-breakfast'),
                (int) $operator_id
            );
            $result['warnings'][] = $warning;
            error_log('[Krone Breakfast] ' . $warning);
        }
    }

    private function buildDesired($from_date, $to_date, array $settings, bool $preview, array &$result, array &$protected)
    {
        $rows = $this->adapter->getReservationRows($from_date, $to_date);
        $tz = wp_timezone();
        $desired = [];
        $horizon_from = new DateTimeImmutable($from_date, $tz);
        $horizon_to = new DateTimeImmutable($to_date, $tz);

        foreach ($rows as $row) {
            $details = $this->adapter->getBreakfastDetails($row, $settings['extra_ids'], !$preview);
            if ($details['error'] && !empty($row['idorderota'])) {
                $result['warnings'][] = sprintf(
                    __('OTA-Buchung %1$d, Zimmerreservierung %2$d: Verpflegung nicht eindeutig (%3$s).', 'krone-breakfast'),
                    $details['booking_id'], $details['room_reservation_id'], $details['error']
                );
            }
            $quantity = $details['quantity_per_day'];
            if (!$details['first_date'] || ($quantity <= 0 && $details['included'] !== null)) {
                continue;
            }
            $date = new DateTimeImmutable($details['first_date'], $tz);
            $range_end = new DateTimeImmutable($details['last_date'], $tz);

            while ($date <= $range_end) {
                if ($date >= $horizon_from && $date <= $horizon_to) {
                    $key = $date->format('Y-m-d');
                    if ($details['included'] === null && $quantity < (int) $row['adults']) {
                        $protected[$key] = true;
                    }
                    if ($quantity <= 0) {
                        $date = $date->modify('+1 day');
                        continue;
                    }
                    if (!isset($desired[$key])) {
                        $desired[$key] = ['guest_count' => 0, 'rooms' => [], 'room_names' => []];
                    }
                    $desired[$key]['guest_count'] += $quantity;
                    $room_key = (int) $row['order_room_id'];
                    if (!isset($desired[$key]['rooms'][$room_key])) {
                        $desired[$key]['rooms'][$room_key] = true;
                        $name = trim((string) ($row['room_name'] ?? ''));
                        $desired[$key]['room_names'][] = $name !== '' ? $name : ('Zimmer-ID ' . (int) $row['idroom']);
                    }
                }
                $date = $date->modify('+1 day');
            }
        }

        foreach ($desired as $date => &$data) {
            $data['room_count'] = count($data['rooms']);
            sort($data['room_names'], SORT_NATURAL | SORT_FLAG_CASE);
            unset($data['rooms']);
        }
        ksort($desired);
        return $desired;
    }

    private function preserveUncertainTask(string $date, array &$result): void
    {
        $result['unchanged']++;
        $result['warnings'][] = sprintf(
            __('Aufgabe für %s bleibt wegen unklarer Verpflegungsdaten erhalten.', 'krone-breakfast'),
            $this->formatDate($date)
        );
    }

    private function buildNotes($date, $data)
    {
        $room_lines = '';
        foreach ($data['room_names'] as $room_name) {
            $room_lines .= '<li>' . esc_html($room_name) . '</li>';
        }
        if ($room_lines === '') {
            $room_lines = '<li>–</li>';
        }

        return '<strong>Datum:</strong> ' . esc_html($this->formatDate($date)) . '<br>'
            . '<strong>Anzahl der belegten Zimmer mit Frühstück:</strong> ' . (int) $data['room_count'] . '<br>'
            . '<strong>Gesamtzahl der Frühstücksgäste:</strong> ' . (int) $data['guest_count'] . '<br>'
            . '<strong>Zimmer:</strong><ul>' . $room_lines . '</ul>'
            . '<strong>Letzte automatische Aktualisierung:</strong> ' . esc_html(wp_date('d.m.Y H:i:s'));
    }

    private function formatDate($date)
    {
        $dt = DateTimeImmutable::createFromFormat('Y-m-d', $date, wp_timezone());
        return $dt ? wp_date('d.m.Y', $dt->getTimestamp()) : $date;
    }

    private function reference($date)
    {
        return 'kb-' . str_replace('-', '', $date);
    }

    private function findTaskByReference($project_id, $reference)
    {
        if (!class_exists('VBOTaskModelTask')) {
            return 0;
        }
        $tasks = VBOTaskModelTask::getInstance()->getItems([
            'id_area' => ['value' => (int) $project_id],
            'reference' => ['value' => $reference],
        ], 0, 1);
        if ($tasks) {
            return (int) $tasks[0]->id;
        }
        return 0;
    }

    private function upsertMapping($table, $date, $project_id, $task_id, $hash)
    {
        global $wpdb;
        $wpdb->replace(
            $table,
            [
                'breakfast_date' => $date,
                'project_id' => (int) $project_id,
                'task_id' => (int) $task_id,
                'state_hash' => $hash,
                'last_synced' => current_time('mysql'),
            ],
            ['%s', '%d', '%d', '%s', '%s']
        );
    }

    private function storeLastSync($result)
    {
        update_option('krone_breakfast_last_sync', [
            'time' => current_time('mysql'),
            'created' => (int) $result['created'],
            'updated' => (int) $result['updated'],
            'unchanged' => (int) $result['unchanged'],
            'deleted' => (int) $result['deleted'],
            'closed' => (int) $result['closed'],
            'errors' => array_slice($result['errors'], 0, 20),
            'warnings' => array_slice($result['warnings'], 0, 20),
        ], false);
    }
}
