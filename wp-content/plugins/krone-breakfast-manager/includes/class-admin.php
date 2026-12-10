<?php

defined('ABSPATH') || exit;

final class Krone_Breakfast_Admin
{
    private $sync;
    private $adapter;

    public function __construct(Krone_Breakfast_Sync $sync, Krone_Breakfast_Adapter $adapter)
    {
        $this->sync = $sync;
        $this->adapter = $adapter;
    }

    public function register()
    {
        add_action('admin_menu', [$this, 'menu']);
        add_action('admin_post_krone_breakfast_save', [$this, 'saveSettings']);
        add_action('admin_post_krone_breakfast_sync', [$this, 'manualSync']);
        add_action('admin_post_krone_breakfast_preview', [$this, 'preview']);
        add_action('admin_post_krone_breakfast_test_sms', [$this, 'testSms']);
    }

    public function menu()
    {
        add_menu_page(
            __('Krone Frühstück', 'krone-breakfast'),
            __('Krone Frühstück', 'krone-breakfast'),
            'manage_options',
            'krone-breakfast',
            [$this, 'render'],
            'dashicons-food',
            58
        );
    }

    public function saveSettings()
    {
        if (!current_user_can('manage_options')) {
            wp_die(__('Keine Berechtigung.', 'krone-breakfast'), 403);
        }
        check_admin_referer('krone_breakfast_save');

        $project_id = absint($_POST['project_id'] ?? 0);
        $available_ids = array_column($this->adapter->getExtras(), 'id');
        $extra_ids = array_values(array_intersect($available_ids, array_map('absint', (array) ($_POST['extra_ids'] ?? []))));
        $task_time = sanitize_text_field(wp_unslash($_POST['task_time'] ?? '07:00'));
        if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $task_time)) {
            $task_time = '07:00';
        }

        $interval = sanitize_key(wp_unslash($_POST['interval'] ?? 'hourly'));
        $allowed = ['krone_15_minutes', 'krone_30_minutes', 'hourly', 'twicedaily', 'daily'];
        if (!in_array($interval, $allowed, true)) {
            $interval = 'hourly';
        }

        $operator_ids = [];
        if (!empty($_POST['operator_ids']) && is_array($_POST['operator_ids'])) {
            $operator_ids = array_values(array_unique(array_filter(array_map('absint', wp_unslash($_POST['operator_ids'])))));
        }

        $settings = [
            'project_id' => $project_id,
            'extra_ids' => $extra_ids,
            'task_time' => $task_time,
            'interval' => $interval,
            'horizon' => max(1, min(365, absint($_POST['horizon'] ?? 14))),
            'auto_sync' => !empty($_POST['auto_sync']) ? 1 : 0,
            'auto_assignment' => !empty($_POST['auto_assignment']) ? 1 : 0,
            'notify_sms' => !empty($_POST['notify_sms']) ? 1 : 0,
            'operator_ids' => $operator_ids,
        ];

        update_option('krone_breakfast_settings', $settings, false);
        $project_settings_saved = true;
        if ($project_id) {
            $project_settings_saved = $this->adapter->updateProjectSettings($project_id, !empty($settings['auto_assignment']), $operator_ids);
        }
        $this->sync->reschedule();
        $redirect_args = ['page' => 'krone-breakfast', 'updated' => '1'];
        if (!$project_settings_saved) {
            $redirect_args['project_settings_error'] = '1';
        }
        wp_safe_redirect(add_query_arg($redirect_args, admin_url('admin.php')));
        exit;
    }

    public function manualSync()
    {
        $this->handleAction('sync');
    }

    public function preview()
    {
        $this->handleAction('preview');
    }

    public function testSms()
    {
        if (!current_user_can('manage_options')) {
            wp_die(__('Keine Berechtigung.', 'krone-breakfast'), 403);
        }
        check_admin_referer('krone_breakfast_test_sms');

        $operator_id = absint($_POST['operator_id'] ?? 0);
        $result = $operator_id
            ? $this->adapter->sendTestSmsToOperator($operator_id)
            : ['sent' => false, 'errors' => [__('Bitte wählen Sie einen Operator aus.', 'krone-breakfast')]];
        set_transient('krone_breakfast_sms_test_result', $result, 10 * MINUTE_IN_SECONDS);
        wp_safe_redirect(add_query_arg(['page' => 'krone-breakfast', 'sms_test' => '1'], admin_url('admin.php')));
        exit;
    }

    private function handleAction($action)
    {
        if (!current_user_can('manage_options')) {
            wp_die(__('Keine Berechtigung.', 'krone-breakfast'), 403);
        }
        check_admin_referer('krone_breakfast_' . $action);

        $result = $action === 'preview' ? $this->sync->preview() : $this->sync->run(false);
        set_transient('krone_breakfast_admin_result', $result, 10 * MINUTE_IN_SECONDS);
        wp_safe_redirect(add_query_arg(['page' => 'krone-breakfast', 'ran' => $action], admin_url('admin.php')));
        exit;
    }

    public function render()
    {
        if (!current_user_can('manage_options')) {
            wp_die(__('Keine Berechtigung.', 'krone-breakfast'));
        }

        $settings = $this->sync->settings();
        $projects = $this->adapter->getProjects();
        $operators = $this->adapter->getOperators();
        if (!empty($settings['project_id'])) {
            $settings['auto_assignment'] = $this->adapter->isProjectAutoAssignmentEnabled((int) $settings['project_id']) ? 1 : 0;
        }
        $last = get_option('krone_breakfast_last_sync', []);
        $result = get_transient('krone_breakfast_admin_result');
        $sms_test_result = get_transient('krone_breakfast_sms_test_result');
        $overview = $this->overview();

        echo '<div class="wrap krone-breakfast"><h1>' . esc_html__('Krone Frühstück', 'krone-breakfast') . '</h1>';
        if (isset($_GET['updated'])) {
            echo '<div class="notice notice-success"><p>' . esc_html__('Einstellungen gespeichert.', 'krone-breakfast') . '</p></div>';
        }
        if (isset($_GET['project_settings_error'])) {
            echo '<div class="notice notice-error"><p>' . esc_html__('Die Operatoren oder die automatische Zuweisung konnten nicht im VikBooking-Projekt gespeichert werden. Bitte prüfen Sie, ob das Projekt noch vorhanden ist.', 'krone-breakfast') . '</p></div>';
        }

        echo '<div class="krone-card"><h2>' . esc_html__('Übersicht', 'krone-breakfast') . '</h2>';
        echo '<div class="krone-kpis">';
        echo '<div><span>' . esc_html__('Heute', 'krone-breakfast') . '</span><strong>' . (int) $overview['today']['guests'] . '</strong></div>';
        echo '<div><span>' . esc_html__('Morgen', 'krone-breakfast') . '</span><strong>' . (int) $overview['tomorrow']['guests'] . '</strong></div>';
        echo '<div><span>' . esc_html__('Sieben Tage gesamt', 'krone-breakfast') . '</span><strong>' . (int) $overview['seven_guest_total'] . '</strong></div>';
        echo '</div>';

        echo '<table class="widefat striped"><thead><tr><th>' . esc_html__('Datum', 'krone-breakfast') . '</th><th>' . esc_html__('Zimmer', 'krone-breakfast') . '</th><th>' . esc_html__('Zimmeranzahl', 'krone-breakfast') . '</th><th>' . esc_html__('Gäste', 'krone-breakfast') . '</th></tr></thead><tbody>';
        foreach ($overview['seven'] as $day) {
            echo '<tr><td>' . esc_html(wp_date('d.m.Y', $day['timestamp'])) . '</td><td>' . esc_html(implode(', ', $day['room_names'])) . '</td><td>' . (int) $day['room_count'] . '</td><td>' . (int) $day['guests'] . '</td></tr>';
        }
        echo '</tbody></table>';

        echo '<p><strong>' . esc_html__('Letzte Synchronisierung:', 'krone-breakfast') . '</strong> ';
        echo $last['time'] ? esc_html(wp_date('d.m.Y H:i:s', strtotime($last['time'] . ' ' . wp_timezone_string()))) : esc_html__('Noch nie', 'krone-breakfast');
        echo '</p></div>';

        echo '<div class="krone-card"><h2>' . esc_html__('SMS-Versand testen', 'krone-breakfast') . '</h2>';
        echo '<p>' . esc_html__('Sendet eine echte Test-SMS an die Mobilnummer des ausgewählten VikBooking-Operators. Der Versand nutzt den in VikBooking konfigurierten SMS-Anbieter.', 'krone-breakfast') . '</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('krone_breakfast_test_sms');
        echo '<input type="hidden" name="action" value="krone_breakfast_test_sms">';
        echo '<select name="operator_id"><option value="0">– ' . esc_html__('Operator auswählen', 'krone-breakfast') . ' –</option>';
        foreach ($operators as $operator) {
            echo '<option value="' . (int) $operator['id'] . '">' . esc_html($operator['name']) . ' (ID ' . (int) $operator['id'] . ')</option>';
        }
        echo '</select> <button class="button" type="submit">' . esc_html__('Test-SMS senden', 'krone-breakfast') . '</button></form>';
        if (is_array($sms_test_result)) {
            echo '<p><strong>' . ($sms_test_result['sent'] ? esc_html__('Der SMS-Anbieter hat den Versand akzeptiert.', 'krone-breakfast') : esc_html__('Test-SMS fehlgeschlagen.', 'krone-breakfast')) . '</strong></p>';
            foreach ((array) ($sms_test_result['errors'] ?? []) as $error) {
                echo '<p>' . esc_html($error) . '</p>';
            }
            delete_transient('krone_breakfast_sms_test_result');
        }
        echo '</div>';

        echo '<div class="krone-card"><h2>' . esc_html__('Einstellungen', 'krone-breakfast') . '</h2>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('krone_breakfast_save');
        echo '<input type="hidden" name="action" value="krone_breakfast_save">';
        echo '<table class="form-table"><tr><th><label for="project_id">' . esc_html__('VikBooking-Projekt', 'krone-breakfast') . '</label></th><td><select id="project_id" name="project_id"><option value="0">– ' . esc_html__('Auswählen', 'krone-breakfast') . ' –</option>';
        foreach ($projects as $project) {
            echo '<option value="' . (int) $project['id'] . '" ' . selected((int) $settings['project_id'], (int) $project['id'], false) . '>' . esc_html($project['name']) . ' (ID ' . (int) $project['id'] . ')</option>';
        }
        echo '</select></td></tr>';
        echo '<tr><th scope="row">' . esc_html__('Frühstück-Zusatzleistung', 'krone-breakfast') . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html__('Frühstück-Zusatzleistung', 'krone-breakfast') . '</legend>';
        foreach ($this->adapter->getExtras() as $extra) {
            $id = (int) $extra['id'];
            echo '<label><input type="checkbox" name="extra_ids[]" value="' . $id . '"' . checked(in_array($id, $settings['extra_ids'], true), true, false) . '> ' . esc_html($extra['name']) . ' (ID ' . $id . ')</label><br>';
        }
        echo '</fieldset></td></tr>';
        echo '<tr><th><label for="task_time">' . esc_html__('Uhrzeit der Aufgabe', 'krone-breakfast') . '</label></th><td><input id="task_time" type="time" name="task_time" value="' . esc_attr($settings['task_time']) . '"></td></tr>';
        echo '<tr><th><label for="interval">' . esc_html__('Synchronisierungsintervall', 'krone-breakfast') . '</label></th><td><select id="interval" name="interval">';
        $intervals = [
            'krone_15_minutes' => __('Alle 15 Minuten', 'krone-breakfast'),
            'krone_30_minutes' => __('Alle 30 Minuten', 'krone-breakfast'),
            'hourly' => __('Stündlich', 'krone-breakfast'),
            'twicedaily' => __('Zweimal täglich', 'krone-breakfast'),
            'daily' => __('Täglich', 'krone-breakfast'),
        ];
        foreach ($intervals as $key => $label) {
            echo '<option value="' . esc_attr($key) . '" ' . selected($settings['interval'], $key, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select></td></tr>';
        echo '<tr><th><label for="horizon">' . esc_html__('Planungshorizont in Tagen', 'krone-breakfast') . '</label></th><td><input id="horizon" type="number" min="1" max="365" name="horizon" value="' . (int) $settings['horizon'] . '"></td></tr>';
        echo '<tr><th>' . esc_html__('Automatische Planung', 'krone-breakfast') . '</th><td><label><input type="checkbox" name="auto_sync" value="1" ' . checked(!empty($settings['auto_sync']), true, false) . '> ' . esc_html__('Aktiviert', 'krone-breakfast') . '</label><p class="description">' . esc_html__('Wenn aktiviert, werden für Änderungen und Stornierungen automatisch die Frühstücksaufgaben aktualisiert oder entfernt.', 'krone-breakfast') . '</p></td></tr>';
        echo '<tr><th>' . esc_html__('Automatische Zuweisung', 'krone-breakfast') . '</th><td><label><input type="checkbox" name="auto_assignment" value="1" ' . checked(!empty($settings['auto_assignment']), true, false) . '> ' . esc_html__('Aktiviert', 'krone-breakfast') . '</label><p class="description">' . esc_html__('Weist neue Frühstücksaufgaben einem für den Aufgabentag verfügbaren Operator zu. Verfügbarkeit und Arbeitstage werden anhand der VikBooking-Operatoreneinstellungen geprüft.', 'krone-breakfast') . '</p></td></tr>';
        echo '<tr><th>' . esc_html__('SMS-Benachrichtigung', 'krone-breakfast') . '</th><td><label><input type="checkbox" name="notify_sms" value="1" ' . checked(!empty($settings['notify_sms']), true, false) . '> ' . esc_html__('SMS an automatisch zugewiesene Operatoren senden', 'krone-breakfast') . '</label><p class="description">' . esc_html__('Verwendet den in VikBooking konfigurierten SMS-Anbieter. Wenn SMS aktiviert ist und beide Kontaktdaten vorliegen, werden E-Mail und SMS gesendet; fehlt eine Kontaktmöglichkeit, wird nur der verfügbare Kanal verwendet.', 'krone-breakfast') . '</p></td></tr>';
        echo '<tr><th>' . esc_html__('Operatoren', 'krone-breakfast') . '</th><td>';
        if ($operators) {
            $selected_operator_ids = array_map('intval', (array) ($settings['operator_ids'] ?? []));
            foreach ($operators as $operator) {
                echo '<label style="display:block;margin:4px 0"><input type="checkbox" name="operator_ids[]" value="' . (int) $operator['id'] . '" ' . checked(in_array((int) $operator['id'], $selected_operator_ids, true), true, false) . '> ' . esc_html($operator['name']) . ' (ID ' . (int) $operator['id'] . ')</label>';
            }
        } else {
            echo '<p class="description">' . esc_html__('Keine VikBooking-Operatoren verfügbar oder VikBooking wurde noch nicht vollständig geladen.', 'krone-breakfast') . '</p>';
        }
        echo '</td></tr>';
        echo '</table><p><button class="button button-primary" type="submit">' . esc_html__('Einstellungen speichern', 'krone-breakfast') . '</button></p></form></div>';

        echo '<div class="krone-card"><h2>' . esc_html__('Manuelle Synchronisierung und Vorschau', 'krone-breakfast') . '</h2>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline-block;margin-right:8px">';
        wp_nonce_field('krone_breakfast_sync');
        echo '<input type="hidden" name="action" value="krone_breakfast_sync"><button class="button button-primary" type="submit">' . esc_html__('Jetzt synchronisieren', 'krone-breakfast') . '</button></form>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline-block">';
        wp_nonce_field('krone_breakfast_preview');
        echo '<input type="hidden" name="action" value="krone_breakfast_preview"><button class="button" type="submit">' . esc_html__('Vorschau testen', 'krone-breakfast') . '</button></form>';

        if (is_array($result)) {
            $result_heading = isset($_GET['ran']) && $_GET['ran'] === 'preview' ? __('Vorschau', 'krone-breakfast') : __('Synchronisierungsergebnis', 'krone-breakfast');
            echo '<h3>' . esc_html($result_heading) . '</h3>';
            echo '<ul><li>' . esc_html__('Neu erstellt', 'krone-breakfast') . ': ' . (int) $result['created'] . '</li><li>' . esc_html__('Aktualisiert', 'krone-breakfast') . ': ' . (int) $result['updated'] . '</li><li>' . esc_html__('Unverändert', 'krone-breakfast') . ': ' . (int) $result['unchanged'] . '</li><li>' . esc_html__('Abgeschlossen geschützt', 'krone-breakfast') . ': ' . (int) $result['closed'] . '</li><li>' . esc_html__('Entfernt', 'krone-breakfast') . ': ' . (int) $result['deleted'] . '</li></ul>';
            foreach (array_merge($result['warnings'], $result['errors']) as $message) {
                echo '<p><strong>' . esc_html($message) . '</strong></p>';
            }
            if (!empty($result['items'])) {
                echo '<table class="widefat striped"><thead><tr><th>Datum</th><th>Aktion</th><th>Zimmer</th><th>Gäste</th><th>Zimmernamen</th><th>Operator</th></tr></thead><tbody>';
                foreach ($result['items'] as $item) {
                    echo '<tr><td>' . esc_html($item['date']) . '</td><td>' . esc_html($item['action']) . '</td><td>' . (int) $item['rooms'] . '</td><td>' . (int) $item['guests'] . '</td><td>' . esc_html(implode(', ', $item['room_names'])) . '</td><td>' . esc_html($item['assignee'] ?? '') . '</td></tr>';
                }
                echo '</tbody></table>';
            }
        }
        echo '</div></div>';

        echo '<style>.krone-card{background:#fff;border:1px solid #ccd0d4;padding:18px;margin:18px 0}.krone-kpis{display:flex;gap:12px;margin-bottom:15px}.krone-kpis div{background:#f6f7f7;border:1px solid #ddd;padding:12px 18px;min-width:140px}.krone-kpis span{display:block}.krone-kpis strong{font-size:28px}</style>';
    }

    private function overview()
    {
        $settings = $this->sync->settings();
        $tz = wp_timezone();
        $today = new DateTimeImmutable('today', $tz);
        $seven = [];
        $seven_guest_total = 0;

        $rows = $this->adapter->getReservationRows($today->format('Y-m-d'), $today->modify('+6 days')->format('Y-m-d'));
        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $dt = $today->modify('+'.$i.' days');
            $days[$dt->format('Y-m-d')] = ['timestamp' => $dt->getTimestamp(), 'rooms' => [], 'room_names' => [], 'room_count' => 0, 'guests' => 0];
        }

        foreach ($rows as $row) {
            $details = $this->adapter->getBreakfastDetails($row, $settings['extra_ids']);
            $quantity = $details['quantity_per_day'];
            if ($quantity <= 0 || !$details['first_date']) {
                continue;
            }
            $first = new DateTimeImmutable($details['first_date'], $tz);
            $last = new DateTimeImmutable($details['last_date'], $tz);
            for ($date = $first; $date <= $last; $date = $date->modify('+1 day')) {
                $key = $date->format('Y-m-d');
                if (!isset($days[$key])) {
                    continue;
                }
                $days[$key]['guests'] += $quantity;
                $room_key = (int) $row['order_room_id'];
                if (!isset($days[$key]['rooms'][$room_key])) {
                    $days[$key]['rooms'][$room_key] = true;
                    $name = trim((string) ($row['room_name'] ?? ''));
                    $days[$key]['room_names'][] = $name !== '' ? $name : ('Zimmer-ID ' . (int) $row['idroom']);
                }
            }
        }

        foreach ($days as &$day) {
            $day['room_count'] = count($day['rooms']);
            unset($day['rooms']);
            sort($day['room_names'], SORT_NATURAL | SORT_FLAG_CASE);
            $seven[] = $day;
            $seven_guest_total += $day['guests'];
        }

        $keys = array_keys($days);
        return [
            'today' => ['guests' => $days[$keys[0]]['guests']],
            'tomorrow' => ['guests' => $days[$keys[1]]['guests']],
            'seven' => $seven,
            'seven_guest_total' => $seven_guest_total,
        ];
    }
}
