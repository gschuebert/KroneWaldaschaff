<?php

declare(strict_types=1);

require_once __DIR__ . '/class-accounting-profile.php';
require_once __DIR__ . '/class-production.php';

final class Krone_Invoice_Store
{
    public function ensureTables(): void
    {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $documents = $wpdb->prefix . 'krone_invoice_documents';
        $positions = $wpdb->prefix . 'krone_invoice_positions';
        $taxes = $wpdb->prefix . 'krone_invoice_tax_groups';
        $integrity = $wpdb->prefix . 'krone_invoice_integrity_events';
        $counter = $wpdb->prefix . 'krone_invoice_number_counter';
        $audit = $wpdb->prefix . 'krone_invoice_audit';
        $mailJobs = $wpdb->prefix . 'krone_invoice_mail_jobs';
        $mailAttempts = $wpdb->prefix . 'krone_invoice_mail_attempts';
        $generatorRuns = $wpdb->prefix . 'krone_invoice_generator_runs';
        $cronState = $wpdb->prefix . 'krone_invoice_cron_state';

        dbDelta("CREATE TABLE {$wpdb->prefix}krone_invoice_correction_cases (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            booking_id bigint(20) unsigned NOT NULL,
            original_id bigint(20) unsigned NOT NULL,
            cancellation_id bigint(20) unsigned NOT NULL,
            replacement_id bigint(20) unsigned DEFAULT NULL,
            preview_hash char(64) NOT NULL,
            state varchar(16) NOT NULL,
            snapshot longtext NOT NULL,
            approved_by bigint(20) unsigned NOT NULL,
            approved_at datetime NOT NULL,
            completed_at datetime DEFAULT NULL,
            last_error text DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY booking_id (booking_id),
            UNIQUE KEY original_id (original_id),
            UNIQUE KEY cancellation_id (cancellation_id),
            UNIQUE KEY replacement_id (replacement_id)
        ) {$charset};");

        foreach (['krone_invoice_test_payments','krone_invoice_payments'] as $register) {
            dbDelta("CREATE TABLE {$wpdb->prefix}{$register} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                reference varchar(80) NOT NULL,
                booking_id bigint(20) unsigned NOT NULL,
                original_id bigint(20) unsigned NOT NULL,
                amount_cents bigint(20) unsigned NOT NULL,
                currency char(3) NOT NULL,
                paid_on date NOT NULL,
                source varchar(32) NOT NULL,
                status varchar(16) NOT NULL,
                confirmed_by bigint(20) unsigned NOT NULL,
                confirmed_at datetime NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY reference (reference),
                KEY booking_id (booking_id)
            ) {$charset};");
        }

        dbDelta("CREATE TABLE {$wpdb->prefix}krone_invoice_refunds (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            booking_id bigint(20) unsigned NOT NULL,
            payment_id bigint(20) unsigned NOT NULL,
            reference varchar(80) NOT NULL,
            amount_cents bigint(20) unsigned NOT NULL,
            currency char(3) NOT NULL,
            source varchar(24) NOT NULL,
            status varchar(16) NOT NULL,
            occurred_at datetime NOT NULL,
            checked_by bigint(20) unsigned NOT NULL,
            checked_at datetime NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY reference (reference),
            KEY booking_id (booking_id,payment_id)
        ) {$charset};");

        dbDelta("CREATE TABLE {$wpdb->prefix}krone_invoice_payment_allocations (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            booking_id bigint(20) unsigned NOT NULL,
            payment_id bigint(20) unsigned NOT NULL,
            target_id bigint(20) unsigned NOT NULL DEFAULT 0,
            rate int(10) unsigned NOT NULL,
            amount_cents bigint(20) unsigned NOT NULL,
            created_by bigint(20) unsigned NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY (id),
            KEY booking_id (booking_id,id),
            KEY payment_id (payment_id,target_id,rate,id)
        ) {$charset};");

        dbDelta("CREATE TABLE {$documents} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            booking_id bigint(20) unsigned NOT NULL,
            booking_revision varchar(64) NOT NULL,
            document_type varchar(16) NOT NULL,
            status varchar(32) NOT NULL,
            invoice_number varchar(64) NOT NULL,
            invoice_number_prefix varchar(32) NOT NULL,
            invoice_number_value bigint(20) unsigned NOT NULL,
            issue_date date NOT NULL,
            service_from date NOT NULL,
            service_to date NOT NULL,
            currency char(3) NOT NULL,
            rule_version varchar(40) NOT NULL,
            rule_valid_from date NOT NULL,
            original_gross_cents bigint(20) NOT NULL,
            net_cents bigint(20) NOT NULL,
            tax_cents bigint(20) NOT NULL,
            booking_gross_cents bigint(20) unsigned NOT NULL,
            customer_snapshot longtext NOT NULL,
            draft_snapshot longtext NOT NULL,
            positions_snapshot longtext NOT NULL,
            tax_snapshot longtext NOT NULL,
            pdf_relative_path varchar(255) DEFAULT NULL,
            pdf_sha256 char(64) DEFAULT NULL,
            pdf_bytes bigint(20) unsigned DEFAULT NULL,
            pdf_generated_at datetime DEFAULT NULL,
            original_document_id bigint(20) unsigned DEFAULT NULL,
            failure_code varchar(64) DEFAULT NULL,
            failure_message text DEFAULT NULL,
            attempt_count int(10) unsigned NOT NULL DEFAULT 0,
            created_by bigint(20) unsigned NOT NULL,
            created_at datetime NOT NULL,
            finalized_at datetime DEFAULT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY invoice_number (invoice_number),
            UNIQUE KEY number_prefix_value (invoice_number_prefix,invoice_number_value),
            KEY booking_status (booking_id,status),
            KEY status_created (status,created_at),
            KEY original_document (original_document_id)
        ) {$charset};");

        $relations = $wpdb->prefix . 'krone_invoice_relations';
        dbDelta("CREATE TABLE {$relations} (
            source_document_id bigint(20) unsigned NOT NULL,
            target_document_id bigint(20) unsigned NOT NULL,
            relation_type varchar(32) NOT NULL,
            created_by bigint(20) unsigned NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY (source_document_id,target_document_id,relation_type),
            KEY target_document (target_document_id)
        ) {$charset};");

        dbDelta("CREATE TABLE {$positions} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            document_id bigint(20) unsigned NOT NULL,
            position_index smallint(5) unsigned NOT NULL,
            room_id varchar(64) DEFAULT NULL,
            kind varchar(32) NOT NULL,
            name varchar(255) NOT NULL,
            gross_cents bigint(20) NOT NULL,
            net_cents bigint(20) NOT NULL,
            tax_cents bigint(20) NOT NULL,
            tax_rate_basis_points int(10) unsigned NOT NULL,
            tax_id int(10) unsigned DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY document_position (document_id,position_index),
            KEY document_id (document_id)
        ) {$charset};");

        dbDelta("CREATE TABLE {$taxes} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            document_id bigint(20) unsigned NOT NULL,
            tax_rate_basis_points int(10) unsigned NOT NULL,
            net_cents bigint(20) NOT NULL,
            tax_cents bigint(20) NOT NULL,
            gross_cents bigint(20) NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY document_rate (document_id,tax_rate_basis_points),
            KEY document_id (document_id)
        ) {$charset};");

        dbDelta("CREATE TABLE {$integrity} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            document_id bigint(20) unsigned NOT NULL,
            event_type varchar(32) NOT NULL,
            checked_at datetime NOT NULL,
            stored_sha256 char(64) DEFAULT NULL,
            calculated_sha256 char(64) DEFAULT NULL,
            stored_bytes bigint(20) unsigned DEFAULT NULL,
            calculated_bytes bigint(20) unsigned DEFAULT NULL,
            result varchar(16) NOT NULL,
            details text DEFAULT NULL,
            checked_by bigint(20) unsigned NOT NULL,
            PRIMARY KEY (id),
            KEY document_checked (document_id,checked_at)
        ) {$charset};");

        dbDelta("CREATE TABLE {$counter} (
            invoice_prefix varchar(32) NOT NULL,
            last_value bigint(20) unsigned NOT NULL DEFAULT 0,
            updated_at datetime NOT NULL,
            PRIMARY KEY (invoice_prefix)
        ) {$charset};");

        dbDelta("CREATE TABLE {$audit} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            document_id bigint(20) unsigned DEFAULT NULL,
            booking_id bigint(20) unsigned DEFAULT NULL,
            event_type varchar(32) NOT NULL,
            event_message text DEFAULT NULL,
            actor_id bigint(20) unsigned NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY (id),
            KEY document_event (document_id,event_type),
            KEY booking_event (booking_id,event_type)
        ) {$charset};");

        dbDelta("CREATE TABLE {$mailJobs} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            document_id bigint(20) unsigned NOT NULL,
            purpose varchar(32) NOT NULL,
            idempotency_key char(64) NOT NULL,
            status varchar(32) NOT NULL,
            recipient_email varchar(254) NOT NULL,
            recipient_source varchar(32) NOT NULL,
            language char(2) NOT NULL,
            subject varchar(255) NOT NULL DEFAULT '',
            message_hash char(64) DEFAULT NULL,
            message_snapshot longtext DEFAULT NULL,
            created_by bigint(20) unsigned NOT NULL,
            attempt_count int(10) unsigned NOT NULL DEFAULT 0,
            lease_token char(36) DEFAULT NULL,
            lease_expires_at datetime DEFAULT NULL,
            last_error_code varchar(64) DEFAULT NULL,
            last_error_message text DEFAULT NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY request_identity (document_id,purpose,idempotency_key),
            KEY document_status (document_id,status),
            KEY status_lease (status,lease_expires_at)
        ) {$charset};");

        dbDelta("CREATE TABLE {$mailAttempts} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            job_id bigint(20) unsigned NOT NULL,
            attempt_number int(10) unsigned NOT NULL,
            status varchar(32) NOT NULL,
            lease_token char(36) NOT NULL,
            recipient_email varchar(254) NOT NULL,
            attachment_relative_path varchar(255) DEFAULT NULL,
            attachment_sha256 char(64) DEFAULT NULL,
            attachment_bytes bigint(20) unsigned DEFAULT NULL,
            language char(2) NOT NULL,
            subject varchar(255) NOT NULL DEFAULT '',
            message_hash char(64) DEFAULT NULL,
            mailer_message_id varchar(255) DEFAULT NULL,
            transport_response varchar(255) DEFAULT NULL,
            error_code varchar(64) DEFAULT NULL,
            error_message text DEFAULT NULL,
            started_at datetime NOT NULL,
            finished_at datetime DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY job_attempt (job_id,attempt_number),
            KEY job_started (job_id,started_at),
            KEY status_started (status,started_at)
        ) {$charset};");

        dbDelta("CREATE TABLE {$generatorRuns} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            mode varchar(32) NOT NULL,
            trigger_name varchar(32) NOT NULL,
            start_date date NOT NULL,
            cursor_id bigint(20) unsigned NOT NULL DEFAULT 0,
            config_json longtext NOT NULL,
            candidate_count int(10) unsigned NOT NULL DEFAULT 0,
            status varchar(32) NOT NULL,
            counts_json longtext DEFAULT NULL,
            results_json longtext DEFAULT NULL,
            created_by bigint(20) unsigned NOT NULL,
            started_at datetime NOT NULL,
            finished_at datetime DEFAULT NULL,
            PRIMARY KEY (id),
            KEY status_started (status,started_at),
            KEY mode_started (mode,started_at)
        ) {$charset};");

        dbDelta("CREATE TABLE {$cronState} (
            cron_id bigint(20) unsigned NOT NULL,
            job_type varchar(32) NOT NULL,
            config_hash char(64) NOT NULL,
            cursor_id bigint(20) unsigned NOT NULL DEFAULT 0,
            updated_at datetime NOT NULL,
            PRIMARY KEY (cron_id,job_type),
            KEY updated_at (updated_at)
        ) {$charset};");
        if (!$wpdb->last_error && defined('KRONE_ACCOUNTING_VERSION')) update_option('krone_invoice_schema',KRONE_ACCOUNTING_VERSION,false);
    }

    public function byId(int $id): ?array
    {
        global $wpdb;
        $table = $wpdb->prefix . 'krone_invoice_documents';
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id), ARRAY_A);
        return $row ?: null;
    }

    public function findIssuedByBooking(int $bookingId): ?array
    {
        global $wpdb;
        $table = $wpdb->prefix . 'krone_invoice_documents';
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE booking_id = %d AND document_type = 'invoice' AND status = 'issued' ORDER BY id DESC LIMIT 1", $bookingId), ARRAY_A);
        return $row ?: null;
    }

    public function findByBooking(int $bookingId): ?array
    {
        global $wpdb;
        $table = $wpdb->prefix . 'krone_invoice_documents';
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE booking_id = %d AND document_type = 'invoice' ORDER BY id DESC LIMIT 1", $bookingId), ARRAY_A);
        return $row ?: null;
    }

    public function insertDocument(array $document): int
    {
        $type = $document['document_type'] ?? '';
        $actions = [
            'invoice' => empty($document['original_document_id']) ? 'invoice' : 'correction',
            'cancellation' => 'correction', 'deposit' => 'deposit', 'final' => 'final',
            // Legacy archive fixture (3b.5), never an issuable correction type.
            'correction' => 'archive_fixture',
        ];
        if (!isset($actions[$type])) throw new DomainException('Unbekannte Belegart.');
        Krone_Accounting_Profile::check($actions[$type]);
        if (Krone_Accounting_Profile::mode()==='local'
            && (strpos($document['invoice_number'] ?? '', 'TST-')!==0 || strpos($document['invoice_number_prefix'] ?? '', 'TST-')!==0)) {
            throw new DomainException('Lokaler Beleg benötigt einen TST-Nummernkreis.');
        }
        if (Krone_Accounting_Profile::mode()==='production' && !Krone_Accounting_Profile::sandboxDocument($document) && (strpos($document['invoice_number'] ?? '', 'TST')===0
            || (json_decode($document['draft_snapshot'] ?? '{}',true)['issuance_mode'] ?? '')!=='production')) {
            throw new DomainException('Testdaten im Produktivpfad gesperrt.');
        }
        global $wpdb;
        $table = $wpdb->prefix . 'krone_invoice_documents';
        $ok = $wpdb->insert($table, $document);
        if (!$ok) {
            throw new RuntimeException('Dokument konnte nicht gespeichert werden: ' . $wpdb->last_error);
        }
        $id=(int)$wpdb->insert_id;
        if (Krone_Accounting_Profile::mode()!=='regression') {
            $this->audit($id,(int)$document['booking_id'],'snapshot_sha256',self::dataHash($document));
        }
        return $id;
    }

    public static function dataHash(array $document): string
    {
        $values=[];
        foreach (['booking_id','booking_revision','invoice_number','document_type','issue_date','service_from','service_to',
            'currency','original_gross_cents','net_cents','tax_cents','customer_snapshot','draft_snapshot',
            'positions_snapshot','tax_snapshot','original_document_id'] as $key) {
            $values[$key]=(string)($document[$key] ?? '');
        }
        return hash('sha256',serialize($values));
    }

    public function insertPositions(int $documentId, array $positions): void
    {
        global $wpdb;
        $table = $wpdb->prefix . 'krone_invoice_positions';
        foreach ($positions as $index => $position) {
            $ok = $wpdb->insert($table, [
                'document_id' => $documentId,
                'position_index' => $index,
                'room_id' => (string) ($position['room_id'] ?? ''),
                'kind' => (string) $position['kind'],
                'name' => (string) ($position['name'] ?? $position['kind']),
                'gross_cents' => (int) $position['gross'],
                'net_cents' => (int) $position['net'],
                'tax_cents' => (int) $position['tax'],
                'tax_rate_basis_points' => (int) $position['rate'],
                'tax_id' => isset($position['tax_id']) ? (int) $position['tax_id'] : null,
            ]);
            if (!$ok) throw new RuntimeException('Rechnungsposition konnte nicht gespeichert werden: ' . $wpdb->last_error);
        }
    }

    public function insertTaxGroups(int $documentId, array $groups): void
    {
        global $wpdb;
        $table = $wpdb->prefix . 'krone_invoice_tax_groups';
        foreach ($groups as $rate => $group) {
            $ok = $wpdb->insert($table, [
                'document_id' => $documentId,
                'tax_rate_basis_points' => (int) $rate,
                'net_cents' => (int) $group['net'],
                'tax_cents' => (int) $group['tax'],
                'gross_cents' => (int) $group['gross'],
            ]);
            if (!$ok) throw new RuntimeException('Steuergruppe konnte nicht gespeichert werden: ' . $wpdb->last_error);
        }
    }

    public function updateDocument(int $id, array $values): void
    {
        global $wpdb;
        $table = $wpdb->prefix . 'krone_invoice_documents';
        $ok = $wpdb->update($table, $values, ['id' => $id]);
        if ($ok === false) throw new RuntimeException('Dokumentstatus konnte nicht aktualisiert werden: ' . $wpdb->last_error);
    }

    public function audit(?int $documentId, ?int $bookingId, string $event, string $message = '', int $actor = 0): void
    {
        global $wpdb;
        $table = $wpdb->prefix . 'krone_invoice_audit';
        $ok = $wpdb->insert($table, [
            'document_id' => $documentId,
            'booking_id' => $bookingId,
            'event_type' => $event,
            'event_message' => $message,
            'actor_id' => $actor ?: get_current_user_id(),
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
        if (!$ok) throw new RuntimeException('Audit-Ereignis konnte nicht gespeichert werden: ' . $wpdb->last_error);
    }

    // Called with the common generator lock held. No earlier owner can still be processing.
    public function recoverGeneratorRuns(): void
    {
        global $wpdb;
        if (!(int)$wpdb->get_var($wpdb->prepare('SELECT IS_USED_LOCK(%s)=CONNECTION_ID()',Krone_Invoice_Automation::LOCK))) {
            throw new DomainException('Generatorlauf ohne Sperre.');
        }
        if ($wpdb->query($wpdb->prepare("UPDATE {$wpdb->prefix}krone_invoice_generator_runs SET status='interrupted',finished_at=UTC_TIMESTAMP()
            WHERE mode=%s AND status='running' AND finished_at IS NULL",'cron_'.Krone_Accounting_Profile::mode()))===false) {
            throw new RuntimeException('Laufhistorie prüfen.');
        }
    }

    public function beginGeneratorRun(array $run): int
    {
        global $wpdb;
        $table = $wpdb->prefix . 'krone_invoice_generator_runs';
        $config = wp_json_encode($run['config']);
        if (!is_string($config)) throw new RuntimeException('Generatorregeln konnten nicht sicher protokolliert werden.');
        $ok = $wpdb->insert($table, [
            'mode' => (string) $run['mode'],
            'trigger_name' => (string) $run['trigger'],
            'start_date' => (string) $run['start_date'],
            'cursor_id' => (int) $run['cursor'],
            'config_json' => $config,
            'candidate_count' => (int) $run['candidate_count'],
            'status' => 'running',
            'created_by' => (int) $run['created_by'],
            'started_at' => gmdate('Y-m-d H:i:s'),
        ]);
        if (!$ok) throw new RuntimeException('Generatorlauf konnte nicht protokolliert werden: ' . $wpdb->last_error);
        return (int) $wpdb->insert_id;
    }

    public function finishGeneratorRun(int $runId, string $status, array $counts, array $results): void
    {
        global $wpdb;
        $table = $wpdb->prefix . 'krone_invoice_generator_runs';
        $countsJson = wp_json_encode($counts);
        $resultsJson = wp_json_encode($results);
        if (!is_string($countsJson) || !is_string($resultsJson)) {
            throw new RuntimeException('Generatorlaufergebnis konnte nicht sicher protokolliert werden.');
        }
        $ok = $wpdb->update($table, [
            'status' => $status,
            'counts_json' => $countsJson,
            'results_json' => $resultsJson,
            'finished_at' => gmdate('Y-m-d H:i:s'),
        ], ['id' => $runId, 'status' => 'running']);
        if ($ok === false || $ok !== 1) {
            throw new RuntimeException('Generatorlaufergebnis konnte nicht abgeschlossen werden: ' . $wpdb->last_error);
        }
    }

    public function recentGeneratorRuns(int $limit = 20): array
    {
        global $wpdb;
        $table = $wpdb->prefix . 'krone_invoice_generator_runs';
        return (array) $wpdb->get_results(
            'SELECT id,mode,status,candidate_count,counts_json,results_json,started_at,finished_at FROM ' . $table
                . ' ORDER BY id DESC LIMIT ' . max(1, min(100, $limit)),
            ARRAY_A
        );
    }

    public function createMailJob(array $job): array
    {
        global $wpdb;
        $table = $wpdb->prefix . 'krone_invoice_mail_jobs';
        $documentId = (int) $job['document_id'];
        $lockName = 'krone_inv_mail_' . $documentId;
        $lock = (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lockName));
        if ($wpdb->last_error !== '') throw new RuntimeException('Versandanforderung konnte nicht gesperrt werden: ' . $wpdb->last_error);
        if ($lock !== 1) throw new DomainException('Für diesen Beleg läuft bereits ein Versandvorgang.');

        try {
            $this->beginMailTransaction();
            $existing = $this->mailJobByRequest($documentId, (string) $job['purpose'], (string) $job['idempotency_key']);
            if ($wpdb->last_error !== '') throw new RuntimeException('Idempotente Versandanforderung konnte nicht geprüft werden: ' . $wpdb->last_error);
            if ($existing) {
                $this->commitMailTransaction();
                return $existing;
            }

            $active = $wpdb->get_row($wpdb->prepare(
                "SELECT id,status FROM {$table} WHERE document_id=%d AND status IN ('queued','sending') ORDER BY id DESC LIMIT 1",
                $documentId
            ), ARRAY_A);
            if ($wpdb->last_error !== '') throw new RuntimeException('Aktiver Versandauftrag konnte nicht geprüft werden: ' . $wpdb->last_error);
            if ($active) throw new DomainException('Für diesen Beleg ist bereits ein Versandauftrag aktiv.');

            $latest = $this->latestMailJob($documentId);
            if ($wpdb->last_error !== '') throw new RuntimeException('Versandhistorie konnte nicht geprüft werden: ' . $wpdb->last_error);
            if ((isset($job['previous_id']) && (int)($latest['id'] ?? 0)!==$job['previous_id'])
                || ($latest && $job['recipient_source']==='generator_handoff' && $latest['status']==='blocked')) {
                throw new DomainException('Versandhistorie erneut prüfen.');
            }
            if ($latest && in_array($latest['status'], ['accepted_by_mailer', 'unknown'], true) && $job['purpose'] !== 'manual_resend') {
                throw new DomainException('Ein vorheriger Versand wurde angenommen oder ist unklar. Ein Neuversand muss ausdrücklich bestätigt werden.');
            }
            if ($latest && $latest['status'] === 'failed' && $job['purpose'] !== 'manual_resend') {
                throw new DomainException('Nach einem eindeutigen Fehler ist ein kontrollierter Retry oder ausdrücklich bestätigter Neuversand erforderlich.');
            }

            $now = gmdate('Y-m-d H:i:s');
            $ok = $wpdb->insert($table, [
                'document_id' => $documentId,
                'purpose' => (string) $job['purpose'],
                'idempotency_key' => (string) $job['idempotency_key'],
                'status' => 'queued',
                'recipient_email' => (string) $job['recipient_email'],
                'recipient_source' => (string) $job['recipient_source'],
                'language' => (string) $job['language'],
                'subject' => (string) $job['subject'],
                'message_hash' => !empty($job['message_hash']) ? (string) $job['message_hash'] : null,
                'message_snapshot' => $job['message_snapshot'] ?? null,
                'created_by' => (int) $job['created_by'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            if (!$ok) throw new RuntimeException('Versandauftrag konnte nicht gespeichert werden: ' . $wpdb->last_error);
            $id = (int) $wpdb->insert_id;
            $row = $this->mailJobById($id);
            if (!$row) throw new RuntimeException('Der gespeicherte Versandauftrag konnte nicht geladen werden.');
            if ($latest) $this->audit($documentId,null,'mail_job_link',$latest['id'].'|'.$id.'|'.$job['recipient_source'],(int)$job['created_by']);
            $this->commitMailTransaction();

            return $row;
        } catch (Throwable $exception) {
            $wpdb->query('ROLLBACK');
            throw $exception;
        } finally {
            $this->releaseMailDocumentLock($documentId);
        }
    }

    public function latestMailJob(int $documentId): ?array
    {
        global $wpdb;
        $table = $wpdb->prefix . 'krone_invoice_mail_jobs';
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE document_id = %d ORDER BY id DESC LIMIT 1", $documentId), ARRAY_A);
        return $row ?: null;
    }

    public function mailJobByRequest(int $documentId, string $purpose, string $idempotencyKey): ?array
    {
        global $wpdb;
        $table = $wpdb->prefix . 'krone_invoice_mail_jobs';
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$table} WHERE document_id=%d AND purpose=%s AND idempotency_key=%s LIMIT 1",
            $documentId,
            $purpose,
            $idempotencyKey
        ), ARRAY_A);
        return $row ?: null;
    }

    public function mailJobById(int $jobId): ?array
    {
        global $wpdb;
        $table = $wpdb->prefix . 'krone_invoice_mail_jobs';
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $jobId), ARRAY_A);
        return $row ?: null;
    }

    public function mailJobsForDocument(int $documentId): array
    {
        global $wpdb;
        $table = $wpdb->prefix . 'krone_invoice_mail_jobs';
        return (array) $wpdb->get_results(
            $wpdb->prepare("SELECT * FROM {$table} WHERE document_id = %d ORDER BY id DESC", $documentId),
            ARRAY_A
        );
    }

    // Exclude disabled kinds before LIMIT so a paused job cannot starve the batch.
    private function mailProfileFilter(): string
    {
        global $wpdb;
        if (Krone_Accounting_Profile::reason('deposit') === '') return '';
        $mode=Krone_Accounting_Profile::mode()==='production'?'production':'local';
        $scope=Krone_Accounting_Desk::localSend() ? " AND EXISTS (
            SELECT 1 FROM {$wpdb->prefix}krone_invoice_documents inv
            JOIN {$wpdb->prefix}vikbooking_orders o ON o.id=inv.booking_id
            WHERE inv.id=job.document_id AND ((COALESCE(o.channel,'')='' AND COALESCE(o.idorderota,0)=0)
                OR o.channel='krone-ota-test_Booking.com'))" : '';
        if (Krone_Accounting_Profile::cliTest() && defined('KRONE_TEST_MAIL_PREFIX') && preg_match('/^a8[0-9]{9}$/D',KRONE_TEST_MAIL_PREFIX)) {
            $scope=" AND job.recipient_email LIKE '".KRONE_TEST_MAIL_PREFIX."-%%'";
        }
        if ($target=Krone_Accounting_Desk::localTarget()) {
            $scope.=" AND job.document_id IN (SELECT id FROM {$wpdb->prefix}krone_invoice_documents WHERE booking_id=".$target.")";
        }
        return $scope." AND EXISTS (SELECT 1 FROM {$wpdb->prefix}krone_invoice_documents d
            WHERE d.id=job.document_id AND d.document_type IN ('invoice','replacement','cancellation')
            AND JSON_UNQUOTE(JSON_EXTRACT(d.draft_snapshot,'$.issuance_mode'))='{$mode}'
            AND JSON_EXTRACT(d.draft_snapshot,'$.recipient_binding') IS NOT NULL)";
    }

    public function mailJobsByStatus(string $status, int $limit): array
    {
        if (!in_array($status, ['queued', 'failed'], true)) {
            throw new DomainException('Ungültiger Versandstatus für die Warteschlangenabfrage.');
        }

        global $wpdb;
        $table = $wpdb->prefix . 'krone_invoice_mail_jobs';
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT job.* FROM {$table} job WHERE job.status=%s" . $this->mailProfileFilter() . " ORDER BY job.id ASC LIMIT %d",
                $status,
                max(1, min(100, $limit))
            ),
            ARRAY_A
        );
        if (!is_array($rows) || $wpdb->last_error !== '') {
            throw new RuntimeException('Versandwarteschlange konnte nicht gelesen werden: ' . $wpdb->last_error);
        }

        return $rows;
    }

    public function retryableFailedMailJobs(int $limit, int $maximumRetries, int $minimumDelaySeconds): array
    {
        if ($limit < 1 || $limit > 50 || $maximumRetries < 1 || $maximumRetries > 5
            || $minimumDelaySeconds < 60 || $minimumDelaySeconds > 604800) {
            throw new DomainException('Ungültige Parameter für die kontrollierte Wiederholungswarteschlange.');
        }

        global $wpdb;
        $jobs = $wpdb->prefix . 'krone_invoice_mail_jobs';
        $attempts = $wpdb->prefix . 'krone_invoice_mail_attempts';
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT job.* FROM {$jobs} AS job
                 WHERE job.status='failed'" . $this->mailProfileFilter() . "
                   AND NOT EXISTS (SELECT 1 FROM {$jobs} newer WHERE newer.document_id=job.document_id AND newer.id>job.id)
                   AND job.last_error_code IN ('smtp_temporary','wp_mail_failed')
                   AND NOT EXISTS (SELECT 1 FROM {$attempts} prior_attempt WHERE prior_attempt.job_id=job.id
                       AND (prior_attempt.finished_at IS NULL OR prior_attempt.status IN ('accepted_by_mailer','unknown')))
                   AND job.attempt_count < %d
                   AND EXISTS (
                       SELECT 1 FROM {$attempts} AS attempt
                       WHERE attempt.job_id=job.id
                         AND attempt.attempt_number=job.attempt_count AND attempt.status='failed' AND attempt.error_code=job.last_error_code
                         AND attempt.finished_at IS NOT NULL
                         AND attempt.finished_at <= DATE_SUB(UTC_TIMESTAMP(), INTERVAL %d SECOND)
                   )
                 ORDER BY job.id ASC LIMIT %d",
                1 + $maximumRetries,
                $minimumDelaySeconds,
                $limit
            ),
            ARRAY_A
        );
        if (!is_array($rows) || $wpdb->last_error !== '') {
            throw new RuntimeException('Wiederholungswarteschlange konnte nicht gelesen werden: ' . $wpdb->last_error);
        }

        return $rows;
    }

    public function invoiceCronCursor(int $cronId, string $jobType, string $configHash): int
    {
        if ($cronId <= 0 || !in_array($jobType, ['generate', 'send'], true)
            || !preg_match('/^[a-f0-9]{64}$/D', $configHash)) {
            throw new DomainException('Ungültiger Cronjob-Cursor-Schlüssel.');
        }

        global $wpdb;
        $table = $wpdb->prefix . 'krone_invoice_cron_state';
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT config_hash,cursor_id FROM {$table} WHERE cron_id=%d AND job_type=%s",
            $cronId,
            $jobType
        ), ARRAY_A);
        if ($wpdb->last_error !== '') {
            throw new RuntimeException('Cronjob-Fortschritt konnte nicht gelesen werden: ' . $wpdb->last_error);
        }

        return $row && hash_equals((string) $row['config_hash'], $configHash) ? (int) $row['cursor_id'] : 0;
    }

    public function saveInvoiceCronCursor(int $cronId, string $jobType, string $configHash, int $cursor): void
    {
        if ($cronId <= 0 || !in_array($jobType, ['generate', 'send'], true)
            || !preg_match('/^[a-f0-9]{64}$/D', $configHash) || $cursor < 0) {
            throw new DomainException('Ungültiger Cronjob-Fortschritt.');
        }

        global $wpdb;
        $table = $wpdb->prefix . 'krone_invoice_cron_state';
        $result = $wpdb->query($wpdb->prepare(
            "INSERT INTO {$table} (cron_id,job_type,config_hash,cursor_id,updated_at)
             VALUES (%d,%s,%s,%d,UTC_TIMESTAMP())
             ON DUPLICATE KEY UPDATE config_hash=VALUES(config_hash),cursor_id=VALUES(cursor_id),updated_at=VALUES(updated_at)",
            $cronId,
            $jobType,
            $configHash,
            $cursor
        ));
        if ($result === false) {
            throw new RuntimeException('Cronjob-Fortschritt konnte nicht gespeichert werden: ' . $wpdb->last_error);
        }
    }

    public function mailAttemptsForJob(int $jobId): array
    {
        global $wpdb;
        $table = $wpdb->prefix . 'krone_invoice_mail_attempts';
        return (array) $wpdb->get_results(
            $wpdb->prepare("SELECT * FROM {$table} WHERE job_id = %d ORDER BY attempt_number DESC", $jobId),
            ARRAY_A
        );
    }

    public function claimMailJob(int $jobId, string $leaseToken, int $documentId, ?array $document): ?array
    {
        global $wpdb;
        $table = $wpdb->prefix . 'krone_invoice_mail_jobs';
        $lockName = 'krone_inv_mail_' . $documentId;
        $this->beginMailTransaction();
        try {
            $lock = (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lockName));
            if ($wpdb->last_error !== '') throw new RuntimeException('Versand-Sperre konnte nicht angefordert werden: ' . $wpdb->last_error);
            if ($lock !== 1) {
                $this->commitMailTransaction();
                return null;
            }
            $query = $wpdb->prepare(
                "UPDATE {$table}
                 SET status='sending', lease_token=%s, lease_expires_at=DATE_ADD(UTC_TIMESTAMP(), INTERVAL 120 SECOND),
                     attempt_count=attempt_count+1, updated_at=UTC_TIMESTAMP()
                 WHERE id=%d AND status='queued'",
                $leaseToken,
                $jobId
            );
            if ($wpdb->query($query) === false) throw new RuntimeException('Versandauftrag konnte nicht atomar beansprucht werden: ' . $wpdb->last_error);
            if ((int) $wpdb->rows_affected !== 1) {
                $this->commitMailTransaction();
                $this->releaseMailDocumentLock($documentId);
                return null;
            }

            $job = $this->mailJobById($jobId);
            if (!$job) throw new RuntimeException('Beanspruchter Versandauftrag konnte nicht erneut geladen werden.');
            $job['attempt_id'] = $this->createMailAttempt($job, $leaseToken, $document);
            $this->commitMailTransaction();
            return $job;
        } catch (Throwable $exception) {
            $wpdb->query('ROLLBACK');
            if ($documentId > 0) $this->releaseMailDocumentLock($documentId);
            throw $exception;
        }
    }

    public function releaseMailDocumentLock(int $documentId): void
    {
        global $wpdb;
        if ($documentId <= 0) return;
        $lockName = 'krone_inv_mail_' . $documentId;
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lockName));
    }

    public function createMailAttempt(array $job, string $leaseToken, ?array $document): int
    {
        global $wpdb;
        $table = $wpdb->prefix . 'krone_invoice_mail_attempts';
        $ok = $wpdb->insert($table, [
            'job_id' => (int) $job['id'],
            'attempt_number' => (int) $job['attempt_count'],
            'status' => 'sending',
            'lease_token' => $leaseToken,
            'recipient_email' => (string) $job['recipient_email'],
            'attachment_relative_path' => $document ? (string) ($document['pdf_relative_path'] ?? '') : null,
            'attachment_sha256' => $document ? (string) ($document['pdf_sha256'] ?? '') : null,
            'attachment_bytes' => $document ? (int) ($document['pdf_bytes'] ?? 0) : null,
            'language' => (string) $job['language'],
            'subject' => (string) $job['subject'],
            'message_hash' => !empty($job['message_hash']) ? (string) $job['message_hash'] : null,
            'started_at' => gmdate('Y-m-d H:i:s'),
        ]);
        if (!$ok) throw new RuntimeException('Versuchshistorie konnte nicht angelegt werden: ' . $wpdb->last_error);

        return (int) $wpdb->insert_id;
    }

    public function ownsMailJobLease(int $jobId, string $leaseToken): bool
    {
        global $wpdb;
        $table = $wpdb->prefix . 'krone_invoice_mail_jobs';
        return (string) $wpdb->get_var($wpdb->prepare(
            "SELECT lease_token FROM {$table} WHERE id=%d AND status='sending' AND lease_token=%s AND lease_expires_at>UTC_TIMESTAMP()",
            $jobId,
            $leaseToken
        )) === $leaseToken;
    }

    public function finishMailJob(
        int $jobId,
        int $attemptId,
        string $leaseToken,
        string $status,
        string $errorCode = '',
        string $errorMessage = '',
        string $messageId = '',
        string $response = ''
    ): bool
    {
        global $wpdb;
        $jobs = $wpdb->prefix . 'krone_invoice_mail_jobs';
        $attempts = $wpdb->prefix . 'krone_invoice_mail_attempts';
        $this->beginMailTransaction();
        try {
            $attemptOk = $wpdb->update($attempts, [
                'status' => $status,
                'error_code' => $errorCode !== '' ? $errorCode : null,
                'error_message' => $errorMessage,
                'mailer_message_id' => $messageId !== '' ? $messageId : null,
                'transport_response' => $response !== '' ? substr($response, 0, 255) : null,
                'finished_at' => gmdate('Y-m-d H:i:s'),
            ], ['id' => $attemptId, 'lease_token' => $leaseToken, 'status' => 'sending']);
            if ($attemptOk === false) throw new RuntimeException('Versuchsstatus konnte nicht aktualisiert werden: ' . $wpdb->last_error);
            if ($attemptOk !== 1) {
                $wpdb->query('ROLLBACK');
                return false;
            }
            $jobOk = $wpdb->update($jobs, [
                'status' => $status,
                'lease_token' => null,
                'lease_expires_at' => null,
                'last_error_code' => $errorCode !== '' ? $errorCode : null,
                'last_error_message' => $errorMessage,
                'updated_at' => gmdate('Y-m-d H:i:s'),
            ], ['id' => $jobId, 'status' => 'sending', 'lease_token' => $leaseToken]);
            if ($jobOk === false) throw new RuntimeException('Versandauftrag konnte nicht abgeschlossen werden: ' . $wpdb->last_error);
            if ($jobOk !== 1) {
                $wpdb->query('ROLLBACK');
                return false;
            }
            $this->commitMailTransaction();
            return true;
        } catch (Throwable $exception) {
            $wpdb->query('ROLLBACK');
            throw $exception;
        }
    }

    public function requeueFailedMailJob(int $jobId, int $minimumDelaySeconds, int $maximumRetries = 2): bool
    {
        global $wpdb;
        $documentId=(int)($this->mailJobById($jobId)['document_id'] ?? 0);
        if (!$documentId || (int)$wpdb->get_var($wpdb->prepare("SELECT GET_LOCK(%s,5)",'krone_inv_mail_'.$documentId))!==1) return false;
        try {
            return (int)($this->latestMailJob($documentId)['id'] ?? 0)===$jobId
                && $this->retryLatest($jobId,$minimumDelaySeconds,$maximumRetries);
        } finally {
            $this->releaseMailDocumentLock($documentId);
        }
    }

    private function retryLatest(int $jobId,int $minimumDelaySeconds,int $maximumRetries): bool
    {
        $job = $this->mailJobById($jobId);
        if ($maximumRetries < 0 || $maximumRetries > 5
            || !$job || $job['status'] !== 'failed'
            || (int) $job['attempt_count'] >= 1 + $maximumRetries) {
            return false;
        }
        $attempts = $this->mailAttemptsForJob($jobId);
        $latest = $attempts[0] ?? null;
        if (!$latest || empty($latest['finished_at']) || $latest['status']!=='failed'
            || (int)$latest['attempt_number']!==(int)$job['attempt_count'] || $latest['error_code']!==$job['last_error_code']) return false;
        foreach ($attempts as $attempt) {
            if (!$attempt['finished_at'] || in_array($attempt['status'],['accepted_by_mailer','unknown'],true)) return false;
        }
        $finishedAt = strtotime((string) $latest['finished_at'] . ' UTC');
        if ($finishedAt === false || time() - $finishedAt < max(60, $minimumDelaySeconds)) return false;

        global $wpdb;
        $table = $wpdb->prefix . 'krone_invoice_mail_jobs';
        $ok = $wpdb->update($table, [
            'status' => 'queued',
            'last_error_code' => null,
            'last_error_message' => null,
            'updated_at' => gmdate('Y-m-d H:i:s'),
        ], ['id' => $jobId, 'status' => 'failed']);
        return $ok === 1;
    }

    public function markExpiredMailJobsUnknown(): int
    {
        global $wpdb;
        $table = $wpdb->prefix . 'krone_invoice_mail_jobs';
        $expired = (array) $wpdb->get_results(
            "SELECT id,lease_token FROM {$table} job WHERE status='sending' AND lease_expires_at < UTC_TIMESTAMP()"
                .(Krone_Accounting_Profile::cliTest() && defined('KRONE_TEST_MAIL_PREFIX') ? $this->mailProfileFilter() : ''),
            ARRAY_A
        );
        $changed = 0;
        foreach ($expired as $job) {
            $this->beginMailTransaction();
            try {
                $ok = $wpdb->query($wpdb->prepare(
                    "UPDATE {$table}
                     SET status='unknown', lease_token=NULL, lease_expires_at=NULL,
                         last_error_code='lease_expired', last_error_message='Versandprozess endete ohne bestätigtes Ergebnis.',
                         updated_at=UTC_TIMESTAMP()
                     WHERE id=%d AND status='sending' AND lease_token=%s AND lease_expires_at < UTC_TIMESTAMP()",
                    (int) $job['id'],
                    (string) $job['lease_token']
                ));
                if ($ok === false) throw new RuntimeException('Abgelaufener Versand-Lease konnte nicht geprüft werden: ' . $wpdb->last_error);
                if ($ok !== 1) {
                    $this->commitMailTransaction();
                    continue;
                }

                $attempts = $wpdb->prefix . 'krone_invoice_mail_attempts';
                $attemptOk = $wpdb->update($attempts, [
                    'status' => 'unknown',
                    'error_code' => 'lease_expired',
                    'error_message' => 'Versandprozess endete ohne bestätigtes Ergebnis.',
                    'finished_at' => gmdate('Y-m-d H:i:s'),
                ], ['job_id' => (int) $job['id'], 'lease_token' => (string) $job['lease_token'], 'status' => 'sending']);
                if ($attemptOk === false || $attemptOk !== 1) {
                    throw new RuntimeException('Abgelaufener Versandversuch konnte nicht protokolliert werden: ' . $wpdb->last_error);
                }
                $expiredJob = $this->mailJobById((int) $job['id']);
                if ($expiredJob) {
                    $document = $this->byId((int) $expiredJob['document_id']);
                    $this->audit(
                        (int) $expiredJob['document_id'],
                        $document ? (int) $document['booking_id'] : null,
                        'mail_unknown',
                        'Abgelaufener Lease wurde als unklar markiert; kein automatischer Neuversand.'
                    );
                }
                $this->commitMailTransaction();
                $changed++;
            } catch (Throwable $exception) {
                $wpdb->query('ROLLBACK');
                throw $exception;
            }
        }

        return $changed;
    }

    private function beginMailTransaction(): void
    {
        global $wpdb;
        if ($wpdb->query('START TRANSACTION') === false) {
            throw new RuntimeException('Versanddatenbanktransaktion konnte nicht gestartet werden: ' . $wpdb->last_error);
        }
    }

    private function commitMailTransaction(): void
    {
        global $wpdb;
        if ($wpdb->query('COMMIT') === false) {
            throw new RuntimeException('Versanddatenbanktransaktion konnte nicht abgeschlossen werden: ' . $wpdb->last_error);
        }
    }

    public function correctionCase(int $bookingId): ?array
    {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}krone_invoice_correction_cases WHERE booking_id = %d", $bookingId
        ), ARRAY_A);
        if ($wpdb->last_error) {
            throw new RuntimeException('Korrekturstatus konnte nicht gelesen werden.');
        }
        return $row ?: null;
    }

    public function advanceDocuments(int $bookingId): array
    {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}krone_invoice_documents
             WHERE booking_id = %d AND document_type IN ('deposit','final') ORDER BY id", $bookingId
        ), ARRAY_A);
        if ($wpdb->last_error) {
            throw new RuntimeException('Anzahlungsbelege konnten nicht gelesen werden.');
        }
        return $rows;
    }

    public function correctionBlockReason(int $bookingId): string
    {
        $advances = $this->advanceDocuments($bookingId);
        if ($advances) {
            foreach ($advances as $document) {
                if ($document['document_type'] === 'final') {
                    return $document['status'] === 'issued' ? 'Schlussrechnung bereits ausgestellt' : 'Schlussrechnung reserviert';
                }
            }
            return 'Anzahlungsbeleg vorhanden';
        }
        $case = $this->correctionCase($bookingId);
        if ($case) {
            if ($case['state'] !== 'issued') {
                return 'Korrekturvorgang in Bearbeitung';
            }
            return $case['replacement_id'] ? 'Aktive Ersatzrechnung vorhanden' : 'Rechnung vollständig storniert';
        }
        global $wpdb;
        $table = $wpdb->prefix . 'krone_invoice_documents';
        $status = $wpdb->get_var($wpdb->prepare(
            "SELECT status FROM {$table} WHERE booking_id = %d AND document_type = 'cancellation' ORDER BY id DESC LIMIT 1", $bookingId
        ));
        if ($wpdb->last_error) {
            throw new RuntimeException('Stornostatus konnte nicht gelesen werden.');
        }
        return $status === 'issued' ? 'Rechnung vollständig storniert' : ($status ? 'Stornovorgang in Bearbeitung' : '');
    }

    public function addCancellationRelation(int $source, int $target, int $actor, string $createdAt, string $type = 'reverses'): void
    {
        global $wpdb;
        if (!$wpdb->insert($wpdb->prefix . 'krone_invoice_relations', [
            'source_document_id' => $source, 'target_document_id' => $target,
            'relation_type' => $type, 'created_by' => $actor, 'created_at' => $createdAt,
        ])) {
            throw new RuntimeException('Stornoreferenz konnte nicht gespeichert werden.');
        }
    }

    public function reserveNumber(string $prefix, bool $transaction = true): array
    {
        if (Krone_Accounting_Profile::live() || strpos($prefix,'TST-')!==0) throw new DomainException('Nur TST-Nummern im Testbetrieb.');
        return $this->reserveSequence($prefix,$transaction,1,8,0);
    }

    public function reservePlanned(array $plan,string $type,int $year,int $booking,bool $sandbox=false): array
    {
        global $wpdb;
        Krone_Accounting_Profile::check($type==='invoice' ? 'invoice' : 'correction');
        $isolated = Krone_Accounting_Profile::mode()==='regression' && defined('KRONE_A6_TABLE_PREFIX')
            && $wpdb->prefix===KRONE_A6_TABLE_PREFIX && $wpdb->prefix!==$wpdb->base_prefix
            && preg_match('/^kam_a6_[a-f0-9]{16}_$/D',$wpdb->prefix);
        if (!$isolated) {
            if (Krone_Accounting_Profile::mode()!=='production' || $plan!==Krone_Production::plan()
                || $year!==(int)wp_date('Y') || !(int)$wpdb->get_var('SELECT @@in_transaction')) {
                throw new DomainException('Ausstellungsjahr, Betriebsdaten oder Transaktion ungültig.');
            }
        }
        if ($booking<=0) throw new DomainException('Buchung fehlt.');
        $series=Krone_Production::series($plan,$type,$year);
        if (!$isolated && $sandbox!==(Krone_Payment_Review::registerName($booking)==='krone_invoice_test_payments')) {
            throw new DomainException('Zahlungsregister und Nummernkreis stimmen nicht überein.');
        }
        if ($sandbox) $series['prefix']='TST-SB-'.$series['prefix'];
        return $this->reserveSequence($series['prefix'],$isolated,$series['start'],$series['width'],$booking);
    }

    private function reserveSequence(string $prefix,bool $transaction,int $start,int $width,int $booking): array
    {
        $actions = ['TST-ANZ' => 'deposit', 'TST-SCHLUSS' => 'final', 'TST-STORNO' => 'correction', 'TST-ERSATZ' => 'correction'];
        Krone_Accounting_Profile::check($actions[$prefix] ?? 'invoice');
        global $wpdb;
        if (!preg_match('/^[A-Z0-9._-]{1,32}$/D', $prefix)) throw new DomainException('Ungültiger lokaler Rechnungsnummern-Prefix.');
        $table = $wpdb->prefix . 'krone_invoice_number_counter';
        if ($transaction && $wpdb->query('START TRANSACTION') === false) {
            throw new RuntimeException('Nummerntransaktion konnte nicht gestartet werden.');
        }
        try {
            $ok = $wpdb->query($wpdb->prepare(
                "INSERT INTO {$table} (invoice_prefix, last_value, updated_at) VALUES (%s, %d, %s)
                 ON DUPLICATE KEY UPDATE last_value = last_value + 1, updated_at = VALUES(updated_at)",
                $prefix, $start, gmdate('Y-m-d H:i:s')
            ));
            $next = $ok ? (int) $wpdb->get_var($wpdb->prepare("SELECT last_value FROM {$table} WHERE invoice_prefix = %s", $prefix)) : 0;
            $number=$prefix.'-'.str_pad((string)$next,$width,'0',STR_PAD_LEFT);
            if ($booking) {
                $previous=$wpdb->get_row($wpdb->prepare(
                    "SELECT event_message FROM {$wpdb->prefix}krone_invoice_audit WHERE event_type='series_reserved'
                     AND event_message LIKE %s ORDER BY id DESC LIMIT 1 FOR UPDATE", $wpdb->esc_like($prefix.'|').'%'
                ),ARRAY_A);
                if ($wpdb->last_error) throw new DomainException('Reservierungsjournal nicht lesbar.');
                $last=explode('|',$previous['event_message'] ?? '');
                if (($previous && ((int)$last[1]!==$start || (int)$last[2]+1!==$next))
                    || (!$previous && $next!==$start) || strlen((string)$next)>$width) {
                    throw new DomainException('Startwert geändert, Zähler zurückgesetzt oder Kreis ausgeschöpft.');
                }
                $max=$wpdb->get_var($wpdb->prepare("SELECT MAX(invoice_number_value) FROM {$wpdb->prefix}krone_invoice_documents WHERE invoice_number_prefix=%s",$prefix));
                if ($wpdb->last_error || (int)$max>=$next) throw new DomainException('Kollision mit Krone-Altbestand.');
                $native=$wpdb->get_var($wpdb->prepare("SELECT number FROM {$wpdb->prefix}vikbooking_invoices WHERE number REGEXP %s ORDER BY number DESC LIMIT 1",
                    '^'.$prefix.'-[0-9]{6}$'));
                if ($wpdb->last_error || ($native && strcmp($native,$number)>=0) || Krone_Production::nativeConflict($booking,$number)) {
                    throw new DomainException('Kollision mit nativer Rechnung.');
                }
                $this->audit(null,$booking,'series_reserved',implode('|',[$prefix,$start,$next,$number]));
            }
            if ($next <= 0 || ($transaction && $wpdb->query('COMMIT') === false)) {
                throw new RuntimeException('Rechnungsnummer konnte nicht reserviert werden.');
            }
            return ['prefix'=>$prefix,'value'=>$next,'number'=>$number];
        } catch (Throwable $exception) {
            if ($transaction) {
                $wpdb->query('ROLLBACK');
            }
            throw $exception;
        }
    }

    public function listDocuments(int $limit = 100): array
    {
        global $wpdb;
        $table = $wpdb->prefix . 'krone_invoice_documents';
        return (array) $wpdb->get_results("SELECT * FROM {$table} ORDER BY id DESC LIMIT " . max(1, min(500, $limit)), ARRAY_A);
    }

    public function positions(int $documentId): array
    {
        global $wpdb;
        $table = $wpdb->prefix . 'krone_invoice_positions';
        return (array) $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE document_id = %d ORDER BY position_index", $documentId), ARRAY_A);
    }

    public function taxGroups(int $documentId): array
    {
        global $wpdb;
        $table = $wpdb->prefix . 'krone_invoice_tax_groups';
        return (array) $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE document_id = %d ORDER BY tax_rate_basis_points", $documentId), ARRAY_A);
    }
}
