<?php

declare(strict_types=1);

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
            original_gross_cents bigint(20) unsigned NOT NULL,
            net_cents bigint(20) unsigned NOT NULL,
            tax_cents bigint(20) unsigned NOT NULL,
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

        dbDelta("CREATE TABLE {$positions} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            document_id bigint(20) unsigned NOT NULL,
            position_index smallint(5) unsigned NOT NULL,
            room_id varchar(64) DEFAULT NULL,
            kind varchar(32) NOT NULL,
            name varchar(255) NOT NULL,
            gross_cents bigint(20) unsigned NOT NULL,
            net_cents bigint(20) unsigned NOT NULL,
            tax_cents bigint(20) unsigned NOT NULL,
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
            net_cents bigint(20) unsigned NOT NULL,
            tax_cents bigint(20) unsigned NOT NULL,
            gross_cents bigint(20) unsigned NOT NULL,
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
        global $wpdb;
        $table = $wpdb->prefix . 'krone_invoice_documents';
        $ok = $wpdb->insert($table, $document);
        if (!$ok) {
            throw new RuntimeException('Dokument konnte nicht gespeichert werden: ' . $wpdb->last_error);
        }
        return (int) $wpdb->insert_id;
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
        $wpdb->insert($table, [
            'document_id' => $documentId,
            'booking_id' => $bookingId,
            'event_type' => $event,
            'event_message' => $message,
            'actor_id' => $actor ?: get_current_user_id(),
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    public function reserveNumber(string $prefix): array
    {
        global $wpdb;
        if (!preg_match('/^[A-Z0-9._-]{1,32}$/D', $prefix)) throw new DomainException('Ungültiger lokaler Rechnungsnummern-Prefix.');
        $table = $wpdb->prefix . 'krone_invoice_number_counter';
        $wpdb->query('START TRANSACTION');
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE invoice_prefix = %s FOR UPDATE", $prefix), ARRAY_A);
        $next = $row ? ((int) $row['last_value'] + 1) : 1;
        if ($row) {
            $ok = $wpdb->update($table, ['last_value' => $next, 'updated_at' => gmdate('Y-m-d H:i:s')], ['invoice_prefix' => $prefix]);
        } else {
            $ok = $wpdb->insert($table, ['invoice_prefix' => $prefix, 'last_value' => $next, 'updated_at' => gmdate('Y-m-d H:i:s')]);
        }
        if (!$ok) {
            $wpdb->query('ROLLBACK');
            throw new RuntimeException('Rechnungsnummer konnte nicht reserviert werden: ' . $wpdb->last_error);
        }
        $wpdb->query('COMMIT');
        return ['prefix' => $prefix, 'value' => $next, 'number' => $prefix . '-' . str_pad((string) $next, 8, '0', STR_PAD_LEFT)];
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
