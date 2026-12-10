<?php

defined('ABSPATH') || exit;

require_once __DIR__ . '/class-breakfast-recognition.php';

final class Krone_Breakfast_Adapter
{
    private $extraRates;
    public function vikBookingAvailable()
    {
        return class_exists('VikBooking') && class_exists('VBOTaskModelTask') && class_exists('VBOTaskModelArea');
    }

    public function taskManagerAvailable()
    {
        return $this->vikBookingAvailable() && class_exists('VBOTaskManager') && class_exists('VBOFactory');
    }

    public function getProjects()
    {
        $projects = [];
        if (!$this->taskManagerAvailable()) {
            return $projects;
        }

        $records = VBOTaskModelArea::getInstance()->getItems();
        foreach ((array) $records as $record) {
            $record = (array) $record;
            if (($record['instanceof'] ?? '') === 'sprintboard') {
                $projects[] = [
                    'id' => (int) $record['id'],
                    'name' => (string) $record['name'],
                ];
            }
        }
        return $projects;
    }

    public function getExtras()
    {
        global $wpdb;
        $table = $wpdb->prefix . 'vikbooking_optionals';
        $rows = $wpdb->get_results("SELECT id, name, perperson FROM {$table} ORDER BY ordering ASC, name ASC", ARRAY_A);
        return array_map(static function ($row) {
            return ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'perperson' => (bool) $row['perperson']];
        }, $rows ?: []);
    }

    public function getOperators()
    {
        if (!class_exists('VikBooking') || !method_exists('VikBooking', 'getOperatorInstance')) {
            return [];
        }

        $instance = VikBooking::getOperatorInstance();
        if (!is_object($instance) || !method_exists($instance, 'getElements')) {
            return [];
        }

        $operators = $instance->getElements();
        if (!is_array($operators)) {
            return [];
        }

        return array_map(function ($operator) {
            return [
                'id' => (int) ($operator['id'] ?? 0),
                'name' => (string) ($operator['name'] ?? ''),
            ];
        }, $operators);
    }

    public function isProjectAutoAssignmentEnabled($project_id)
    {
        if (!class_exists('VBOTaskArea')) {
            return false;
        }
        try {
            $area = VBOTaskArea::getRecordInstance((int) $project_id);
            return !empty($area->loadSettings()['autoassignment']);
        } catch (Throwable $error) {
            error_log('[Krone Breakfast] Could not read automatic operator assignment setting: ' . $error->getMessage());
            return false;
        }
    }

    public function updateProjectSettings($project_id, $auto_assignment, array $operator_ids)
    {
        if (!class_exists('VBOTaskArea')) {
            return false;
        }

        try {
            $area = VBOTaskArea::getRecordInstance((int) $project_id);
            $settings = [
                'autoassignment' => $auto_assignment ? 1 : 0,
                'operators' => $this->normalizeOperatorIds($operator_ids),
            ];
            $current = $area->loadSettings();

            if (
                (int) ($current['autoassignment'] ?? 0) === $settings['autoassignment']
                && $this->normalizeOperatorIds((array) ($current['operators'] ?? [])) === $settings['operators']
            ) {
                return true;
            }

            $saved = $area->saveSettings($settings, true);
            if ($saved) {
                return true;
            }

            // WordPress reports zero affected rows as false when values are unchanged.
            $persisted = VBOTaskArea::getRecordInstance((int) $project_id)->loadSettings();
            $verified = (int) ($persisted['autoassignment'] ?? 0) === $settings['autoassignment']
                && $this->normalizeOperatorIds((array) ($persisted['operators'] ?? [])) === $settings['operators'];

            if (!$verified) {
                error_log('[Krone Breakfast] VikBooking project settings were not persisted for project ' . (int) $project_id . '.');
            }

            return $verified;
        } catch (Throwable $error) {
            error_log('[Krone Breakfast] Project settings update failed: ' . $error->getMessage());
            return false;
        }
    }

    private function normalizeOperatorIds(array $operator_ids)
    {
        return array_values(array_unique(array_filter(array_map('intval', $operator_ids))));
    }

    public function getAvailableAssignee($project_id, $date, $time)
    {
        if (!$this->taskManagerAvailable() || !class_exists('VBOTaskArea')) {
            throw new RuntimeException(__('Die VikBooking-Zuweisungsschnittstelle ist nicht verfügbar.', 'krone-breakfast'));
        }

        $area = VBOTaskArea::getRecordInstance((int) $project_id);
        $driver = VBOFactory::getTaskManager()->getDriverInstance('sprintboard', [$area]);
        if (!method_exists($driver, 'getAvailableOperator')) {
            throw new RuntimeException(__('VikBooking bietet für dieses Projekt keine Verfügbarkeitsprüfung für Operatoren an.', 'krone-breakfast'));
        }

        $due_date = DateTime::createFromFormat(
            '!Y-m-d H:i',
            $date . ' ' . $time,
            wp_timezone()
        );
        if (!$due_date) {
            throw new RuntimeException(__('Das Fälligkeitsdatum für die Operator-Zuweisung ist ungültig.', 'krone-breakfast'));
        }

        $operator = $driver->getAvailableOperator($due_date, (int) $project_id);
        if (!$operator || empty($operator['id'])) {
            return null;
        }

        return [
            'id' => (int) $operator['id'],
            'name' => trim((string) ($operator['first_name'] ?? '') . ' ' . (string) ($operator['last_name'] ?? '')),
        ];
    }

    public function assignTaskIfUnassigned($task_id, $operator_id)
    {
        if (!class_exists('VBOTaskTaskregistry') || !class_exists('VBOTaskModelTask')) {
            throw new RuntimeException(__('Die VikBooking-Aufgabenzuweisung ist nicht verfügbar.', 'krone-breakfast'));
        }

        $task = VBOTaskTaskregistry::getRecordInstance((int) $task_id);
        if (in_array($task->getStatus(), ['completed', 'cancelled', 'archived'], true) || $task->get('finishedon')) {
            return 'closed';
        }
        if ($task->getAssigneeIds()) {
            return 'already_assigned';
        }

        return VBOTaskModelTask::getInstance()->update([
            'id' => (int) $task_id,
            'assignees' => [(int) $operator_id],
        ]) ? 'assigned' : 'failed';
    }

    public function taskNeedsAssignee($task_id)
    {
        if (!class_exists('VBOTaskTaskregistry')) {
            throw new RuntimeException(__('Die VikBooking-Aufgabenzuweisung ist nicht verfügbar.', 'krone-breakfast'));
        }

        $task = VBOTaskTaskregistry::getRecordInstance((int) $task_id);
        return !in_array($task->getStatus(), ['completed', 'cancelled', 'archived'], true)
            && !$task->get('finishedon')
            && !$task->getAssigneeIds();
    }

    public function operatorNotificationChannels(array $operator, $notify_sms)
    {
        return [
            'email' => !empty($operator['email']) && is_email($operator['email']),
            'sms' => (bool) $notify_sms && !empty(trim((string) ($operator['phone'] ?? ''))),
        ];
    }

    public function notifyOperator($operator_id, $subject, $message, $notify_sms)
    {
        $result = ['sent' => false, 'errors' => []];
        if (!class_exists('VikBooking') || !method_exists('VikBooking', 'getOperatorInstance')) {
            return ['sent' => false, 'errors' => [__('Die VikBooking-Operator-Schnittstelle ist nicht verfügbar.', 'krone-breakfast')]];
        }

        try {
            $operator_instance = VikBooking::getOperatorInstance();
            if (!is_object($operator_instance) || !method_exists($operator_instance, 'getOne')) {
                return ['sent' => false, 'errors' => [__('VikBooking kann die Operator-Kontaktdaten nicht laden.', 'krone-breakfast')]];
            }
            $operator = $operator_instance->getOne((int) $operator_id);
        } catch (Throwable $error) {
            return ['sent' => false, 'errors' => [$error->getMessage()]];
        }

        if (!$operator) {
            return ['sent' => false, 'errors' => [__('Der zugewiesene Operator wurde in VikBooking nicht gefunden.', 'krone-breakfast')]];
        }

        $channels = $this->operatorNotificationChannels($operator, $notify_sms);
        $phone = trim((string) ($operator['phone'] ?? ''));
        if ($channels['sms']) {
            try {
                if ($this->sendOperatorSms($phone, $message)) {
                    $result['sent'] = true;
                } else {
                    $result['errors'][] = __('Der VikBooking-SMS-Anbieter hat den Versand nicht bestätigt.', 'krone-breakfast');
                }
            } catch (Throwable $error) {
                $result['errors'][] = sprintf(__('SMS konnte nicht gesendet werden: %s', 'krone-breakfast'), $error->getMessage());
            }
        }

        if ($channels['email']) {
            try {
                $sender = VikBooking::getSenderMail();
                $application = VikBooking::getVboApplication();
                $body = nl2br(esc_html($message));
                if ($application->sendMail($sender, $sender, $operator['email'], $sender, $subject, $body, true)) {
                    $result['sent'] = true;
                } else {
                    $result['errors'][] = __('Die VikBooking-Mailfunktion hat den E-Mail-Versand nicht bestätigt.', 'krone-breakfast');
                }
            } catch (Throwable $error) {
                $result['errors'][] = sprintf(__('E-Mail konnte nicht gesendet werden: %s', 'krone-breakfast'), $error->getMessage());
            }
        }

        return $result;
    }

    public function sendTestSmsToOperator($operator_id)
    {
        if (!class_exists('VikBooking') || !method_exists('VikBooking', 'getOperatorInstance')) {
            return ['sent' => false, 'errors' => [__('Die VikBooking-Operator-Schnittstelle ist nicht verfügbar.', 'krone-breakfast')]];
        }

        try {
            $operator_instance = VikBooking::getOperatorInstance();
            $operator = is_object($operator_instance) && method_exists($operator_instance, 'getOne')
                ? $operator_instance->getOne((int) $operator_id)
                : [];
            if (!$operator) {
                return ['sent' => false, 'errors' => [__('Der Operator wurde in VikBooking nicht gefunden.', 'krone-breakfast')]];
            }

            $phone = trim((string) ($operator['phone'] ?? ''));
            if ($phone === '') {
                return ['sent' => false, 'errors' => [__('Beim ausgewählten Operator ist keine Telefonnummer hinterlegt.', 'krone-breakfast')]];
            }

            $message = sprintf(
                __('Krone Frühstück: Test-SMS vom %s. Der SMS-Versand ist erreichbar.', 'krone-breakfast'),
                wp_date('d.m.Y H:i')
            );
            $this->sendOperatorSms($phone, $message);

            return ['sent' => true, 'errors' => []];
        } catch (Throwable $error) {
            error_log('[Krone Breakfast] Test SMS failed: ' . $error->getMessage());
            return ['sent' => false, 'errors' => [$error->getMessage()]];
        }
    }

    private function sendOperatorSms($phone, $message)
    {
        if (!method_exists('VikBooking', 'getSMSAPIClass') || !method_exists('VikBooking', 'getSMSParams')) {
            throw new RuntimeException(__('Die VikBooking-SMS-Schnittstelle ist nicht verfügbar.', 'krone-breakfast'));
        }
        if (!defined('VBO_ADMIN_PATH')) {
            throw new RuntimeException(__('Der VikBooking-SMS-Anbieterpfad ist nicht verfügbar.', 'krone-breakfast'));
        }

        $sms_api = basename((string) VikBooking::getSMSAPIClass());
        $sms_api_params = VikBooking::getSMSParams();
        $sms_api_path = VBO_ADMIN_PATH . DIRECTORY_SEPARATOR . 'smsapi' . DIRECTORY_SEPARATOR . $sms_api;
        if (!$sms_api || !is_file($sms_api_path) || !is_array($sms_api_params) || !$sms_api_params) {
            throw new RuntimeException(__('In VikBooking ist kein verwendbarer SMS-Anbieter samt Zugangsdaten konfiguriert.', 'krone-breakfast'));
        }

        if (!class_exists('VikSmsApi', false)) {
            require_once $sms_api_path;
        }
        if (!class_exists('VikSmsApi', false)) {
            throw new RuntimeException(__('Die VikBooking-SMS-Anbieterklasse konnte nicht geladen werden.', 'krone-breakfast'));
        }

        $sms = new VikSmsApi([], $sms_api_params);
        if (!method_exists($sms, 'sendMessage') || !method_exists($sms, 'validateResponse')) {
            throw new RuntimeException(__('Der konfigurierte VikBooking-SMS-Anbieter unterstützt keinen Nachrichtenversand.', 'krone-breakfast'));
        }

        $response = $sms->sendMessage($phone, $message);
        if (!$sms->validateResponse($response)) {
            $diagnostic = $this->getSmsProviderDiagnostic($sms, $response);
            throw new RuntimeException(
                __('VikBooking hat den SMS-Versand abgelehnt.', 'krone-breakfast')
                . ($diagnostic !== '' ? ' ' . $diagnostic : ' ' . __('Der Anbieter hat keine lesbaren Fehlerdetails geliefert.', 'krone-breakfast'))
            );
        }

        return true;
    }

    private function getSmsProviderDiagnostic($sms, $response)
    {
        $details = [];
        if (is_array($response)) {
            $status = $response['status'] ?? [];
            if (is_array($status) && !empty($status['http_code'])) {
                $details[] = 'HTTP ' . (int) $status['http_code'];
            }

            $response_body = $response['response'] ?? null;
            if (is_string($response_body)) {
                $decoded = json_decode($response_body, true);
                if (is_array($decoded)) {
                    $this->collectSmsErrorDetails($decoded, $details);
                }
            } elseif (is_array($response_body)) {
                $this->collectSmsErrorDetails($response_body, $details);
            }
        } elseif (is_object($response)) {
            $response_data = get_object_vars($response);
            if (!empty($response_data['httpCode'])) {
                $details[] = 'HTTP ' . preg_replace('/[^0-9]/', '', (string) $response_data['httpCode']);
            }
            if (isset($response_data['result']) && is_object($response_data['result'])) {
                $this->collectSmsErrorDetails(get_object_vars($response_data['result']), $details);
            }
        }

        if (!$details && is_object($sms) && method_exists($sms, 'getLog')) {
            $log = $sms->getLog();
            if (is_string($log)) {
                if (preg_match('/(?:httpCode|http_code)\s*[=:]\s*([0-9]{3})/i', $log, $match)) {
                    $details[] = 'HTTP ' . $match[1];
                }
            } elseif (is_array($log) && isset($log['status']['http_code'])) {
                $details[] = 'HTTP ' . (int) $log['status']['http_code'];
            }
        }

        return implode('; ', array_slice(array_unique($details), 0, 5));
    }

    private function collectSmsErrorDetails(array $response, array &$details)
    {
        $detail_keys = ['error', 'message', 'response_msg', 'response_code', 'http_code', 'httpCode', 'description'];
        foreach ($response as $key => $value) {
            if (in_array((string) $key, $detail_keys, true) && is_scalar($value) && (string) $value !== '') {
                $details[] = sanitize_text_field((string) $key . ': ' . (string) $value);
            } elseif (is_array($value)) {
                $this->collectSmsErrorDetails($value, $details);
            }
        }
    }

    public function getReservationRows($from_date, $to_date, $bookingId = 0)
    {
        global $wpdb;
        $orders = $wpdb->prefix . 'vikbooking_orders';
        $rooms = $wpdb->prefix . 'vikbooking_ordersrooms';
        $room_table = $wpdb->prefix . 'vikbooking_rooms';

        if ($bookingId) {
            $where = $wpdb->prepare("o.id = %d AND o.status IN ('confirmed', 'standby')", $bookingId);
        } else {
            $tz = wp_timezone();
            $from = new DateTimeImmutable($from_date . ' 00:00:00', $tz);
            $to = new DateTimeImmutable($to_date . ' 23:59:59', $tz);
            $where = $wpdb->prepare("o.status = 'confirmed' AND o.checkout >= %d AND o.checkin < %d",
                $from->getTimestamp(), $to->getTimestamp());
        }
        $sql = "SELECT o.id AS order_id, o.status, o.checkin, o.checkout, o.days, o.split_stay,
                    o.idorderota, o.channel, o.custdata, o.roomsnum, o.ota_type_data,
                    oroom.id AS order_room_id, oroom.idtar, oroom.meals, oroom.otarplan,
                    oroom.idroom, oroom.adults, oroom.children, oroom.optionals, oroom.roomindex,
                    r.name AS room_name
             FROM {$orders} o
             INNER JOIN {$rooms} oroom ON oroom.idorder = o.id
             LEFT JOIN {$room_table} r ON r.id = oroom.idroom
             WHERE o.closure = 0 AND {$where}
             ORDER BY o.checkin ASC, oroom.id ASC";

        $rows = $wpdb->get_results($sql, ARRAY_A);
        if ($rows === null || !empty($wpdb->last_error)) {
            throw new RuntimeException(__('Reservierungen konnten nicht gelesen werden. Der Aufgabenabgleich wurde abgebrochen.', 'krone-breakfast'));
        }
        $stay_dates = [];
        $room_positions = [];
        foreach ($rows as &$row) {
            if ($bookingId || empty($row['split_stay'])) {
                continue;
            }
            $order_id = (int) $row['order_id'];
            if (!isset($stay_dates[$order_id])) {
                $stay_dates[$order_id] = VikBooking::getAvailabilityInstance()->loadSplitStayBusyRecords($order_id);
            }
            $position = $room_positions[$order_id] ?? 0;
            $room_positions[$order_id] = $position + 1;
            $stay = $stay_dates[$order_id][$position] ?? [];
            if ((int) ($stay['idroom'] ?? 0) === (int) $row['idroom'] && !empty($stay['checkin']) && !empty($stay['checkout'])) {
                $row['checkin'] = $stay['checkin'];
                $row['checkout'] = $stay['checkout'];
            }
        }
        unset($row);
        return $rows;
    }

    public function getBreakfastDetails(array $row, array $extraIds = [], bool $remember = false): array
    {
        $extras = [];
        if ($extraIds && !empty($row['optionals'])) {
            $this->extraRates = $this->extraRates ?? array_column($this->getExtras(), 'perperson', 'id');
            foreach ($extraIds as $id) {
                $extras[(int) $id] = $this->extraRates[$id] ?? false;
            }
        }
        $recognition = new Krone_Breakfast_Recognition();
        $decision = null;
        if (empty($row['idorderota'])) {
            $decision = $recognition->directRateDecision($row);
        }
        if (!empty($row['order_id']) && !empty($decision['rate_plan_id'])) {
            // The same rate plan survives replacements of room and tariff rows during an amendment.
            $key = 'krone_breakfast_rate_' . (int) $row['order_id'] . '_' . $decision['rate_plan_id'];
            $saved = get_option($key, false);
            if (is_array($saved)) {
                $decision = $saved;
                $decision['source'] = 'direct_rate_snapshot';
            } else {
                if ($remember && $decision['included'] !== null && !add_option($key, $decision, '', false)) {
                    $saved = get_option($key, false);
                    if (is_array($saved)) {
                        $decision = $saved;
                        $decision['source'] = 'direct_rate_snapshot';
                    }
                }
            }
        }
        return $recognition->resolve($row, $extras, wp_timezone(), $decision);
    }

    public function getTask($task_id)
    {
        if (!$task_id || !class_exists('VBOTaskModelTask')) {
            return null;
        }
        return VBOTaskModelTask::getInstance()->getItem((int) $task_id);
    }

    public function saveTask($project_id, $title, $notes, $date, $time, $reference, array $assignees = [])
    {
        if (!$this->taskManagerAvailable()) {
            throw new RuntimeException(__('Der VikBooking-Aufgabenmanager ist nicht verfügbar.', 'krone-breakfast'));
        }

        $project = VBOTaskModelArea::getInstance()->getItem((int) $project_id);
        if (!$project) {
            throw new RuntimeException(__('Das ausgewählte VikBooking-Projekt wurde nicht gefunden.', 'krone-breakfast'));
        }

        $status = 'notstarted';
        if (class_exists('VBOTaskArea')) {
            $area = VBOTaskArea::getRecordInstance((int) $project_id);
            $statuses = $area->getStatuses();
            if (!in_array('notstarted', $statuses, true) && $area->getDefaultStatus()) {
                $status = $area->getDefaultStatus();
            }
        }

        $record = [
            'id_area' => (int) $project_id,
            'status_enum' => $status,
            'scheduler' => '',
            'title' => mb_substr($title, 0, 128),
            'notes' => $notes,
            'tags' => [],
            'dueon' => $date . ' ' . $time . ':00',
            'reference' => mb_substr($reference, 0, 32),
            'assignees' => array_values(array_filter(array_map('intval', $assignees))),
        ];

        $task_id = VBOTaskModelTask::getInstance()->save($record);
        if (!$task_id) {
            throw new RuntimeException(__('Die Frühstücksaufgabe konnte nicht erstellt werden.', 'krone-breakfast'));
        }
        return (int) $task_id;
    }

    public function updateTask($task_id, $title, $notes, $date, $time)
    {
        $task = $this->getTask($task_id);
        if (!$task) {
            return false;
        }

        $closed_statuses = ['completed', 'cancelled', 'archived'];
        if (in_array((string) ($task->status_enum ?? ''), $closed_statuses, true) || !empty($task->finishedon)) {
            return 'closed';
        }

        $updated = VBOTaskModelTask::getInstance()->update([
            'id' => (int) $task_id,
            'title' => mb_substr($title, 0, 128),
            'notes' => $notes,
            'dueon' => $date . ' ' . $time . ':00',
        ]);
        return $updated ? true : false;
    }

    public function deleteTask($task_id)
    {
        $task = $this->getTask($task_id);
        if (!$task) {
            return 'missing';
        }
        if (in_array((string) ($task->status_enum ?? ''), ['completed', 'cancelled', 'archived'], true) || !empty($task->finishedon)) {
            return 'closed';
        }
        return VBOTaskModelTask::getInstance()->delete((int) $task_id) ? true : false;
    }
}
