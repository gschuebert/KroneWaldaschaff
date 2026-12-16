<?php

declare(strict_types=1);

require_once __DIR__ . '/class-invoice-store.php';
require_once __DIR__ . '/class-mail-recipient.php';
require_once __DIR__ . '/class-native-services.php';
require_once __DIR__ . '/class-invoice-pdf.php';
require_once __DIR__ . '/class-invoice-integrity.php';

require_once __DIR__ . '/class-invoice-correction.php';
require_once __DIR__ . '/class-invoice-correction-case.php';

require_once __DIR__ . '/class-invoice-advance.php';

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

    public function issueBooking(int $bookingId, ?string $expectedRevision = null, ?array $generator = null): array
    {
        $this->guard();
        if ($bookingId <= 0) throw new DomainException('Ungültige VikBooking-Buchungsnummer.');
        $existing = $this->activeInvoiceForIssue($bookingId);
        if ($existing) return ['status' => 'issued', 'document' => $existing, 'repeated' => true];

        $draft = (new Krone_Accounting_Booking_Draft())->read($bookingId, new Krone_Accounting_Rules());
        if ($expectedRevision !== null && $expectedRevision !== $draft['booking_revision']) {
            throw new DomainException('Buchung seit der Vorschau geändert. Bitte erneut prüfen.');
        }
        if (($draft['status'] ?? '') !== 'calculated' || !is_array($draft['totals'] ?? null)) {
            throw new DomainException('Ausstellung gesperrt. ' . implode(', ', $draft['issues']));
        }
        return $this->issueDraft($draft, ['customer' => $this->customerSnapshot($bookingId)],$generator);
    }

    public function issueDraft(array $draft, array $meta = [], ?array $generator = null): array
    {
        $this->guard();
        if (isset($draft['advance']) || isset($draft['correction']) || isset($draft['cancellation'])
            || ($draft['document_type'] ?? 'invoice') !== 'invoice') {
            throw new DomainException('Sonderbeleg im Standardpfad gesperrt.');
        }
        if (($draft['status'] ?? '') !== 'calculated' || !is_array($draft['totals'] ?? null)) {
            throw new DomainException('Nicht bestätigte steuerliche Abrechnungsfälle dürfen nicht ausgestellt werden.');
        }
        $bookingId = (int) ($draft['booking_id'] ?? 0);
        if ($bookingId <= 0) throw new DomainException('Der synthetische oder reale Beleg benötigt eine positive Buchungs-ID.');

        $existing = $this->activeInvoiceForIssue($bookingId);
        if ($existing) return ['status' => 'issued', 'document' => $existing, 'repeated' => true];

        $lockName = 'krone_invoice_issue_' . $bookingId;
        global $wpdb;
        $lock = (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 10)', $lockName));
        if ($lock !== 1) throw new RuntimeException('Die parallele Rechnungsausstellung ist gesperrt: lock_timeout');

        try {
            $existing = $this->activeInvoiceForIssue($bookingId);
            if ($existing) return ['status' => 'issued', 'document' => $existing, 'repeated' => true];

            $this->checkNativeDraft($draft);
            Krone_Production::preflight($draft,$generator);
            $previous = $this->store->findByBooking($bookingId);
            if ($previous && in_array($previous['status'], ['failed', 'rendered_pending_archive', 'number_reserved'], true)) {
                return $this->retry((int) $previous['id']);
            }
            if ($previous) throw new RuntimeException('Für diese Buchung besteht bereits ein nicht wiederholbarer Belegstand.');

            if (Krone_Accounting_Profile::live() && empty($meta['customer'])) throw new DomainException('Rechnungsempfänger fehlt.');
            $customer = $meta['customer'] ?? ['name' => 'Lokaler Testkunde', 'address' => 'Synthetische Daten'];
            $this->validateCustomerSnapshot($customer);
            $invoiceDesign = $this->invoiceDesignSnapshot();
            $invoiceDetails = $this->invoiceDetailsSnapshot($draft);
            $snapshot = $draft;
            $snapshot['invoice_design'] = $invoiceDesign;
            $snapshot['invoice_details'] = $invoiceDetails;
            $snapshot['issuance_mode'] = Krone_Accounting_Profile::mode();
            if (!empty($draft['payment_review']['stripe_sandbox'])) $snapshot['stripe_sandbox']=true;
            if (Krone_Invoice_Automation::generating() && Krone_Payment_Review::active()) {
                $settings=(new Krone_Invoice_Generator($this->store))->settings();
                if ($settings['queue_handoff']!=='disabled') $snapshot['cron_handoff']=hash('sha256',serialize($settings));
            }
            if (Krone_Accounting_Profile::mode()!=='regression') {
                $snapshot['recipient_binding']=Krone_Mail_Recipient::binding($bookingId);
            }

            $this->guard();
            if ($wpdb->query('START TRANSACTION')===false) throw new RuntimeException('Reservierung gesperrt.');
            $reserving=true;
            $number = $this->reserveFor('invoice',$bookingId,!empty($snapshot['stripe_sandbox']));
            $prefix = $number['prefix'];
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
            Krone_Payment_Review::bind($bookingId, $documentId);
            $this->store->insertPositions($documentId, $draft['positions']);
            $this->store->insertTaxGroups($documentId, $totals['rates']);
            $this->store->audit($documentId, $bookingId, 'number_assigned', $number['number']);
            if ($wpdb->query('COMMIT')===false) throw new RuntimeException('Reservierung nicht abgeschlossen.');
            $reserving=false;
            $document['id'] = $documentId;

            if (Krone_Accounting_Profile::cliTest()) do_action('krone_test_issue_checkpoint','reserved',$documentId);
            $this->store->updateDocument($documentId, ['status' => 'rendered_pending_archive', 'updated_at' => gmdate('Y-m-d H:i:s')]);
            $this->store->audit($documentId, $bookingId, 'render_started');

            $temp = $this->integrity->directory('pending') . '/' . bin2hex(random_bytes(16)) . '.pdf';
            $this->pdf->render($document, $draft['positions'], $this->taxGroupRows($totals['rates']), $temp);
            if (Krone_Accounting_Profile::cliTest()) do_action('krone_test_issue_checkpoint','pdf',$documentId);

            $this->checkNativeDraft($draft);
            $this->assertNoNative($bookingId,$number['number']);
            $archived = $this->integrity->archive($document, $temp);
            $now = gmdate('Y-m-d H:i:s');
            $this->guard();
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
            if (!empty($reserving)) {
                $wpdb->query('ROLLBACK');
            } elseif (isset($documentId)) {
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
            if (isset($temp) && is_file($temp)) @unlink($temp);
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lockName));
        }
    }

    private function assertNoNative(int $booking,string $number=''): void
    {
        if (Krone_Production::nativeConflict($booking,$number)) throw new DomainException('Native VikBooking-Rechnung oder Nummer vorhanden.');
    }

    private function reserveFor(string $type,int $booking,bool $sandbox=false): array
    {
        $this->assertNoNative($booking);
        if (Krone_Accounting_Profile::mode()==='production') {
            return $this->store->reservePlanned(Krone_Production::plan(),$type,(int)wp_date('Y'),$booking,$sandbox);
        }
        $prefix=['invoice'=>$this->prefix(),'cancellation'=>Krone_Invoice_Correction::PREFIX,'replacement'=>'TST-ERSATZ'][$type];
        $number=$this->store->reserveNumber($prefix,false);
        $this->assertNoNative($booking,$number['number']);
        return $number;
    }

    private function checkNativeDraft(array $draft, bool $recovery = false): void
    {
        global $wpdb;
        $bookingId = (int) $draft['booking_id'];
        if (!isset($draft['native_services'])) {
            Krone_Payment_Review::guard([]);
            // Legacy isolated calculation fixtures have no VBO booking.
            $exists = $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$wpdb->prefix}vikbooking_ordersrooms WHERE idorder=%d LIMIT 1", $bookingId
            ));
            if ($wpdb->last_error || $exists !== null) throw new DomainException('VBO-Leistungen bitte neu einlesen.');
            return;
        }
        unset($draft['test_mode']);
        $fresh = (new Krone_Accounting_Booking_Draft())->read($bookingId, new Krone_Accounting_Rules());
        if ($recovery && Krone_Payment_Review::active() && isset($draft['payment_review'])) {
            // A renewed audit may release the exact same frozen service and payment state.
            Krone_Payment_Review::guard($fresh);
            foreach (['hash','confirmed','due','reference'] as $field) {
                if ($draft['payment_review'][$field] !== $fresh['payment_review'][$field]) {
                    throw new DomainException('Zahlungsstand seit Reservierung geändert.');
                }
            }
            $draft['payment_review'] = $fresh['payment_review'];
            $draft['booking_revision'] = $fresh['booking_revision'];
        }
        if ($fresh !== $draft) throw new DomainException('Buchung oder Leistungen seit der Vorschau geändert.');
        Krone_Payment_Review::guard($fresh);
    }

    private function activeInvoiceForIssue(int $bookingId): ?array
    {
        $case = $this->store->correctionCase($bookingId);
        if ($case && $case['state'] === 'issued' && $case['replacement_id']) {
            return $this->store->byId((int) $case['replacement_id']);
        }
        $block = Krone_Accounting_Profile::standardBlock($this->store, $bookingId);
        if ($block !== '') {
            throw new DomainException($block . '. Reguläre Ausstellung gesperrt.');
        }
        $issued = $this->store->findIssuedByBooking($bookingId);
        if ($issued) Krone_Native_Services::assertUnchanged($issued);
        return $issued;
    }

    public function previewAdvance(int $bookingId, string $kind, array $request, bool $lock = false): array
    {
        Krone_Accounting_Profile::check('deposit');
        $service = new Krone_Invoice_Advance($this->store);
        $source = $service->source($bookingId, $lock);
        $draft = (new Krone_Accounting_Booking_Draft())->read($bookingId, new Krone_Accounting_Rules());
        $preview = $service->preview($bookingId, $kind, $request, $draft, $source);
        $customer = $this->customerSnapshot($bookingId);
        $this->validateCustomerSnapshot($customer);
        if ($preview['documents']) {
            $first = $this->store->byId((int) $preview['documents'][0]);
            $savedCustomer = json_decode($first['customer_snapshot'], true, 512, JSON_THROW_ON_ERROR);
            if ($savedCustomer !== array_intersect_key($customer, $savedCustomer)) {
                throw new DomainException('Der Rechnungsempfänger hat sich seit der ersten Anzahlung geändert.');
            }
        }
        $preview['customer'] = $customer;
        $preview['profile'] = Krone_Accounting_Profile::name();
        $preview['hash'] = hash('sha256', serialize($preview));
        return $preview;
    }

    public function issueAdvance(int $bookingId, string $kind, array $request, string $hash): array
    {
        Krone_Accounting_Profile::check('deposit');
        Krone_Invoice_Correction_Case::authorize();
        return $this->withBookingLock($bookingId, function () use ($bookingId, $kind, $request, $hash) {
            $service = new Krone_Invoice_Advance($this->store);
            ksort($request);
            foreach ($this->store->advanceDocuments($bookingId) as $doc) {
                $saved = $service->snapshot($doc);
                if ($doc['document_type'] === $kind && $saved['request'] === $request && hash_equals($saved['hash'], $hash)) {
                    return $this->completeAdvance((int) $doc['id']);
                }
            }
            $id = $this->correctionTransaction(function () use ($bookingId, $kind, $request, $hash) {
                $preview = $this->previewAdvance($bookingId, $kind, $request, true);
                if (!hash_equals($preview['hash'], $hash)) {
                    throw new DomainException('Die Vorschau ist veraltet. Bitte erneut prüfen.');
                }
                return ['id' => $this->reserveAdvance($bookingId, $kind, $preview)];
            })['id'];
            return $this->completeAdvance($id);
        });
    }

    private function reserveAdvance(int $bookingId, string $kind, array $preview): int
    {
        $draft = $preview['draft'];
        $draft['invoice_details'] = $this->invoiceDetailsSnapshot($draft);
        $draft['invoice_design'] = $this->invoiceDesignSnapshot();
        $draft['positions'] = $preview['positions'];
        $draft['totals'] = $preview['totals'];
        unset($draft['totals_before_adjustments']);
        $draft['original_gross'] = $preview['totals']['gross'];
        $draft['advance'] = array_diff_key($preview, array_flip(['draft', 'positions', 'customer']));
        $number = $this->store->reserveNumber($kind === 'deposit' ? 'TST-ANZ' : 'TST-SCHLUSS', false);
        $totals = $preview['totals'];
        $now = gmdate('Y-m-d H:i:s');
        $actor = get_current_user_id();
        $id = $this->store->insertDocument([
            'booking_id' => $bookingId, 'booking_revision' => (string) $draft['booking_revision'],
            'document_type' => $kind, 'status' => 'number_reserved',
            'invoice_number' => $number['number'], 'invoice_number_prefix' => $number['prefix'],
            'invoice_number_value' => $number['value'], 'issue_date' => $preview['date'],
            'service_from' => $preview['revision']['from'], 'service_to' => $preview['revision']['to'],
            'currency' => 'EUR', 'rule_version' => (string) $draft['rule']['version'], 'rule_valid_from' => (string) $draft['rule']['valid_from'],
            'original_gross_cents' => $totals['gross'], 'net_cents' => $totals['net'], 'tax_cents' => $totals['tax'],
            'booking_gross_cents' => $preview['draft']['original_gross'],
            'customer_snapshot' => wp_json_encode($preview['customer'], JSON_THROW_ON_ERROR),
            'draft_snapshot' => wp_json_encode($draft, JSON_THROW_ON_ERROR),
            'positions_snapshot' => wp_json_encode($preview['positions'], JSON_THROW_ON_ERROR),
            'tax_snapshot' => wp_json_encode($totals['rates'], JSON_THROW_ON_ERROR),
            'attempt_count' => 1, 'created_by' => $actor, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->store->insertPositions($id, $preview['positions']);
        $this->store->insertTaxGroups($id, $totals['rates']);
        foreach ($preview['documents'] as $related) {
            $this->store->addCancellationRelation($id, (int) $related, $actor, $now, $kind === 'final' ? 'settles_deposit' : 'follows_deposit');
        }
        $this->store->audit($id, $bookingId, 'advance_approved', $preview['hash'], $actor);
        return $id;
    }

    private function completeAdvance(int $id): array
    {
        Krone_Accounting_Profile::check('deposit');
        $document = $this->store->byId($id);
        if ($document['status'] === 'issued') {
            return $document;
        }
        $booking = (int) $document['booking_id'];
        $service = new Krone_Invoice_Advance($this->store);
        $saved = $service->snapshot($document);
        try {
            do_action('krone_advance_checkpoint', 'reserved', $id);
            $this->archiveCorrectionCandidate($id);
            do_action('krone_advance_checkpoint', 'pdf_ready', $id);
            do_action('krone_advance_checkpoint', 'before_commit', $id);
            return $this->correctionTransaction(function () use ($booking, $document, $id, $service, $saved) {
                $source = $service->source($booking, true);
                if (!hash_equals($saved['source_hash'], $source['hash'])
                    || !$this->matchesFrozenCustomer($document, $booking)) {
                    throw new DomainException('Buchungs-, Empfänger- oder Zahlungsdaten haben sich geändert. Manuelle Klärung erforderlich.');
                }
                $now = gmdate('Y-m-d H:i:s');
                $this->store->updateDocument($id, [
                    'status' => 'issued', 'updated_at' => $now, 'finalized_at' => $now, 'failure_message' => null,
                ]);
                $this->store->audit($id, $booking, 'advance_issued', '', get_current_user_id());
                return $this->store->byId($id);
            });
        } catch (Throwable $error) {
            $this->store->updateDocument($id, ['failure_message' => $error->getMessage()]);
            throw $error;
        }
    }

    public function advancePayment(int $bookingId, array $request): array
    {
        Krone_Accounting_Profile::check('advance_payment');
        Krone_Invoice_Correction_Case::authorize();
        return $this->withBookingLock($bookingId, function () use ($bookingId, $request) {
            return $this->correctionTransaction(function () use ($bookingId, $request) {
                global $wpdb;
                $service = new Krone_Invoice_Advance($this->store);
                $source = $service->source($bookingId, true);
                $docs = $this->store->advanceDocuments($bookingId);
                if (!$docs || $source['booking']['status'] !== 'confirmed') {
                    throw new DomainException('Die Zahlungszuordnung benötigt eine offene Anzahlungsbelegkette.');
                }
                foreach ($docs as $doc) {
                    if ($doc['status'] !== 'issued' || $doc['document_type'] === 'final') {
                        throw new DomainException('Ein reservierter Beleg oder eine Schlussrechnung sperrt Zahlungsänderungen.');
                    }
                }
                $id = $service->integer($request['payment'] ?? '0', 0, PHP_INT_MAX);
                $actor = get_current_user_id();
                $now = gmdate('Y-m-d H:i:s');
                if (!$id) {
                    $reference = $request['reference'] ?? '';
                    $day = $request['paid_on'] ?? '';
                    $date = preg_match('/^\d{4}-\d{2}-\d{2}$/D', $day) ? DateTimeImmutable::createFromFormat('!Y-m-d', $day) : false;
                    $amount = $service->integer($request['amount'] ?? '', 1, 100000000);
                    if (!preg_match('/^TST-[A-Za-z0-9._-]{4,76}$/D', $reference) || !$date
                        || $date->format('Y-m-d') !== $day || $day > wp_date('Y-m-d')) {
                        throw new DomainException('Gültige TST-Zahlungsreferenz und tatsächliches synthetisches Eingangsdatum angeben.');
                    }
                    $table = $wpdb->prefix . Krone_Payment_Review::registerName();
                    if ($wpdb->query($wpdb->prepare(
                        "INSERT INTO {$table} (reference, booking_id, original_id, amount_cents, currency, paid_on, source, status, confirmed_by, confirmed_at)
                         VALUES (%s, %d, 0, %d, 'EUR', %s, 'synthetic-admin', 'confirmed', %d, %s)
                         ON DUPLICATE KEY UPDATE id = id",
                        $reference, $bookingId, $amount, $day, $actor, $now
                    )) !== 1) {
                        throw new DomainException('Die Zahlungsreferenz ist bereits erfasst oder konnte nicht gespeichert werden.');
                    }
                    $id = (int) $wpdb->insert_id;
                    $source['payments'][$id] = ['id' => $id, 'amount_cents' => $amount, 'paid_on' => $day];
                }
                $event = $source['payments'][$id] ?? null;
                if (!$event) {
                    throw new DomainException('Zahlung wurde für diese Buchung nicht gefunden.');
                }
                $target = $service->integer($request['target'] ?? '', 0, PHP_INT_MAX);
                $cents = $service->integer($request['allocated'] ?? (string) $event['amount_cents'], 0, (int) $event['amount_cents']);
                $doc = array_column($docs, null, 'id')[$target] ?? null;
                if ($target && !$doc) {
                    throw new DomainException('Anzahlungsbeleg gehört nicht zu dieser Buchung.');
                }
                $taxes = $doc ? json_decode($doc['tax_snapshot'], true, 512, JSON_THROW_ON_ERROR) : [];
                $rate = !$target ? 0 : (count($taxes) === 1 ? array_key_first($taxes) : $service->integer($request['tax_rate'] ?? '', 0, 10000));
                $checkout = wp_date('Y-m-d', (int) $source['booking']['checkout']);
                if ($cents && ($target ? (!isset($taxes[$rate]) || $event['paid_on'] >= $checkout) : $event['paid_on'] <= $checkout)) {
                    throw new DomainException('Zahlungsdatum oder Steuergruppe passt nicht zur gewählten Zuordnung.');
                }
                $used = $assigned = 0;
                foreach ($service->active($source['revisions']) as $row) {
                    $sameGroup = (int) $row['target_id'] === $target && (int) $row['rate'] === $rate;
                    $samePayment = (int) $row['payment_id'] === $id;
                    if ($sameGroup && $samePayment) continue;
                    if ($samePayment) $used += (int) $row['amount_cents'];
                    if ($sameGroup) $assigned += (int) $row['amount_cents'];
                }
                if ($used + $cents > (int) $event['amount_cents'] || ($target && $assigned + $cents > ($taxes[$rate]['gross'] ?? 0))) {
                    throw new DomainException('Der Zuordnungsbetrag überschreitet Zahlung oder Anzahlungsbeleg.');
                }
                if (!$wpdb->insert($wpdb->prefix . 'krone_invoice_payment_allocations', [
                    'booking_id' => $bookingId, 'payment_id' => $id, 'target_id' => $target, 'rate' => $rate,
                    'amount_cents' => $cents, 'created_by' => $actor, 'created_at' => $now,
                ])) {
                    throw new RuntimeException('Zahlungszuordnung konnte nicht gespeichert werden.');
                }
                return ['payment_id' => $id];
            });
        });
    }

    public function issueCorrectionCase(int $id, string $type, string $reason, string $evidence, array $change, string $hash): array
    {
        Krone_Invoice_Correction_Case::authorize();
        $original = $this->store->byId($id);
        if (!$original) {
            throw new DomainException('Originalrechnung fehlt.');
        }
        return $this->withBookingLock((int) $original['booking_id'], function () use ($id, $type, $reason, $evidence, $change, $hash) {
            $original = $this->store->byId($id);
            $case = $this->store->correctionCase((int) $original['booking_id']);
            if ($case) {
                $confirmed = json_decode($case['snapshot'], true, 512, JSON_THROW_ON_ERROR);
                ksort($change);
                if ((int) $case['original_id'] !== $id || !hash_equals($case['preview_hash'], $hash)
                    || $confirmed['type'] !== $type || $confirmed['reason'] !== $reason || $confirmed['evidence'] !== $evidence
                    || ($confirmed['request'] ?? null) !== $change) {
                    throw new DomainException('Für die Buchung besteht bereits ein anderer Korrekturvorgang.');
                }
                return $this->completeCorrectionCase($case);
            }

            if ($this->integrity->check($original)['result'] !== 'ok') {
                throw new DomainException('Integritätsprüfung der Originalrechnung fehlgeschlagen.');
            }
            $case = $this->correctionTransaction(function () use ($original, $type, $reason, $evidence, $change, $hash) {
                global $wpdb;
                $service = new Krone_Invoice_Correction_Case($this->store);
                $preview = $service->preview($original, $type, $reason, $evidence, $change, true);
                if (!hash_equals($preview['hash'], $hash)) {
                    throw new DomainException('Die Vorschau ist veraltet. Bitte erneut prüfen.');
                }
                $now = gmdate('Y-m-d H:i:s');
                $actor = get_current_user_id();
                $cancellation = $this->reserveCorrectionDocument($original, $preview, null, $actor, $now);
                $replacement = $preview['replacement']
                    ? $this->reserveCorrectionDocument($original, $preview, $cancellation, $actor, $now) : null;
                $case = [
                    'booking_id' => (int) $original['booking_id'], 'original_id' => (int) $original['id'],
                    'cancellation_id' => $cancellation['id'], 'replacement_id' => $replacement['id'] ?? null,
                    'preview_hash' => $hash, 'state' => 'reserved', 'snapshot' => wp_json_encode($preview, JSON_THROW_ON_ERROR),
                    'approved_by' => $actor, 'approved_at' => $now,
                ];
                if (!$wpdb->insert($wpdb->prefix . 'krone_invoice_correction_cases', $case)) {
                    throw new RuntimeException('Korrekturvorgang konnte nicht reserviert werden.');
                }
                $case['id'] = (int) $wpdb->insert_id;
                return $case;
            });
            return $this->completeCorrectionCase($case);
        });
    }

    public function resumeCorrectionCase(int $bookingId): array
    {
        Krone_Invoice_Correction_Case::authorize();
        return $this->withBookingLock($bookingId, function () use ($bookingId) {
            $case = $this->store->correctionCase($bookingId);
            if (!$case) {
                throw new DomainException('Korrekturvorgang fehlt.');
            }
            return $this->completeCorrectionCase($case);
        });
    }

    private function reserveCorrectionDocument(array $original, array $preview, ?array $cancellation, int $actor, string $now): array
    {
        $replacement = $cancellation ? $preview['replacement'] : null;
        $amounts = $replacement ?? $preview['reversal'];
        $totals = $amounts['totals'];
        $taxes = $replacement ? $totals['rates'] : $amounts['taxes'];
        $number = $this->reserveFor($replacement ? 'replacement' : 'cancellation',(int)$original['booking_id'],Krone_Accounting_Profile::sandboxDocument($original));
        $draft = json_decode($original['draft_snapshot'], true, 512, JSON_THROW_ON_ERROR);
        $draft['positions'] = $amounts['positions'];
        $draft['original_gross'] = $totals['gross'];
        $draft['totals'] = $totals + ['rates' => $taxes];
        unset($draft['totals_before_adjustments'], $draft['payment_review']);
        $draft['correction'] = [
            'rule' => $preview['rule'], 'reason' => $preview['reason'], 'evidence' => $preview['evidence'],
            'original_number' => $original['invoice_number'], 'original_issue_date' => $original['issue_date'],
            'original_pdf_sha256' => $original['pdf_sha256'], 'preview_hash' => $preview['hash'],
        ];
        if ($replacement) {
            $draft['invoice_details'] = $replacement['details'];
            $draft['correction']['cancellation_number'] = $cancellation['invoice_number'];
            $draft['correction']['payment'] = array_intersect_key($preview, array_flip(['paid', 'allocated', 'due', 'excess']));
        } else {
            $draft['cancellation'] = $draft['correction'];
        }
        $document = array_replace($original, [
            'document_type' => $replacement ? 'invoice' : 'cancellation', 'status' => 'number_reserved',
            'invoice_number' => $number['number'], 'invoice_number_prefix' => $number['prefix'],
            'invoice_number_value' => $number['value'], 'issue_date' => $preview['issue_date'],
            'service_from' => $replacement['from'] ?? $original['service_from'],
            'service_to' => $replacement['to'] ?? $original['service_to'],
            'original_gross_cents' => $totals['gross'], 'net_cents' => $totals['net'], 'tax_cents' => $totals['tax'],
            'customer_snapshot' => $replacement ? wp_json_encode($replacement['customer'], JSON_THROW_ON_ERROR) : $original['customer_snapshot'],
            'draft_snapshot' => wp_json_encode($draft, JSON_THROW_ON_ERROR),
            'positions_snapshot' => wp_json_encode($amounts['positions'], JSON_THROW_ON_ERROR),
            'tax_snapshot' => wp_json_encode($taxes, JSON_THROW_ON_ERROR),
            'pdf_relative_path' => null, 'pdf_sha256' => null, 'pdf_bytes' => null, 'pdf_generated_at' => null,
            'original_document_id' => $original['id'], 'failure_code' => null, 'failure_message' => null,
            'attempt_count' => 1, 'created_by' => $actor, 'created_at' => $now, 'finalized_at' => null, 'updated_at' => $now,
        ]);
        unset($document['id']);
        $id = $this->store->insertDocument($document);
        $this->store->insertPositions($id, $amounts['positions']);
        $this->store->insertTaxGroups($id, $taxes);
        $this->store->addCancellationRelation($id, (int) $original['id'], $actor, $now, $replacement ? 'replaces' : 'reverses');
        if ($replacement) {
            $this->store->addCancellationRelation($id, (int) $cancellation['id'], $actor, $now, 'follows_cancellation');
        }
        return ['id' => $id, 'invoice_number' => $number['number']];
    }

    private function completeCorrectionCase(array $case): array
    {
        global $wpdb;
        $table = $wpdb->prefix . 'krone_invoice_correction_cases';
        if ($case['state'] === 'issued') {
            return $case;
        }
        $preview = json_decode($case['snapshot'], true, 512, JSON_THROW_ON_ERROR);
        $ids = array_filter([(int) $case['cancellation_id'], (int) $case['replacement_id']]);
        try {
            do_action('krone_correction_case_checkpoint', 'reserved', $case);
            foreach ($ids as $id) {
                $this->archiveCorrectionCandidate($id);
                do_action('krone_correction_case_checkpoint', 'pdf_ready', $case, $id);
            }
            do_action('krone_correction_case_checkpoint', 'before_commit', $case);
            return $this->correctionTransaction(function () use ($case, $preview, $ids, $table) {
                global $wpdb;
                $original = $this->store->byId((int) $case['original_id']);
                foreach ($ids as $candidate) {
                    $this->assertNoNative((int)$original['booking_id'],$this->store->byId($candidate)['invoice_number']);
                }
                (new Krone_Invoice_Correction_Case($this->store))->assertCurrent($original, $preview);
                $now = gmdate('Y-m-d H:i:s');
                foreach ($ids as $id) {
                    $this->store->updateDocument($id, ['status' => 'issued', 'updated_at' => $now, 'finalized_at' => $now]);
                }
                $values = ['state' => 'issued', 'completed_at' => $now, 'last_error' => null];
                if ($wpdb->update($table, $values, ['id' => $case['id']]) !== 1) {
                    throw new RuntimeException('Korrekturvorgang konnte nicht festgeschrieben werden.');
                }
                return array_replace($case, $values);
            });
        } catch (Throwable $error) {
            $wpdb->update($table, ['last_error' => $error->getMessage()], ['id' => $case['id']]);
            throw $error;
        }
    }

    private function archiveCorrectionCandidate(int $id): void
    {
        $document = $this->store->byId($id);
        if (!$document || !in_array($document['status'], ['number_reserved', 'rendered_pending_archive'], true)) {
            throw new RuntimeException('Reservierter Beleg fehlt oder ist nicht im erwarteten Status.');
        }
        $root = $this->integrity->archiveRoot();
        if (!empty($document['pdf_relative_path']) && is_file($root . '/' . $document['pdf_relative_path'])) {
            if ($this->integrity->check($document)['result'] !== 'ok') {
                throw new RuntimeException('Bereits archivierter Korrekturbeleg ist beschädigt.');
            }
            return;
        }

        $pending = $this->integrity->directory('pending');
        $file = $pending . '/' . $document['invoice_number'] . '.pdf';
        if (empty($document['pdf_sha256'])) {
            if (!is_file($file)) {
                $part = $file . '.part';
                try {
                    $positions = json_decode($document['positions_snapshot'], true, 512, JSON_THROW_ON_ERROR);
                    $taxes = json_decode($document['tax_snapshot'], true, 512, JSON_THROW_ON_ERROR);
                    $this->pdf->render($document, $positions, $this->taxGroupRows($taxes), $part);
                    if (!@rename($part, $file)) {
                        throw new RuntimeException('Staging-Datei konnte nicht festgeschrieben werden.');
                    }
                } finally {
                    if (is_file($part)) {
                        @unlink($part);
                    }
                }
            }
            $hash = hash_file('sha256', $file);
            $metadata = [
                'status' => 'rendered_pending_archive', 'pdf_sha256' => $hash, 'pdf_bytes' => filesize($file),
                'pdf_relative_path' => (Krone_Accounting_Profile::mode()==='production' && !Krone_Accounting_Profile::sandboxDocument($document) ? 'production/' : 'test/') . $document['invoice_number'] . '-' . substr($hash, 0, 12) . '.pdf',
                'pdf_generated_at' => gmdate('Y-m-d H:i:s'),
            ];
            $this->store->updateDocument($id, $metadata);
            $document = array_replace($document, $metadata);
        }
        if (!is_file($file) || !hash_equals($document['pdf_sha256'], hash_file('sha256', $file))) {
            throw new RuntimeException('Die erwartete Staging-Datei fehlt oder wurde verändert.');
        }
        $this->integrity->archive($document, $file);
        if ($this->integrity->check($document)['result'] !== 'ok') {
            throw new RuntimeException('Integritätsprüfung des Korrektur-PDF fehlgeschlagen.');
        }
    }

    private function correctionTransaction(callable $work): array
    {
        global $wpdb;
        if ($wpdb->query('START TRANSACTION') === false) {
            throw new RuntimeException('Korrekturtransaktion konnte nicht gestartet werden.');
        }
        try {
            $result = $work();
            if ($wpdb->query('COMMIT') === false) {
                throw new RuntimeException('Korrekturtransaktion konnte nicht abgeschlossen werden.');
            }
            return $result;
        } catch (Throwable $error) {
            $wpdb->query('ROLLBACK');
            throw $error;
        }
    }

    public function issueCancellation(int $originalId, string $reason, string $expectedHash): array
    {
        Krone_Accounting_Profile::check('correction');
        $this->guard();
        $original = $this->store->byId($originalId);
        if (!$original || !current_user_can('manage_options')) {
            throw new DomainException('Keine Berechtigung oder Originalrechnung fehlt.');
        }
        $bookingId = (int) $original['booking_id'];
        return $this->withBookingLock($bookingId, function () use ($originalId, $reason, $expectedHash) {
            global $wpdb;
            $service = new Krone_Invoice_Correction();
            if ($wpdb->query('START TRANSACTION') === false) {
                throw new RuntimeException('Stornotransaktion konnte nicht gestartet werden.');
            }
            try {
                $original = $this->store->byId($originalId);
                $table = $wpdb->prefix . 'krone_invoice_documents';
                $references = $wpdb->get_results($wpdb->prepare(
                    "SELECT id, document_type, draft_snapshot FROM {$table} WHERE original_document_id = %d",
                    $originalId
                ), ARRAY_A);
                if (!$original || $wpdb->last_error) {
                    throw new RuntimeException('Die Belegkette konnte nicht gelesen werden.');
                }
                if (count($references) === 1 && $references[0]['document_type'] === 'cancellation') {
                    $previous = json_decode($references[0]['draft_snapshot'], true);
                    if ($expectedHash !== '' && hash_equals($previous['cancellation']['preview_hash'] ?? '', $expectedHash)
                        && ($previous['cancellation']['reason'] ?? '') === $reason) {
                        $wpdb->query('ROLLBACK');
                        return $this->retryCancellation((int) $references[0]['id']);
                    }
                }
                $preview = $service->approvedPreview($original, $references, $reason, true);
                if (!hash_equals($preview['hash'], $expectedHash)) {
                    throw new DomainException('Die Stornovorschau ist veraltet. Bitte erneut prüfen.');
                }

                $snapshot = json_decode($original['draft_snapshot'], true);
                $snapshot['positions'] = $preview['positions'];
                $snapshot['original_gross'] = $preview['totals']['gross'];
                $snapshot['totals'] = $preview['totals'] + ['rates' => $preview['taxes']];
                unset($snapshot['totals_before_adjustments']);
                $snapshot['cancellation'] = [
                    'profile' => Krone_Accounting_Profile::name(),
                    'rule' => Krone_Invoice_Correction::RULE, 'reason' => $reason, 'preview_hash' => $expectedHash,
                    'original_number' => $original['invoice_number'], 'original_issue_date' => $original['issue_date'],
                    'original_pdf_sha256' => $original['pdf_sha256'],
                ];
                $number = $this->store->reserveNumber(Krone_Invoice_Correction::PREFIX, false);
                $now = gmdate('Y-m-d H:i:s');
                $actor = get_current_user_id();
                $document = array_replace($original, [
                    'document_type' => 'cancellation', 'status' => 'number_reserved',
                    'invoice_number' => $number['number'], 'invoice_number_prefix' => $number['prefix'],
                    'invoice_number_value' => $number['value'], 'issue_date' => $preview['issue_date'],
                    'original_gross_cents' => $preview['totals']['gross'], 'net_cents' => $preview['totals']['net'],
                    'tax_cents' => $preview['totals']['tax'], 'draft_snapshot' => wp_json_encode($snapshot, JSON_THROW_ON_ERROR),
                    'positions_snapshot' => wp_json_encode($preview['positions'], JSON_THROW_ON_ERROR),
                    'tax_snapshot' => wp_json_encode($preview['taxes'], JSON_THROW_ON_ERROR),
                    'pdf_relative_path' => null, 'pdf_sha256' => null, 'pdf_bytes' => null, 'pdf_generated_at' => null,
                    'original_document_id' => $originalId, 'failure_code' => null, 'failure_message' => null,
                    'attempt_count' => 1, 'created_by' => $actor, 'created_at' => $now, 'finalized_at' => null, 'updated_at' => $now,
                ]);
                unset($document['id']);
                $id = $this->store->insertDocument($document);
                $this->store->insertPositions($id, $preview['positions']);
                $this->store->insertTaxGroups($id, $preview['taxes']);
                $this->store->addCancellationRelation($id, $originalId, $actor, $now);
                $this->store->audit($id, (int) $original['booking_id'], 'cancellation_reserved', $reason, $actor);
                Krone_Accounting_Profile::check('correction');
                if ($wpdb->query('COMMIT') === false) {
                    throw new RuntimeException('Stornotransaktion konnte nicht festgeschrieben werden.');
                }
            } catch (Throwable $exception) {
                $wpdb->query('ROLLBACK');
                throw $exception;
            }

            $result = $this->retryCancellation($id);
            $result['repeated'] = false;
            return $result;
        });
    }

    public function withBookingLock(int $bookingId, callable $work): array
    {
        global $wpdb;
        $lockName = 'krone_invoice_issue_' . $bookingId;
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 10)', $lockName)) !== 1) {
            throw new RuntimeException('Die parallele Stornoausstellung ist gesperrt: lock_timeout');
        }
        try {
            return $work();
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lockName));
        }
    }

    private function retryCancellation(int $id): array
    {
        $document = $this->store->byId($id);
        if (!$document || !current_user_can('manage_options') || wp_get_environment_type() !== 'local'
            || !defined('DISABLE_WP_CRON') || DISABLE_WP_CRON !== true) {
            throw new DomainException('Stornobeleg fehlt oder Zugriff gesperrt.');
        }
        if ($document['status'] !== 'issued') {
            $original = $this->store->byId((int) $document['original_document_id']);
            if (!$original || $original['status'] !== 'issued') {
                throw new DomainException('Die ausgestellte Originalrechnung fehlt.');
            }
            (new Krone_Invoice_Correction())->assertUnpaidSyntheticOriginal($original, false);
        }
        return $this->retryDocument($id);
    }

    public function retry(int $documentId): array
    {
        $this->guard();
        $document = $this->store->byId($documentId);
        if ($document && in_array($document['document_type'], ['deposit', 'final'], true)) {
            Krone_Accounting_Profile::check('deposit');
            Krone_Invoice_Correction_Case::authorize();
            return $this->withBookingLock((int) $document['booking_id'], function () use ($documentId) {
                return ['status' => 'issued', 'document' => $this->completeAdvance($documentId), 'repeated' => true];
            });
        }
        if ($document) {
            $case = $this->store->correctionCase((int) $document['booking_id']);
            if ($case && in_array($documentId, [(int) $case['cancellation_id'], (int) $case['replacement_id']], true)) {
                $this->resumeCorrectionCase((int) $document['booking_id']);
                return ['status' => 'issued', 'document' => $this->store->byId($documentId), 'repeated' => true];
            }
        }
        if ($document && $document['document_type'] === 'cancellation') {
            return $this->withBookingLock((int) $document['booking_id'], function () use ($documentId) {
                return $this->retryCancellation($documentId);
            });
        }
        if (!$document || $document['document_type'] !== 'invoice') throw new DomainException('Unbekannter Beleg.');
        return $this->withBookingLock((int) $document['booking_id'], function () use ($documentId, $document) {
            $block = Krone_Accounting_Profile::standardBlock($this->store, (int) $document['booking_id']);
            if ($block !== '') throw new DomainException($block);
            Krone_Native_Services::assertUnchanged($document);
            $saved = json_decode($document['draft_snapshot'], true, 512, JSON_THROW_ON_ERROR);
            if (Krone_Payment_Review::active() || !empty($saved['native_services'])) {
                unset($saved['invoice_details'], $saved['invoice_design'], $saved['issuance_mode'], $saved['stripe_sandbox'], $saved['recipient_binding'],$saved['cron_handoff']);
                $this->checkNativeDraft($saved, true);
                Krone_Payment_Review::bind((int) $document['booking_id'], $documentId);
            }
            return $this->retryDocument($documentId);
        });
    }

    private function retryDocument(int $documentId): array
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
                $this->finalizeRecoveredDocument($document);
                $document = $this->store->byId($documentId);
                return ['status' => 'issued', 'document' => $document, 'repeated' => true];
            }
        }

        $this->assertNoNative((int)$document['booking_id'],$document['invoice_number']);
        $temp = $this->integrity->directory('pending') . '/' . bin2hex(random_bytes(16)) . '.pdf';
        try {
            $this->pdf->render($document, $positions, $taxGroups, $temp);
            $archived = $this->integrity->archive($document, $temp);
            $now = gmdate('Y-m-d H:i:s');
            $this->store->updateDocument($documentId, [
                'status' => 'rendered_pending_archive', 'pdf_relative_path' => $archived['relative'], 'pdf_sha256' => $archived['sha256'],
                'pdf_bytes' => $archived['bytes'], 'pdf_generated_at' => $now,
                'failure_code' => null, 'failure_message' => null, 'updated_at' => $now,
            ]);
            $document = $this->store->byId($documentId);
            $check = $this->integrity->check($document);
            if (($check['result'] ?? '') !== 'ok') throw new RuntimeException('Integritätsprüfung beim Wiederanlauf fehlgeschlagen.');
            $this->finalizeRecoveredDocument($document);
            $document = $this->store->byId($documentId);
            $this->store->audit($documentId, (int) $document['booking_id'], 'retry', 'Beleg erfolgreich wiederholt.');
            return ['status' => 'issued', 'document' => $document, 'repeated' => true];
        } catch (Throwable $exception) {
            if (is_file($temp)) {
                @unlink($temp);
            }
            $this->store->updateDocument($documentId, ['status' => 'failed', 'failure_code' => $this->errorCode($exception), 'failure_message' => $exception->getMessage(), 'updated_at' => gmdate('Y-m-d H:i:s')]);
            $this->store->audit($documentId, (int) $document['booking_id'], 'failed', $exception->getMessage());
            throw $exception;
        }
    }

    private function finalizeRecoveredDocument(array $document): void
    {
        $this->assertNoNative((int)$document['booking_id'],$document['invoice_number']);
        $now = gmdate('Y-m-d H:i:s');
        $state = [
            'status' => 'issued', 'failure_code' => null, 'failure_message' => null,
            'updated_at' => $now, 'finalized_at' => $now,
        ];
        $id = (int) $document['id'];
        $this->guard();
        if ($document['document_type'] === 'cancellation') {
            Krone_Accounting_Profile::check('correction');
            $snapshot = json_decode($document['draft_snapshot'], true);
            if (($snapshot['cancellation']['profile'] ?? null) !== Krone_Accounting_Profile::name()) {
                throw new DomainException('Profil der Stornofreigabe prüfen.');
            }
        }
        if ($document['document_type'] !== 'cancellation') {
            if ($document['document_type'] === 'invoice' && Krone_Payment_Review::active()) {
                $saved = json_decode($document['draft_snapshot'], true, 512, JSON_THROW_ON_ERROR);
                unset($saved['invoice_details'], $saved['invoice_design'], $saved['issuance_mode'], $saved['stripe_sandbox'], $saved['recipient_binding'],$saved['cron_handoff']);
                $this->checkNativeDraft($saved, true);
            }
            $this->store->updateDocument($id, $state);
            return;
        }

        global $wpdb;
        if ($wpdb->query('START TRANSACTION') === false) {
            throw new RuntimeException('Stornoabschluss konnte nicht gestartet werden.');
        }
        try {
            $original = $this->store->byId((int) $document['original_document_id']);
            if (!$original || $original['status'] !== 'issued') {
                throw new DomainException('Die ausgestellte Originalrechnung fehlt.');
            }
            (new Krone_Invoice_Correction())->assertUnpaidSyntheticOriginal($original, true);
            $this->store->updateDocument($id, $state);
            if ($wpdb->query('COMMIT') === false) {
                throw new RuntimeException('Stornoabschluss konnte nicht festgeschrieben werden.');
            }
        } catch (Throwable $exception) {
            $wpdb->query('ROLLBACK');
            throw $exception;
        }
    }

    private function guard(): void
    {
        Krone_Accounting_Profile::check('invoice');
        if (Krone_Invoice_Automation::sending()) throw new DomainException('Ausstellung im Versandlauf gesperrt.');
        if (Krone_Accounting_Profile::mode()!=='regression') Krone_Invoice_Automation::nativeGuard();
    }

    private function prefix(): string
    {
        $prefix = defined('KRONE_ACCOUNTING_TEST_NUMBER_PREFIX') ? (string) KRONE_ACCOUNTING_TEST_NUMBER_PREFIX : 'TST-2026';
        if ((Krone_Accounting_Profile::staging() && !str_starts_with($prefix,'TST-')) || !preg_match('/^[A-Z0-9._-]{1,32}$/D', $prefix)) throw new DomainException('Ungültiger lokaler Testnummern-Prefix.');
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

    private function matchesFrozenCustomer(array $document, int $bookingId): bool
    {
        $saved = json_decode($document['customer_snapshot'], true, 512, JSON_THROW_ON_ERROR);
        return $saved === array_intersect_key($this->customerSnapshot($bookingId), $saved);
    }

    private function customerSnapshot(int $bookingId): array
    {
        global $wpdb;
        $table = $wpdb->prefix . 'vikbooking_orders';
        $bookingCustomer = $wpdb->get_row($wpdb->prepare("SELECT custdata, lang FROM {$table} WHERE id = %d", $bookingId), ARRAY_A);
        $custdata = $bookingCustomer['custdata'] ?? null;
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
        $address = trim((string) ($nativeCustomer['address'] ?? $data['custaddress'] ?? $data['address'] ?? ''));

        return [
            'name' => $name,
            'company' => (string) ($nativeCustomer['company'] ?? $data['company'] ?? ''),
            'address' => $address,
            'zip' => (string) ($nativeCustomer['zip'] ?? $data['zip'] ?? ''),
            'city' => (string) ($nativeCustomer['city'] ?? $data['city'] ?? ''),
            'country' => (string) ($nativeCustomer['country_name'] ?? $nativeCustomer['country'] ?? $data['country'] ?? ''),
            'vat_number' => (string) ($nativeCustomer['vat'] ?? $nativeCustomer['vat_number'] ?? $data['vat_number'] ?? ''),
            'first_name' => (string) ($nativeCustomer['first_name'] ?? $data['custname'] ?? ''),
            'last_name' => (string) ($nativeCustomer['last_name'] ?? $data['custlastname'] ?? ''),
            'language' => (string) ($bookingCustomer['lang'] ?? ''),
            'salutation' => (string) ($data['salutation'] ?? $data['Anrede'] ?? (function_exists('krone_vbo_get_invoice_salutation')
                ? krone_vbo_get_invoice_salutation((string) $custdata, 'Anrede') : '')),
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

        $logoBytes=file_get_contents($logoRealPath);
        if (!$logoBytes || hash('sha256',$logoBytes)!==$logoHash) throw new RuntimeException('Logo während der Prüfung geändert.');
        $design = [
            'version' => 'krone-native-v1.0',
            'logo_base64' => base64_encode($logoBytes),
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
        if (Krone_Accounting_Profile::mode()==='production') {
            return Krone_Production::design($design,Krone_Production::identity(Krone_Production::plan(),Krone_Production::native()));
        }
        return $design;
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
