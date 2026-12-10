<?php

declare(strict_types=1);

require_once __DIR__ . '/class-invoice-store.php';
require_once __DIR__ . '/class-invoice-pdf.php';
require_once __DIR__ . '/class-invoice-integrity.php';

final class Krone_Invoice_Issuer
{
    private $store;
    private $pdf;
    private $integrity;

    public function __construct(?Krone_Invoice_Store $store = null)
    {
        $this->store = $store ?: new Krone_Invoice_Store();
        $this->pdf = new Krone_Invoice_Pdf();
        $this->integrity = new Krone_Invoice_Integrity($this->store);
    }

    public function issueBooking(int $bookingId): array
    {
        $this->guard();
        if ($bookingId <= 0) throw new DomainException('Ungültige VikBooking-Buchungsnummer.');
        $existing = $this->store->findIssuedByBooking($bookingId);
        if ($existing) return ['status' => 'issued', 'document' => $existing, 'repeated' => true];

        $draft = (new Krone_Accounting_Booking_Draft())->read($bookingId, new Krone_Accounting_Rules());
        if (($draft['status'] ?? '') !== 'calculated' || !is_array($draft['totals'] ?? null)) {
            throw new DomainException('Nicht bestätigte oder fehlerhafte steuerliche Buchungsdaten blockieren die Ausstellung.');
        }
        return $this->issueDraft($draft, ['customer' => $this->customerSnapshot($bookingId)]);
    }

    public function issueDraft(array $draft, array $meta = []): array
    {
        $this->guard();
        if (($draft['status'] ?? '') !== 'calculated' || !is_array($draft['totals'] ?? null)) {
            throw new DomainException('Nicht bestätigte steuerliche Abrechnungsfälle dürfen nicht ausgestellt werden.');
        }
        $bookingId = (int) ($draft['booking_id'] ?? 0);
        if ($bookingId <= 0) throw new DomainException('Der synthetische oder reale Beleg benötigt eine positive Buchungs-ID.');

        $existing = $this->store->findIssuedByBooking($bookingId);
        if ($existing) return ['status' => 'issued', 'document' => $existing, 'repeated' => true];

        $lockName = 'krone_invoice_issue_' . $bookingId;
        global $wpdb;
        $lock = (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 10)', $lockName));
        if ($lock !== 1) throw new RuntimeException('Die parallele Rechnungsausstellung ist gesperrt: lock_timeout');

        try {
            $existing = $this->store->findIssuedByBooking($bookingId);
            if ($existing) return ['status' => 'issued', 'document' => $existing, 'repeated' => true];

            $previous = $this->store->findByBooking($bookingId);
            if ($previous && in_array($previous['status'], ['failed', 'rendered_pending_archive', 'number_reserved'], true)) {
                return $this->retry((int) $previous['id']);
            }
            if ($previous) throw new RuntimeException('Für diese Buchung besteht bereits ein nicht wiederholbarer Belegstand.');

            $customer = $meta['customer'] ?? ['name' => 'Lokaler Testkunde', 'address' => 'Synthetische Daten'];
            $this->validateCustomerSnapshot($customer);
            $invoiceDesign = $this->invoiceDesignSnapshot();
            $invoiceDetails = $this->invoiceDetailsSnapshot($draft);
            $snapshot = $draft;
            $snapshot['invoice_design'] = $invoiceDesign;
            $snapshot['invoice_details'] = $invoiceDetails;

            $prefix = $this->prefix();
            $number = $this->store->reserveNumber($prefix);
            $now = gmdate('Y-m-d H:i:s');
            $rooms = array_values($draft['rooms']);
            $serviceFrom = $rooms ? min(array_column($rooms, 'first_date')) : gmdate('Y-m-d');
            $serviceTo = $rooms ? max(array_column($rooms, 'last_date')) : $serviceFrom;
            $totals = $draft['totals'];

            $document = [
                'booking_id' => $bookingId,
                'booking_revision' => (string) ($draft['booking_revision'] ?? hash('sha256', wp_json_encode($draft))),
                'document_type' => 'invoice',
                'status' => 'number_reserved',
                'invoice_number' => $number['number'],
                'invoice_number_prefix' => $prefix,
                'invoice_number_value' => $number['value'],
                'issue_date' => wp_date('Y-m-d'),
                'service_from' => $serviceFrom,
                'service_to' => $serviceTo,
                'currency' => (string) $draft['currency'],
                'rule_version' => (string) $draft['rule']['version'],
                'rule_valid_from' => (string) $draft['rule']['valid_from'],
                'original_gross_cents' => (int) $draft['original_gross'],
                'net_cents' => (int) $totals['net'],
                'tax_cents' => (int) $totals['tax'],
                'booking_gross_cents' => (int) $draft['original_gross'],
                'customer_snapshot' => wp_json_encode($customer),
                'draft_snapshot' => wp_json_encode($snapshot),
                'positions_snapshot' => wp_json_encode($draft['positions']),
                'tax_snapshot' => wp_json_encode($totals['rates']),
                'pdf_relative_path' => null,
                'pdf_sha256' => null,
                'pdf_bytes' => null,
                'pdf_generated_at' => null,
                'original_document_id' => null,
                'failure_code' => null,
                'failure_message' => null,
                'attempt_count' => 1,
                'created_by' => get_current_user_id(),
                'created_at' => $now,
                'finalized_at' => null,
                'updated_at' => $now,
            ];

            $documentId = $this->store->insertDocument($document);
            $this->store->insertPositions($documentId, $draft['positions']);
            $this->store->insertTaxGroups($documentId, $totals['rates']);
            $this->store->audit($documentId, $bookingId, 'number_assigned', 'Lokale Testnummer reserviert.');
            $document['id'] = $documentId;

            $this->store->updateDocument($documentId, ['status' => 'rendered_pending_archive', 'updated_at' => gmdate('Y-m-d H:i:s')]);
            $this->store->audit($documentId, $bookingId, 'render_started');

            $tempDir = trailingslashit(WP_CONTENT_DIR) . 'krone-invoice-tmp';
            wp_mkdir_p($tempDir);
            $temp = $tempDir . '/' . uniqid('krone-', true) . '.pdf';
            $this->pdf->render($document, $draft['positions'], $this->taxGroupRows($totals['rates']), $temp);

            $archived = $this->integrity->archive($document, $temp);
            $now = gmdate('Y-m-d H:i:s');
            $this->store->updateDocument($documentId, [
                'status' => 'issued',
                'pdf_relative_path' => $archived['relative'],
                'pdf_sha256' => $archived['sha256'],
                'pdf_bytes' => $archived['bytes'],
                'pdf_generated_at' => $now,
                'finalized_at' => $now,
                'updated_at' => $now,
            ]);
            $issued = $this->store->byId($documentId);
            $check = $this->integrity->check($issued);
            if (($check['result'] ?? '') !== 'ok') {
                throw new RuntimeException('Integritätsprüfung nach Archivierung fehlgeschlagen.');
            }
            $this->store->audit($documentId, $bookingId, 'issued', 'Beleg festgeschrieben.');
            return ['status' => 'issued', 'document' => $issued, 'repeated' => false];
        } catch (Throwable $exception) {
            if (isset($documentId)) {
                $this->store->updateDocument($documentId, [
                    'status' => 'failed',
                    'failure_code' => $this->errorCode($exception),
                    'failure_message' => $exception->getMessage(),
                    'updated_at' => gmdate('Y-m-d H:i:s'),
                ]);
                $this->store->audit($documentId, $bookingId, 'failed', $exception->getMessage());
            }
            throw $exception;
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lockName));
        }
    }

    public function retry(int $documentId): array
    {
        $this->guard();
        $document = $this->store->byId($documentId);
        if (!$document) throw new DomainException('Belegdatensatz nicht gefunden.');
        if ($document['status'] === 'issued') return ['status' => 'issued', 'document' => $document, 'repeated' => true];
        if (!in_array($document['status'], ['failed', 'rendered_pending_archive', 'number_reserved'], true)) throw new DomainException('Dieser Belegstatus erlaubt keinen Wiederanlauf.');

        $positions = $this->store->positions($documentId);
        $taxRows = $this->store->taxGroups($documentId);
        $taxGroups = [];
        foreach ($taxRows as $row) $taxGroups[] = $row;

        if (!empty($document['pdf_relative_path']) && is_array($check = $this->integrity->check($document))) {
            if (($check['result'] ?? '') === 'ok') {
                $this->store->updateDocument($documentId, ['status' => 'issued', 'failure_code' => null, 'failure_message' => null, 'updated_at' => gmdate('Y-m-d H:i:s')]);
                $document = $this->store->byId($documentId);
                return ['status' => 'issued', 'document' => $document, 'repeated' => true];
            }
        }

        $tempDir = trailingslashit(WP_CONTENT_DIR) . 'krone-invoice-tmp';
        wp_mkdir_p($tempDir);
        $temp = $tempDir . '/' . uniqid('krone-retry-', true) . '.pdf';
        try {
            $this->pdf->render($document, $positions, $taxGroups, $temp);
            $archived = $this->integrity->archive($document, $temp);
            $now = gmdate('Y-m-d H:i:s');
            $this->store->updateDocument($documentId, [
                'status' => 'issued', 'pdf_relative_path' => $archived['relative'], 'pdf_sha256' => $archived['sha256'],
                'pdf_bytes' => $archived['bytes'], 'pdf_generated_at' => $now, 'finalized_at' => $now,
                'failure_code' => null, 'failure_message' => null, 'updated_at' => $now,
            ]);
            $document = $this->store->byId($documentId);
            $check = $this->integrity->check($document);
            if (($check['result'] ?? '') !== 'ok') throw new RuntimeException('Integritätsprüfung beim Wiederanlauf fehlgeschlagen.');
            $this->store->audit($documentId, (int) $document['booking_id'], 'retry', 'Beleg erfolgreich wiederholt.');
            return ['status' => 'issued', 'document' => $document, 'repeated' => true];
        } catch (Throwable $exception) {
            $this->store->updateDocument($documentId, ['status' => 'failed', 'failure_code' => $this->errorCode($exception), 'failure_message' => $exception->getMessage(), 'updated_at' => gmdate('Y-m-d H:i:s')]);
            $this->store->audit($documentId, (int) $document['booking_id'], 'failed', $exception->getMessage());
            throw $exception;
        }
    }

    private function guard(): void
    {
        if (wp_get_environment_type() !== 'local') throw new DomainException('Phase 3a erlaubt ausschließlich die lokale Umgebung.');
        if (!defined('KRONE_ACCOUNTING_ISOLATED_TEST') || KRONE_ACCOUNTING_ISOLATED_TEST !== true) {
            throw new DomainException('Lokales Testisolationskennzeichen fehlt.');
        }
    }

    private function prefix(): string
    {
        $prefix = defined('KRONE_ACCOUNTING_TEST_NUMBER_PREFIX') ? (string) KRONE_ACCOUNTING_TEST_NUMBER_PREFIX : 'TST-2026';
        if (!preg_match('/^[A-Z0-9._-]{1,32}$/D', $prefix)) throw new DomainException('Ungültiger lokaler Testnummern-Prefix.');
        return $prefix;
    }

    private function taxGroupRows(array $rates): array
    {
        $rows = [];
        foreach ($rates as $rate => $group) {
            $rows[] = ['tax_rate_basis_points' => (int) $rate, 'net_cents' => (int) $group['net'], 'tax_cents' => (int) $group['tax'], 'gross_cents' => (int) $group['gross']];
        }
        return $rows;
    }

    private function customerSnapshot(int $bookingId): array
    {
        global $wpdb;
        $table = $wpdb->prefix . 'vikbooking_orders';
        $custdata = $wpdb->get_var($wpdb->prepare("SELECT custdata FROM {$table} WHERE id = %d", $bookingId));
        $data = is_string($custdata) ? json_decode($custdata, true) : null;
        if (!is_array($data)) $data = [];

        $nativeCustomer = [];
        if (class_exists('VikBooking') && method_exists('VikBooking', 'getCPinInstance')) {
            $customerProvider = VikBooking::getCPinInstance();
            if (is_object($customerProvider) && method_exists($customerProvider, 'getCustomerFromBooking')) {
                $nativeCustomer = $customerProvider->getCustomerFromBooking($bookingId);
                if (!is_array($nativeCustomer)) $nativeCustomer = [];
            }
        }

        $name = trim(implode(' ', array_filter([
            (string) ($nativeCustomer['first_name'] ?? $data['custname'] ?? ''),
            (string) ($nativeCustomer['last_name'] ?? $data['custlastname'] ?? ''),
        ])));
        $address = trim((string) ($nativeCustomer['address'] ?? $data['custaddress'] ?? ''));
        if ($address === '' && is_string($custdata)) $address = trim($custdata);

        return [
            'name' => $name,
            'company' => (string) ($nativeCustomer['company'] ?? $data['company'] ?? ''),
            'address' => $address,
            'zip' => (string) ($nativeCustomer['zip'] ?? $data['zip'] ?? ''),
            'city' => (string) ($nativeCustomer['city'] ?? $data['city'] ?? ''),
            'country' => (string) ($nativeCustomer['country_name'] ?? $nativeCustomer['country'] ?? $data['country'] ?? ''),
            'vat_number' => (string) ($nativeCustomer['vat'] ?? $nativeCustomer['vat_number'] ?? $data['vat_number'] ?? ''),
        ];
    }

    private function validateCustomerSnapshot($customer): void
    {
        if (!is_array($customer)) {
            throw new DomainException('Der Rechnungsempfänger-Snapshot ist ungültig.');
        }

        $hasRecipient = trim((string) ($customer['name'] ?? '')) !== ''
            || trim((string) ($customer['company'] ?? '')) !== '';
        $hasAddress = trim((string) ($customer['address'] ?? '')) !== ''
            || (trim((string) ($customer['zip'] ?? '')) !== '' && trim((string) ($customer['city'] ?? '')) !== '');
        if (!$hasRecipient || !$hasAddress) {
            throw new DomainException('Name/Firma und Kundenanschrift fehlen; die Rechnung wird nicht nummeriert.');
        }
    }

    private function invoiceDesignSnapshot(): array
    {
        global $wpdb;
        $configTable = $wpdb->prefix . 'vikbooking_config';
        $rows = $wpdb->get_results(
            "SELECT param, setting FROM {$configTable} WHERE param IN ('sitelogo', 'invcompanyinfo')",
            ARRAY_A
        );
        if (!is_array($rows) || $wpdb->last_error !== '') {
            throw new RuntimeException('VikBooking-Rechnungseinstellungen konnten nicht gelesen werden: ' . $wpdb->last_error);
        }

        $config = [];
        foreach ($rows as $row) {
            $config[(string) $row['param']] = (string) $row['setting'];
        }
        $logoName = basename(str_replace('\\', '/', $config['sitelogo'] ?? ''));
        $companyInfo = trim($config['invcompanyinfo'] ?? '');
        if ($logoName === '' || $companyInfo === '') {
            throw new RuntimeException('VikBooking-Logo oder Firmenkopf ist nicht konfiguriert.');
        }

        $logoRelativePath = 'vikbooking/admin/resources/' . $logoName;
        $logoPath = WP_PLUGIN_DIR . '/' . $logoRelativePath;
        $templatePath = WP_PLUGIN_DIR . '/vikbooking/site/helpers/invoices/invoice_tmpl.php';
        $logoRealPath = realpath($logoPath);
        $templateRealPath = realpath($templatePath);
        if ($logoRealPath === false || !is_file($logoRealPath) || !is_readable($logoRealPath)
            || $templateRealPath === false || !is_file($templateRealPath) || !is_readable($templateRealPath)) {
            throw new RuntimeException('Die native VikBooking-Rechnungsvorlage oder ihr Logo ist nicht lesbar.');
        }

        $logoHash = hash_file('sha256', $logoRealPath);
        $templateHash = hash_file('sha256', $templateRealPath);
        if (!is_string($logoHash) || !is_string($templateHash)) {
            throw new RuntimeException('Die native Rechnungsvorlage konnte nicht vollständig gehasht werden.');
        }

        return [
            'version' => 'krone-native-v1.0',
            'source_template' => 'vikbooking/site/helpers/invoices/invoice_tmpl.php',
            'source_template_sha256' => $templateHash,
            'logo_relative_path' => $logoRelativePath,
            'logo_sha256' => $logoHash,
            'company_info' => $companyInfo,
            'currency_position' => 'after',
            'date_format' => 'd.m.Y',
            'locale' => 'de_DE',
            'page' => [
                'orientation' => 'P',
                'format' => 'A4',
                'margin_left_mm' => 10,
                'margin_top_mm' => 10,
                'margin_right_mm' => 10,
                'margin_bottom_mm' => 25,
            ],
            'colors' => [
                'primary' => '#22485d',
                'table_header' => '#ece2c2',
                'panel' => '#fbfbfb',
                'footer' => '#eeeeee',
            ],
            'footer' => [
                'business' => ['Gasthaus Zur Krone', 'Aschaffenburger Str. 33', '63857 Waldaschaff'],
                'contact' => ['Kontakt', 'Telefon: 06095/9939951', 'E-Mail: hotel@zur-krone-waldaschaff.de'],
                'operator' => ['BZ Bau und Gastro GmbH', 'USt-IdNr.: DE221544146'],
            ],
        ];
    }

    private function invoiceDetailsSnapshot(array $draft): array
    {
        global $wpdb;
        $rooms = $draft['rooms'] ?? [];
        $roomTypeIds = [];
        foreach ($rooms as $room) {
            if (empty($room['room_name']) && !empty($room['room_id'])) {
                $roomTypeIds[] = (int) $room['room_id'];
            }
        }
        $roomTypeIds = array_values(array_unique(array_filter($roomTypeIds)));
        $roomNames = [];
        if ($roomTypeIds) {
            $table = $wpdb->prefix . 'vikbooking_rooms';
            $placeholders = implode(',', array_fill(0, count($roomTypeIds), '%d'));
            $query = $wpdb->prepare("SELECT id, name FROM {$table} WHERE id IN ({$placeholders})", $roomTypeIds);
            $rows = $wpdb->get_results($query, ARRAY_A);
            if (!is_array($rows) || $wpdb->last_error !== '') {
                throw new RuntimeException('Zimmerbezeichnungen konnten nicht aus VikBooking gelesen werden: ' . $wpdb->last_error);
            }
            foreach ($rows as $row) {
                $roomNames[(string) $row['id']] = (string) $row['name'];
            }
        }

        $snapshotRooms = [];
        foreach ($rooms as $id => $room) {
            $typeId = (string) ($room['room_id'] ?? '');
            $name = trim((string) ($room['room_name'] ?? $roomNames[$typeId] ?? ''));
            if ($name === '') {
                throw new DomainException('Die Zimmerbezeichnung fehlt; die Rechnung wird nicht nummeriert.');
            }
            $snapshotRooms[(string) $id] = [
                'name' => $name,
                'guests' => (int) ($room['guests'] ?? 0),
                'nights' => (int) ($room['nights'] ?? 0),
                'first_date' => (string) ($room['first_date'] ?? ''),
                'last_date' => (string) ($room['last_date'] ?? ''),
            ];
        }

        $allGuests = array_sum(array_column($snapshotRooms, 'guests'));
        $allNights = $snapshotRooms ? max(array_column($snapshotRooms, 'nights')) : 0;
        $serviceFrom = $snapshotRooms ? min(array_column($snapshotRooms, 'first_date')) : '';
        $serviceTo = $snapshotRooms ? max(array_column($snapshotRooms, 'last_date')) : '';

        return [
            'rooms' => $snapshotRooms,
            'guests' => $allGuests,
            'nights' => $allNights,
            'service_from' => $serviceFrom,
            'service_to' => $serviceTo,
        ];
    }

    private function errorCode(Throwable $exception): string
    {
        $message = strtolower($exception->getMessage());
        if (strpos($message, 'tcpdf') !== false || strpos($message, 'pdf') !== false) return 'pdf_render_failed';
        if (strpos($message, 'archiv') !== false) return 'archive_write_failed';
        if (strpos($message, 'integrität') !== false) return 'integrity_failed';
        if (strpos($message, 'nummer') !== false) return 'number_counter_locked';
        return 'database_commit_failed';
    }
}
