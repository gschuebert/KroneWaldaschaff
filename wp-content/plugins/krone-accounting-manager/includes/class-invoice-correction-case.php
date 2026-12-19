<?php

declare(strict_types=1);

require_once __DIR__ . '/class-breakfast-allocation.php';
require_once __DIR__ . '/class-accounting-rules.php';

final class Krone_Invoice_Correction_Case
{
    public const RULE = 'local-synthetic-correction-2026-12-v1';
    public const TYPES = [
        'unpaid' => 'Vollstorno · unbezahlt',
        'paid' => 'Vollstorno · vollständig bezahlt',
        'part_paid' => 'Vollstorno · teilweise bezahlt',
        'address' => 'Ersatz · Rechnungsanschrift',
        'extend' => 'Ersatz · eine zusätzliche Nacht',
        'shorten' => 'Ersatz · eine entfallene Nacht',
        'discount' => 'Ersatz · positionsbezogener Nachlass',
        'extra' => 'Ersatz · zusätzliche Leistung',
    ];

    private $store;

    public function __construct(Krone_Invoice_Store $store)
    {
        $this->store = $store;
    }

    public static function authorize(): void
    {
        Krone_Accounting_Profile::check('correction');
        if (Krone_Accounting_Profile::live() && current_user_can('manage_options')) return;
        if (!Krone_Accounting_Profile::testSite() || !defined('DISABLE_WP_CRON') || DISABLE_WP_CRON !== true
            || (!Krone_Accounting_Profile::staging() && (!defined('KRONE_ACCOUNTING_ISOLATED_TEST') || KRONE_ACCOUNTING_ISOLATED_TEST !== true))
            || !current_user_can('manage_options')) {
            throw new DomainException('Korrekturvorgänge sind nur in der isolierten lokalen Administration verfügbar.');
        }
    }

    public function preview(array $original, string $type, string $reason, string $evidence, array $change, bool $lock = false): array
    {
        self::authorize();
        $draft = json_decode($original['draft_snapshot'], true, 512, JSON_THROW_ON_ERROR);
        if (!isset(self::TYPES[$type]) || trim($reason) === '' || strlen($reason) > 1000
            || !preg_match('/^[A-Za-z0-9._-]{3,80}$/D', $evidence)) {
            throw new DomainException('Fallart, Pflichtgrund und eindeutige Nachweisreferenz sind erforderlich.');
        }
        $full = in_array($type, ['unpaid','paid','part_paid'], true);
        if (Krone_Payment_Review::active() && preg_match('/erstatt|rückzahl|refund|reimburs|zurückgezahlt/iu', $reason)) {
            throw new DomainException('Bitte den Leistungsgrund ohne Aussage zum Rückfluss angeben.');
        }
        if ($full && ($change['claim_cancelled'] ?? '') !== '1') {
            throw new DomainException('Die vollständige Aufhebung des Anspruchs muss bestätigt werden.');
        }
        $this->assertOriginal($original, $draft);
        if (!$full) {
            Krone_Native_Services::assertUnchanged($original);
            if (!empty($draft['native_services'])) throw new DomainException('Ersatz mit nativen Zusatzleistungen erfordert manuelle Prüfung.');
        }
        $source = $this->source($original, $lock);
        if (isset($source['rule']) && $source['rule'] !== ($full ? 'free' : 'replacement')) {
            throw new DomainException('Anspruch und Fallart widersprechen sich.');
        }
        $references = (new Krone_Invoice_Archive())->references($original);
        $reversal = (new Krone_Invoice_Correction())->previewCancellation($original, $references, $reason);
        $received = array_sum(array_map('intval', array_column($source['events'], 'amount_cents')));
        $paid = $received - ($source['returned'] ?? 0);
        $gross = (int) $original['original_gross_cents'];
        if (($type === 'paid' && ($gross <= 0 || $received !== $gross)) || ($type==='unpaid' && $received)
            || ($type === 'part_paid' && ($received <= 0 || $received >= $gross)) || $received > $gross) {
            throw new DomainException('Die bestätigte Zahlung stimmt nicht mit dem freigegebenen Ausgangsfall überein.');
        }

        $replacement = null;
        if (!$full) {
            $replacement = $this->replacement($original, $draft, $type, $evidence, $change);
            if (isset($source['ota_total']) && $replacement['totals']['gross']!==$source['ota_total']) {
                throw new DomainException('Ersatzbetrag und aktuelle OTA-Leistung stimmen nicht überein.');
            }
        }
        $dueGross = $replacement['totals']['gross'] ?? 0;
        $allocated = min($paid, $dueGross);
        $remaining = $allocated;
        $assignments = [];
        foreach ($source['events'] as $event) {
            $credit = min($remaining, (int) $event['amount_cents']);
            $assignments[] = [
                'payment_id' => (int) $event['id'], 'reference' => $event['reference'],
                'from_document_id' => (int) $event['original_id'], 'credited' => $credit,
                'returned' => $source['returned'] ?? 0,
                'unassigned' => (int) $event['amount_cents'] - ($source['returned'] ?? 0) - $credit,
            ];
            $remaining -= $credit;
        }
        ksort($change);
        $preview = [
            'profile' => Krone_Accounting_Profile::name(), 'rule' => Krone_Accounting_Profile::live()?'production-correction-v1':self::RULE, 'type' => $type, 'reason' => $reason, 'evidence' => $evidence, 'request' => $change,
            'issue_date' => wp_date('Y-m-d'), 'source_hash' => $source['hash'],
            'original_hash' => hash('sha256', serialize($original)),
            'original_id' => (int) $original['id'], 'original_number' => $original['invoice_number'],
            'currency' => $original['currency'], 'reversal' => $reversal, 'replacement' => $replacement,
            'payments' => $source['events'], 'assignments' => $assignments,
            'received'=>$received, 'returned'=>$source['returned'] ?? 0,
            'paid' => $paid, 'allocated' => $allocated, 'due' => $dueGross - $allocated, 'excess' => $paid - $allocated,
        ];
        $preview['hash'] = hash('sha256', serialize($preview));
        return $preview;
    }

    public function assertCurrent(array $original, array $preview): void
    {
        self::authorize();
        if (($preview['profile'] ?? null) !== Krone_Accounting_Profile::name()
            || !hash_equals($preview['original_hash'], hash('sha256', serialize($original)))
            || !hash_equals($preview['source_hash'], $this->source($original, true)['hash'])) {
            throw new DomainException('Buchungs- oder Zahlungsdaten haben sich geändert. Die Festschreibung bleibt zur manuellen Klärung gesperrt.');
        }
    }

    public function recordPayment(array $original, string $reference, int $cents, string $paidOn): void
    {
        if (Krone_Payment_Review::active()) throw new DomainException('Zahlungen über den A4-Abgleich prüfen.');
        self::authorize();
        $draft = json_decode($original['draft_snapshot'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertOriginal($original, $draft);
        if (!preg_match('/^TST-[A-Za-z0-9._-]{4,76}$/D', $reference) || $cents <= 0 || $cents > 100000000
            || $this->date($paidOn)->format('Y-m-d') > wp_date('Y-m-d')) {
            throw new DomainException('Eindeutige TST-Zahlungsreferenz, positiver Centbetrag und gültiges Zahlungsdatum sind erforderlich.');
        }
        $bookingId = (int) $original['booking_id'];
        (new Krone_Invoice_Issuer($this->store))->withBookingLock($bookingId, function () use ($original, $bookingId, $reference, $cents, $paidOn) {
            global $wpdb;
            if ($this->store->correctionBlockReason($bookingId) !== '') {
                throw new DomainException('Für diese Buchung ist eine Korrektur reserviert oder abgeschlossen.');
            }
            $this->source($original, false, false);
            $table = $wpdb->prefix . Krone_Payment_Review::registerName();
            $created = $wpdb->query($wpdb->prepare(
                "INSERT INTO {$table} (reference, booking_id, original_id, amount_cents, currency, paid_on, source, status, confirmed_by, confirmed_at)
                 VALUES (%s, %d, %d, %d, %s, %s, 'synthetic-admin', 'confirmed', %d, %s)
                 ON DUPLICATE KEY UPDATE id = id",
                $reference, $bookingId, $original['id'], $cents, $original['currency'], $paidOn, get_current_user_id(), gmdate('Y-m-d H:i:s')
            ));
            if ($created !== 1) {
                throw new DomainException('Die Zahlungsreferenz ist bereits erfasst oder konnte nicht gespeichert werden.');
            }
            return [];
        });
    }

    private function assertOriginal(array $document, array $draft): void
    {
        if ($document['status'] !== 'issued' || $document['document_type'] !== 'invoice' || !empty($document['original_document_id'])
            || !preg_match(Krone_Accounting_Profile::live()?'/^(?:TST-SB-)?RE-202[67]-[0-9]{6}$/D':'/^TST-[A-Z0-9._-]+$/D', $document['invoice_number']) || $document['currency'] !== 'EUR'
            || !self::channel($draft) || ($draft['invoice_design']['version'] ?? '') !== 'krone-native-v1.0'
            || empty($draft['invoice_details']) || ($draft['adjustments'] ?? null) !== [] || !empty($draft['payment_events'])) {
            throw new DomainException('Für die Korrektur ist eine vollständige lokale EUR-Originalrechnung ohne Sonderfälle erforderlich.');
        }
    }

    public static function channel(array $draft): bool
    {
        if (Krone_Accounting_Profile::live()) return ($draft['issuance_mode'] ?? '')==='production' && !in_array($draft['channel'] ?? '',['',Krone_OTA_Settlement::CHANNEL,'synthetic-local-test'],true);
        return ($draft['channel'] ?? '')==='synthetic-local-test'
            || (Krone_Accounting_Profile::mode()==='local' && in_array($draft['channel']??'',['direct',Krone_OTA_Settlement::CHANNEL],true) && ($draft['issuance_mode'] ?? '')==='local');
    }

    private function source(array $document, bool $lock, bool $reconcile = true): array
    {
        global $wpdb;
        $bookingId = (int) $document['booking_id'];
        $tail = $lock ? ' FOR UPDATE' : '';
        $booking = $wpdb->get_row($wpdb->prepare(
            "SELECT id, status, channel, idorderota, totpaid, refund, chcurrency, total, checkin, checkout, custdata, coupon, pkg, split_stay
             FROM {$wpdb->prefix}vikbooking_orders WHERE id = %d{$tail}", $bookingId
        ), ARRAY_A);
        $review = Krone_Payment_Review::active() ? Krone_Refund_Review::state($bookingId,$lock) : null;
        if ($review && !$review['approved']) throw new DomainException($review['stop'] ?: 'Storno und Rückfluss erneut prüfen.');
        if ($booking && $review && (empty($booking['channel']) || Krone_OTA_Settlement::imported($booking) || !empty($review['ota'])) && (Krone_Accounting_Profile::live() || Krone_Accounting_Profile::mode()==='local')) {
            $booking['totpaid']=$booking['totpaid'] ?? '0';
            $booking['chcurrency']=$booking['chcurrency'] ?? '';
            $booking['refund']=$booking['refund'] ?? '0';
        }
        if (!$booking || ($booking['channel'] !== 'synthetic-local-test' && (!$review || (!empty($booking['channel']) && !Krone_OTA_Settlement::imported($booking) && empty($review['ota'])))) || !is_numeric($booking['refund'])
            || (!$review && Krone_Accounting_Rules::decimal((string) $booking['refund']) !== 0)
            || !is_numeric($booking['totpaid']) || !in_array($booking['chcurrency'], ['', 'EUR'], true)
            || !empty($booking['coupon']) || !empty($booking['pkg']) || !empty($booking['split_stay'])) {
            throw new DomainException('Zahlungsdaten und Sonderfälle in der Buchung prüfen.');
        }
        $rooms = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}vikbooking_ordersrooms WHERE idorder = %d ORDER BY id{$tail}", $bookingId
        ), ARRAY_A);
        if ($wpdb->last_error) {
            throw new RuntimeException('Buchungspositionen konnten nicht geprüft werden.');
        }
        $other = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}krone_invoice_documents
             WHERE booking_id = %d AND document_type IN ('deposit','refund_record','final') LIMIT 1", $bookingId
        ));
        if ($wpdb->last_error || $other !== null) {
            throw new DomainException('Anzahlung, Schluss- oder Erstattungsbeleg sperrt den Vorgang.');
        }
        $events = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}".Krone_Payment_Review::registerName($bookingId)." WHERE booking_id = %d ORDER BY id{$tail}", $bookingId
        ), ARRAY_A);
        if ($wpdb->last_error) {
            throw new RuntimeException('Zahlungsereignisse konnten nicht geprüft werden.');
        }
        foreach ($events as $event) {
            if ((int) $event['original_id'] !== (int) $document['id'] || $event['currency'] !== $document['currency']
                || $event['status'] !== 'confirmed' || (!$review && $event['source'] !== 'synthetic-admin')) {
                throw new DomainException('Ein Zahlungsereignis ist nicht eindeutig dem Original zugeordnet.');
            }
        }
        if ($review) return ['events'=>$events,'returned'=>$review['returned'],'rule'=>$review['rule'],
            'ota_total'=>$review['ota']['gross']??null,
            'hash'=>hash('sha256', serialize([$review['hash'],$review['rule'],$rooms]))];
        if ($reconcile && array_sum(array_map('intval', array_column($events, 'amount_cents')))
            !== Krone_Accounting_Rules::decimal((string) $booking['totpaid'])) {
            throw new DomainException('Bestätigte Einzelzahlungen und VikBooking-Zahlungssumme widersprechen sich.');
        }
        return ['events' => $events, 'hash' => hash('sha256', serialize([$booking, $rooms, $events]))];
    }

    private function replacement(array $original, array $draft, string $type, string $evidence, array $change): array
    {
        $positions = array_values(json_decode($original['positions_snapshot'], true, 512, JSON_THROW_ON_ERROR));
        $customer = json_decode($original['customer_snapshot'], true, 512, JSON_THROW_ON_ERROR);
        $details = $draft['invoice_details'];
        $from = $original['service_from'];
        $to = $original['service_to'];
        $start = $this->date($from);
        $end = $this->date($to);
        $selected = filter_var($change['position'] ?? null, FILTER_VALIDATE_INT);
        if ($type === 'address') {
            if (($change['same_recipient'] ?? '') !== '1' || (empty($customer['name']) && empty($customer['company']))) {
                throw new DomainException('Die unveränderte Identität des Leistungsempfängers muss bestätigt sein.');
            }
            $old = $customer;
            foreach (['street', 'house', 'zip', 'city', 'country'] as $field) {
                if (trim((string) ($change[$field] ?? '')) === '' || strlen($change[$field]) > 120) {
                    throw new DomainException('Die korrigierte Anschrift muss vollständig sein.');
                }
            }
            $customer['address'] = $change['street'] . ' ' . $change['house'];
            foreach (['zip', 'city', 'country'] as $field) {
                $customer[$field] = $change[$field];
            }
            if ($customer === $old) {
                throw new DomainException('Die Anschrift wurde nicht geändert.');
            }
        } elseif ($type === 'extend' || $type === 'shorten') {
            if (count($details['rooms'] ?? []) !== 1 || count($positions) !== 1
                || ($positions[0]['name'] ?? '') !== 'Übernachtung' || $start >= $end
                || (int) $start->diff($end)->days !== (int) $details['nights']) {
                throw new DomainException('Der lokale Aufenthaltstest setzt eine eindeutig aufteilbare Zimmerposition voraus.');
            }
            $nights = (int) $details['nights'];
            if ($type === 'extend') {
                $to = $end->modify('+1 day')->format('Y-m-d');
                if ($to > wp_date('Y-m-d')) {
                    throw new DomainException('Die zusätzliche Nacht muss bereits erbracht sein.');
                }
                $positions[] = $this->newPosition('Zusätzliche Übernachtung', $change, 700, $evidence, $original['service_to'], $to);
                $nights++;
            } else {
                if (($change['no_fee'] ?? '') !== '1' || $nights < 2) {
                    throw new DomainException('Die letzte Nacht muss vollständig ohne Restvergütung entfallen.');
                }
                foreach (['gross', 'net', 'tax'] as $field) {
                    if ($positions[0][$field] % $nights !== 0) {
                        throw new DomainException('Die historischen Nachtbeträge sind nicht centgenau aufteilbar.');
                    }
                    $positions[0][$field] -= intdiv($positions[0][$field], $nights);
                }
                $to = $end->modify('-1 day')->format('Y-m-d');
                $positions[0]['service_to'] = $to;
                $nights--;
            }
            $details['nights'] = $nights;
            foreach ($details['rooms'] as &$room) {
                $room['nights'] = $nights;
                $room['last_date'] = $to;
            }
            unset($room);
        } elseif ($type === 'discount') {
            if ($selected === false || !isset($positions[$selected])) {
                throw new DomainException('Ein Nachlass muss genau einer eingefrorenen Position zugeordnet sein.');
            }
            $discount = $this->newPosition('Nachlass', $change, $positions[$selected]['rate'], $evidence, $from, $to);
            if ($discount['gross'] >= $positions[$selected]['gross'] || $discount['tax'] > $positions[$selected]['tax']
                || $discount['net'] > $positions[$selected]['net']) {
                throw new DomainException('Der Nachlass überschreitet die historisch korrigierbaren Positionsbeträge.');
            }
            foreach (['gross', 'net', 'tax'] as $field) {
                $positions[$selected][$field] -= $discount[$field];
            }
            $positions[$selected]['discount'] = $discount;
        } else {
            if (($change['not_billed'] ?? '') !== '1' || trim((string) ($change['label'] ?? '')) === '') {
                throw new DomainException('Zusatzleistung und noch nicht erfolgte Abrechnung müssen bestätigt sein.');
            }
            foreach ($positions as $position) {
                if (($position['evidence'] ?? '') === $evidence) {
                    throw new DomainException('Der Leistungsnachweis wurde bereits abgerechnet.');
                }
            }
            $day = $this->date((string) ($change['service_on'] ?? ''));
            if ($day < $start || $day > $end || $day->format('Y-m-d') > wp_date('Y-m-d')) {
                throw new DomainException('Die erbrachte Zusatzleistung muss im bestätigten Aufenthaltszeitraum liegen.');
            }
            $positions[] = $this->newPosition($change['label'], $change, 1900, $evidence, $day->format('Y-m-d'), $day->format('Y-m-d'));
        }

        foreach ($positions as &$position) {
            $position['service_from'] = $position['service_from'] ?? $original['service_from'];
            $position['service_to'] = $position['service_to'] ?? $original['service_to'];
            $position['rule_version'] = $position['rule_version'] ?? $original['rule_version'];
        }
        unset($position);
        $details['service_from'] = $from;
        $details['service_to'] = $to;
        $totals = ['gross' => 0, 'net' => 0, 'tax' => 0, 'rates' => []];
        foreach ($positions as $position) {
            $rate = $position['rate'];
            foreach (['gross', 'net', 'tax'] as $field) {
                $totals[$field] += $position[$field];
                $totals['rates'][$rate][$field] = ($totals['rates'][$rate][$field] ?? 0) + $position[$field];
            }
        }
        if ($totals['gross'] > 100000000) {
            throw new DomainException('Der Ersatzbetrag überschreitet die lokale Testgrenze.');
        }
        return compact('customer', 'positions', 'details', 'totals', 'from', 'to');
    }

    private function newPosition(string $name, array $change, int $rate, string $evidence, string $from, string $to): array
    {
        $gross = filter_var($change['gross_cents'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000000]]);
        if ($gross === false || strlen($name) > 160) {
            throw new DomainException('Für die genehmigte Position ist ein gültiger Bruttocentbetrag erforderlich.');
        }
        $tax = (new Krone_Accounting_Breakfast_Allocation())->summarize([['gross' => $gross, 'rate' => $rate]]);
        return [
            'name' => $name, 'kind' => 'separate_service', 'rate' => $rate, 'evidence' => $evidence,
            'gross' => $gross, 'net' => $tax['net'], 'tax' => $tax['tax'],
            'service_from' => $from, 'service_to' => $to, 'rule_version' => Krone_Accounting_Profile::live()?'production-correction-v1':self::RULE,
        ];
    }

    private function date(string $value): DateTimeImmutable
    {
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) ? DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
        if (!$date || $date->format('Y-m-d') !== $value) {
            throw new DomainException('Ungültiges Leistungs- oder Zahlungsdatum.');
        }
        return $date;
    }
}
