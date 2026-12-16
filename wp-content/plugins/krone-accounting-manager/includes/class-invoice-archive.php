<?php

declare(strict_types=1);

final class Krone_Invoice_Archive
{
    public const TYPES = [
        'invoice' => 'Rechnung', 'cancellation' => 'Stornorechnung', 'correction' => 'Korrekturrechnung',
        'deposit' => 'Anzahlungsrechnung', 'final' => 'Schlussrechnung',
    ];
    public const STATUSES = [
        'issued' => 'Ausgestellt', 'number_reserved' => 'Nummer reserviert',
        'rendered_pending_archive' => 'Archivierung ausstehend', 'failed' => 'Fehlgeschlagen',
    ];
    public const MAIL = [
        'not_requested' => 'Kein Auftrag', 'queued' => 'Wartend', 'sending' => 'In Bearbeitung',
        'accepted_by_mailer' => 'Vom Mailer angenommen', 'failed' => 'Fehlgeschlagen',
        'unknown' => 'Unklar', 'blocked' => 'Gesperrt',
    ];
    public const INTEGRITY = ['unchecked' => 'Ungeprüft', 'ok' => 'Bestätigt', 'failed' => 'Fehlgeschlagen'];
    public const SCOPES = ['test' => 'Testbelege', 'other' => 'Produktivbelege'];
    public const SORT = [
        'number' => 'd.invoice_number', 'date' => 'd.issue_date', 'booking' => 'd.booking_id',
        'customer' => 'customer', 'gross' => 'd.currency, d.original_gross_cents',
        'type' => 'd.document_type', 'status' => 'd.status',
    ];

    public static function input(array $source, string $key): string
    {
        return isset($source[$key]) && is_string($source[$key]) ? wp_unslash($source[$key]) : '';
    }

    public static function id(string $value): int
    {
        return (int) filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    }

    public function filters(array $source): array
    {
        $filters = [];
        foreach ([
            'scope' => self::SCOPES, 'type' => self::TYPES, 'status' => self::STATUSES,
            'mail' => self::MAIL, 'integrity' => self::INTEGRITY,
            'sort' => self::SORT, 'direction' => ['asc' => true, 'desc' => true],
            'size' => [20 => true, 50 => true, 100 => true],
        ] as $key => $allowed) {
            $value = self::input($source, $key);
            $filters[$key] = isset($allowed[$value]) ? $value : '';
        }
        foreach (['from', 'to', 'service_from', 'service_to'] as $key) {
            $value = self::input($source, $key);
            $date = preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) ? DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
            $filters[$key] = $date && $date->format('Y-m-d') === $value ? $value : '';
        }
        foreach (['q', 'channel'] as $key) {
            $filters[$key] = sanitize_text_field(wp_html_excerpt(self::input($source, $key), 120));
        }
        $filters['scope'] = $filters['scope'] ?: (class_exists('Krone_Accounting_Profile') && Krone_Accounting_Profile::live()?'other':'test');
        $filters['sort'] = $filters['sort'] ?: 'date';
        $filters['direction'] = $filters['direction'] ?: 'desc';
        $filters['size'] = (int) ($filters['size'] ?: 20);
        $filters['paged'] = max(1, self::id(self::input($source, 'paged')));
        return $filters;
    }

    public static function isTest(array $document): bool
    {
        return stripos($document['invoice_number'], 'TST-') === 0
            || stripos((string) $document['pdf_relative_path'], 'test/') === 0;
    }

    public function page(array $filters): array
    {
        global $wpdb;
        $documents = $wpdb->prefix . 'krone_invoice_documents';
        $jobs = $wpdb->prefix . 'krone_invoice_mail_jobs';
        $events = $wpdb->prefix . 'krone_invoice_integrity_events';
        $mail = "COALESCE((SELECT j.status FROM {$jobs} j WHERE j.document_id = d.id ORDER BY j.id DESC LIMIT 1), 'not_requested')";
        $integrity = "COALESCE((SELECT i.result FROM {$events} i WHERE i.document_id = d.id ORDER BY i.id DESC LIMIT 1), 'unchecked')";
        $name = $this->snapshot('customer_snapshot', 'name');
        $company = $this->snapshot('customer_snapshot', 'company');
        $channel = "COALESCE(NULLIF(" . $this->snapshot('draft_snapshot', 'channel') . ", ''), 'unknown')";
        $test = "(LEFT(d.invoice_number, 4) = 'TST-' OR LEFT(COALESCE(d.pdf_relative_path, ''), 5) = 'test/')";
        $where = [$filters['scope'] === 'test' ? $test : "NOT {$test}"];
        $args = [];
        foreach ([
            'type' => 'd.document_type =', 'status' => 'd.status =', 'mail' => "{$mail} =",
            'integrity' => "{$integrity} =", 'channel' => "{$channel} =",
            'from' => 'd.issue_date >=', 'to' => 'd.issue_date <=',
            'service_from' => 'd.service_to >=', 'service_to' => 'd.service_from <=',
        ] as $key => $condition) {
            if ($filters[$key] !== '') {
                $where[] = "{$condition} %s";
                $args[] = $filters[$key];
            }
        }
        if ($filters['q'] !== '') {
            $like = '%' . $wpdb->esc_like($filters['q']) . '%';
            $where[] = "(d.invoice_number LIKE %s OR CAST(d.booking_id AS CHAR) LIKE %s OR {$name} LIKE %s OR {$company} LIKE %s)";
            array_push($args, $like, $like, $like, $like);
        }
        $from = "FROM {$documents} d WHERE " . implode(' AND ', $where);
        $allocations = $wpdb->prefix . 'krone_invoice_payment_allocations';
        $payments = $wpdb->prefix . ($filters['scope']==='test' ? 'krone_invoice_test_payments' : Krone_Payment_Review::registerName());
        $unsettled = "d.document_type = 'deposit' AND NOT EXISTS (
            SELECT 1 FROM {$documents} f WHERE f.booking_id = d.booking_id AND f.document_type = 'final' AND f.status = 'issued'
        )";
        $depositPaid = "COALESCE((SELECT SUM(a.amount_cents) FROM {$allocations} a WHERE a.target_id = d.id
            AND a.id = (SELECT MAX(revision.id) FROM {$allocations} revision
                        WHERE revision.payment_id = a.payment_id AND revision.target_id = a.target_id AND revision.rate = a.rate)), 0)";
        $due = $this->snapshot('draft_snapshot', 'advance.due');
        $excess = $this->snapshot('draft_snapshot', 'advance.excess');
        $residual = $this->snapshot('draft_snapshot', 'advance.residual.gross');
        $totalsSql = "SELECT d.currency, COUNT(*) matched, SUM(d.status = 'issued') issued,
            SUM(CASE WHEN d.status = 'issued' AND d.document_type <> 'deposit' THEN d.net_cents ELSE 0 END) net,
            SUM(CASE WHEN d.status = 'issued' AND d.document_type <> 'deposit' THEN d.tax_cents ELSE 0 END) tax,
            SUM(CASE WHEN d.status = 'issued' AND d.document_type <> 'deposit' THEN d.original_gross_cents ELSE 0 END) gross,
            SUM(CASE WHEN d.status = 'issued' AND d.document_type = 'invoice' AND d.original_document_id IS NULL THEN d.original_gross_cents ELSE 0 END) invoice_gross,
            SUM(CASE WHEN d.status = 'issued' AND d.document_type = 'invoice' AND d.original_document_id IS NOT NULL THEN d.original_gross_cents ELSE 0 END) replacement_gross,
            SUM(CASE WHEN d.status = 'issued' AND d.document_type IN ('cancellation','correction') THEN d.original_gross_cents ELSE 0 END) correction_gross,
            SUM(CASE WHEN d.status = 'issued' AND d.document_type = 'deposit' THEN d.original_gross_cents ELSE 0 END) advance_volume,
            SUM(CASE WHEN d.status = 'issued' AND d.document_type = 'final' THEN d.original_gross_cents ELSE 0 END) final_volume,
            SUM(CASE WHEN d.status <> 'issued' THEN 0 WHEN {$unsettled} THEN d.original_gross_cents - {$depositPaid}
                WHEN d.document_type = 'final' THEN CAST(COALESCE({$due}, '0') AS SIGNED) ELSE 0 END) advance_due,
            SUM(CASE WHEN d.status = 'issued' AND d.document_type = 'final' THEN CAST(COALESCE({$excess}, '0') AS SIGNED)
                ELSE 0 END) advance_excess,
            SUM(CASE WHEN d.status = 'issued' AND d.document_type = 'final' THEN d.original_gross_cents - CAST(COALESCE({$residual}, d.original_gross_cents) AS SIGNED)
                ELSE 0 END) advance_settled,
            SUM((SELECT COUNT(*) FROM {$jobs} j WHERE j.document_id = d.id AND j.status IN ('queued', 'sending'))) pending,
            SUM((SELECT COUNT(*) FROM {$jobs} j WHERE j.document_id = d.id AND j.status = 'failed')) failed
            {$from} GROUP BY d.currency ORDER BY d.currency";
        $totals = $wpdb->get_results($args ? $wpdb->prepare($totalsSql, $args) : $totalsSql, ARRAY_A);
        if ($wpdb->last_error) {
            throw new RuntimeException('Die Archivkennzahlen konnten nicht geladen werden.');
        }
        $paidSql = "SELECT matched.currency, SUM(p.amount_cents) paid
            FROM (SELECT DISTINCT d.booking_id, d.currency {$from}
                  AND d.status = 'issued' AND d.document_type IN ('deposit','final')) matched
            JOIN {$payments} p ON p.booking_id = matched.booking_id AND p.currency = matched.currency
                AND p.original_id = 0 AND p.source = 'synthetic-admin' AND p.status = 'confirmed'
            GROUP BY matched.currency";
        $paid = array_column($wpdb->get_results($args ? $wpdb->prepare($paidSql, $args) : $paidSql, ARRAY_A), 'paid', 'currency');
        if ($wpdb->last_error) {
            throw new RuntimeException('Bestätigte Zahlungen konnten nicht ausgewertet werden.');
        }
        foreach ($totals as &$total) {
            $total['advance_paid'] = $paid[$total['currency']] ?? 0;
        }
        unset($total);
        $count = array_sum(array_column($totals, 'matched'));
        $pages = max(1, (int) ceil($count / $filters['size']));
        $page = min($pages, $filters['paged']);
        $direction = $filters['direction'] === 'asc' ? 'ASC' : 'DESC';
        $order = implode(" {$direction}, ", explode(', ', self::SORT[$filters['sort']])) . " {$direction}";
        $sql = "SELECT d.id, d.booking_id, d.invoice_number, d.issue_date, d.document_type, d.original_document_id, d.status,
                d.original_gross_cents, d.currency, COALESCE(NULLIF({$company}, ''), {$name}, '') customer,
                {$channel} channel, {$mail} mail_status, {$integrity} integrity_status
            {$from} ORDER BY {$order}, d.id {$direction} LIMIT %d OFFSET %d";
        $rows = $wpdb->get_results($wpdb->prepare($sql, array_merge($args, [$filters['size'], ($page - 1) * $filters['size']])), ARRAY_A);
        if ($wpdb->last_error) {
            throw new RuntimeException('Die Archivübersicht konnte nicht geladen werden.');
        }
        return compact('rows', 'totals', 'count', 'page', 'pages');
    }

    private function snapshot(string $column, string $key): string
    {
        return "JSON_UNQUOTE(JSON_EXTRACT(CASE WHEN JSON_VALID(d.{$column}) THEN d.{$column} ELSE '{}' END, '$.{$key}'))";
    }

    public function history(int $id, bool $integrity = false): array
    {
        global $wpdb;
        $table = $wpdb->prefix . ($integrity ? 'krone_invoice_integrity_events' : 'krone_invoice_audit');
        return $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE document_id = %d ORDER BY id DESC", $id), ARRAY_A);
    }

    public function references(array $document): array
    {
        global $wpdb;
        $table = $wpdb->prefix . 'krone_invoice_documents';
        if (in_array($document['document_type'], ['deposit', 'final'], true)) {
            return $wpdb->get_results($wpdb->prepare(
                "SELECT id, invoice_number, document_type, original_document_id, status, currency, original_gross_cents, pdf_relative_path
                 FROM {$table} WHERE booking_id = %d AND document_type IN ('deposit','final') AND id <> %d ORDER BY id",
                $document['booking_id'], $document['id']
            ), ARRAY_A);
        }
        $root = (int) ($document['original_document_id'] ?: $document['id']);
        return $wpdb->get_results($wpdb->prepare(
            "SELECT id, invoice_number, document_type, original_document_id, status, currency, original_gross_cents, pdf_relative_path FROM {$table}
             WHERE (id = %d OR original_document_id = %d) AND id <> %d ORDER BY id",
            $root, $root, $document['id']
        ), ARRAY_A);
    }
}
