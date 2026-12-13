<?php

declare(strict_types=1);

require_once __DIR__ . '/class-breakfast-allocation.php';

final class Krone_Invoice_Advance
{
    public const RULE = 'local-deposit-final-v1';
    private const ZERO = ['net' => 0, 'tax' => 0, 'gross' => 0];
    private $store;

    public function __construct(Krone_Invoice_Store $store)
    {
        $this->store = $store;
    }

    public function source(int $bookingId, bool $lock = false): array
    {
        Krone_Accounting_Profile::check('deposit');
        Krone_Invoice_Correction_Case::authorize();
        global $wpdb;
        $tail = $lock ? ' FOR UPDATE' : '';
        $booking = $wpdb->get_row($wpdb->prepare(
            "SELECT id, channel, status, checkin, checkout, total, totpaid, refund, chcurrency, custdata, coupon, pkg,
                    split_stay, tot_city_taxes, tot_fees, tot_damage_dep, canc_fee, closure
             FROM {$wpdb->prefix}vikbooking_orders WHERE id = %d{$tail}", $bookingId
        ), ARRAY_A);
        if (!$booking || $booking['channel'] !== 'synthetic-local-test' || !in_array($booking['chcurrency'], ['EUR', ''], true)
            || !is_numeric($booking['totpaid']) || !is_numeric($booking['refund']) || (float) $booking['refund'] != 0
            || $booking['coupon'] || $booking['pkg'] || $booking['split_stay'] || $booking['closure']
            || (float) $booking['tot_city_taxes'] != 0 || (float) $booking['tot_fees'] != 0
            || (float) $booking['tot_damage_dep'] != 0 || (float) $booking['canc_fee'] != 0) {
            throw new DomainException('Eine eindeutige synthetische EUR-Buchung ohne Erstattung, Gebühren oder Kaution ist erforderlich.');
        }
        $rooms = $this->rows("SELECT * FROM {$wpdb->prefix}vikbooking_ordersrooms WHERE idorder = %d ORDER BY id{$tail}", $bookingId);
        $payments = $this->rows("SELECT * FROM {$wpdb->prefix}krone_invoice_test_payments WHERE booking_id = %d ORDER BY id{$tail}", $bookingId);
        $revisions = $this->rows("SELECT * FROM {$wpdb->prefix}krone_invoice_payment_allocations WHERE booking_id = %d ORDER BY id{$tail}", $bookingId);
        foreach ($payments as $payment) {
            if ((int) $payment['original_id'] !== 0 || $payment['source'] !== 'synthetic-admin' || $payment['status'] !== 'confirmed'
                || $payment['currency'] !== 'EUR' || (int) $payment['amount_cents'] <= 0) {
                throw new DomainException('Ein Zahlungseingang ist für diese Anzahlungsbelegkette nicht verfügbar.');
            }
        }
        return [
            'booking' => $booking, 'payments' => array_column($payments, null, 'id'), 'revisions' => $revisions,
            'hash' => hash('sha256', serialize([$booking, $rooms, $payments, $revisions, (new Krone_Accounting_Rules())->state()])),
        ];
    }

    private function rows(string $sql, int $id): array
    {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare($sql, $id), ARRAY_A);
        if ($wpdb->last_error) {
            throw new RuntimeException('Anzahlungsdaten konnten nicht gelesen werden.');
        }
        return $rows;
    }

    public function preview(int $bookingId, string $kind, array $request, array $draft, array $source): array
    {
        Krone_Accounting_Profile::check('deposit');
        if (!in_array($kind, ['deposit', 'final'], true) || $source['booking']['status'] !== 'confirmed'
            || (int) ($draft['booking_id'] ?? 0) !== $bookingId || ($draft['currency'] ?? '') !== 'EUR'
            || ($draft['status'] ?? '') !== 'calculated' || ($draft['adjustments'] ?? null) !== []
            || ($draft['channel'] ?? '') !== 'synthetic-local-test' || empty($draft['totals']['rates'])) {
            throw new DomainException('Buchung und zentraler Leistungsentwurf müssen freigegeben und vollständig sein.');
        }
        global $wpdb;
        $normal = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}krone_invoice_documents WHERE booking_id = %d AND document_type NOT IN ('deposit','final') LIMIT 1", $bookingId
        ));
        if ($wpdb->last_error || $normal !== null) {
            throw new DomainException('Ein vorhandener regulärer Beleg oder Storno sperrt den Anzahlungsprozess.');
        }
        $documents = $this->store->advanceDocuments($bookingId);
        foreach ($documents as $doc) {
            if ($doc['status'] !== 'issued' || $doc['document_type'] === 'final') {
                throw new DomainException('Ein reservierter Beleg oder eine Schlussrechnung sperrt diesen Vorgang.');
            }
        }
        $from = min(array_column($draft['rooms'], 'first_date'));
        $to = max(array_column($draft['rooms'], 'last_date'));
        $revision = [
            'id' => $draft['booking_revision'], 'rule' => $draft['rule']['version'], 'valid_from' => $draft['rule']['valid_from'],
            'positions' => $draft['positions'], 'rates' => $draft['totals']['rates'], 'from' => $from, 'to' => $to,
            'recipient' => hash('sha256', (string) $source['booking']['custdata']),
        ];
        $plan = $documents ? $this->snapshot($documents[0])['plan'] : $revision;
        $current = $revision;
        unset($current['id']);
        $frozen = $plan;
        unset($frozen['id']);

        ksort($request);
        $date = wp_date('Y-m-d');
        $preview = [
            'kind' => $kind, 'request' => $request, 'rule' => self::RULE, 'date' => $date, 'draft' => $draft,
            'plan' => $plan, 'revision' => $revision, 'source_hash' => $source['hash'],
            'documents' => array_column($documents, 'id'),
        ];
        if ($kind === 'deposit') {
            if ($date >= $to) {
                throw new DomainException('Weitere Anzahlungsrechnungen sind ab dem Abreisetag gesperrt. Bei vorhandenen Anzahlungen bitte die Schlussrechnung prüfen.');
            }
            if ($frozen !== $current) {
                throw new DomainException('Der Buchungsplan hat sich seit der ersten Anzahlung geändert.');
            }
            $preview += $this->deposit($request, $plan['rates'], $documents);
        } else {
            if (!$documents || ($request['performed'] ?? '') !== '1' || $date < $to) {
                throw new DomainException('Für die Schlussrechnung sind Anzahlungsbelege und bestätigte erbrachte Leistungen erforderlich.');
            }
            if ($frozen !== $current && !$this->isExtension($plan, $revision, $request)) {
                throw new DomainException('Die Leistungsrevision, der Empfänger oder historische Steuergruppen sind ungeklärt.');
            }
            $preview += $this->finalAmounts($documents, $draft['totals'], $source, $to);
            $preview['positions'] = $draft['positions'];
            $preview['totals'] = $draft['totals'];
        }
        $preview['hash'] = hash('sha256', serialize($preview));
        return $preview;
    }

    private function isExtension(array $old, array $new, array $request): bool
    {
        if (($request['extension'] ?? '') !== '1' || !preg_match('/^[A-Za-z0-9._-]{3,80}$/D', $request['evidence'] ?? '')
            || $old['recipient'] !== $new['recipient'] || $old['rule'] !== $new['rule']
            || $old['valid_from'] !== $new['valid_from'] || $old['id'] === $new['id'] || $old['from'] !== $new['from']
            || $new['to'] !== (new DateTimeImmutable($old['to']))->modify('+1 day')->format('Y-m-d')
            || count($old['positions']) !== 1 || count($new['positions']) !== 1) {
            return false;
        }
        $oldPosition = $old['positions'][0];
        $newPosition = $new['positions'][0];
        $nights = (new DateTimeImmutable($old['from']))->diff(new DateTimeImmutable($old['to']))->days;
        if ($oldPosition['name'] !== 'Übernachtung' || $newPosition['name'] !== $oldPosition['name']
            || $oldPosition['rate'] !== $newPosition['rate'] || ($oldPosition['room_id'] ?? '') !== ($newPosition['room_id'] ?? '')
            || !$nights) {
            return false;
        }
        foreach (array_keys(self::ZERO) as $field) {
            if ($oldPosition[$field] % $nights !== 0 || $newPosition[$field] !== $oldPosition[$field] + intdiv($oldPosition[$field], $nights)) {
                return false;
            }
        }
        return true;
    }

    public function deposit(array $request, array $rates, array $documents): array
    {
        Krone_Accounting_Profile::check('deposit');
        $rateId = $request['rate_id'] ?? '';
        if (!preg_match('/^[A-Za-z0-9._-]{1,32}$/D', $rateId)) {
            throw new DomainException('Eine eindeutige Ratenreferenz ist erforderlich.');
        }
        $remaining = array_map(static function (array $group): int { return (int) $group['gross']; }, $rates);
        foreach ($documents as $document) {
            if ($this->snapshot($document)['request']['rate_id'] === $rateId) {
                throw new DomainException('Diese Ratenreferenz wurde bereits ausgestellt.');
            }
            foreach (json_decode($document['tax_snapshot'], true, 512, JSON_THROW_ON_ERROR) as $rate => $group) {
                $remaining[$rate] -= $group['gross'];
            }
        }
        $positions = [];
        $basis = null;
        if (($request['mode'] ?? '') === 'percent') {
            $basis = $this->integer($request['basis'] ?? '', 1, 10000);
            foreach ($rates as $rate => $group) {
                $cents = intdiv($group['gross'] * $basis + 5000, 10000);
                if ($cents > 0) {
                    $positions[] = $this->depositPosition($rate, $cents, $remaining);
                }
            }
        } elseif (($request['mode'] ?? '') === 'fixed') {
            $rate = count($rates) === 1 ? array_key_first($rates) : $this->integer($request['tax_rate'] ?? '', 0, 10000);
            $positions[] = $this->depositPosition($rate, $this->integer($request['cents'] ?? '', 1, 100000000), $remaining);
        } else {
            throw new DomainException('Festbetrag oder Prozentsatz wählen.');
        }
        if (!$positions) {
            throw new DomainException('Die Anzahlung muss mindestens einen Cent betragen.');
        }
        return [
            'positions' => $positions, 'percentage_basis_points' => $basis,
            'totals' => (new Krone_Accounting_Breakfast_Allocation())->summarize($positions),
        ];
    }

    private function depositPosition(int $rate, int $cents, array $remaining): array
    {
        if (!isset($remaining[$rate]) || $cents > $remaining[$rate]) {
            throw new DomainException('Der Betrag überschreitet das verfügbare Brutto der genehmigten Steuergruppe.');
        }
        $group = $this->tax($rate, $cents);
        return ['name' => 'Anzahlung', 'kind' => 'deposit', 'rate' => $rate] + $group;
    }

    private function tax(int $rate, int $gross): array
    {
        return (new Krone_Accounting_Breakfast_Allocation())->summarize([['rate' => $rate, 'gross' => $gross]])['rates'][$rate];
    }

    public function finalAmounts(array $documents, array $totals, array $source, string $cutoff): array
    {
        Krone_Accounting_Profile::check('final');
        $this->reconcile($source);
        $events = $source['payments'];
        $active = $this->active($source['revisions']);
        usort($active, static function (array $a, array $b) use ($events): int {
            return [$events[$a['payment_id']]['paid_on'], (int) $a['payment_id'], (int) $a['id']]
                <=> [$events[$b['payment_id']]['paid_on'], (int) $b['payment_id'], (int) $b['id']];
        });
        $ref = array_column($documents, null, 'id');
        $used = $groups = $deductions = [];
        $rest = $totals['rates'];
        $other = 0;
        foreach ($active as $item) {
            $payment = $events[$item['payment_id']] ?? null;
            $target = (int) $item['target_id'];
            $cents = (int) $item['amount_cents'];
            $rate = (int) $item['rate'];
            $used[$item['payment_id']] = ($used[$item['payment_id']] ?? 0) + $cents;
            if (!$payment || $used[$item['payment_id']] > (int) $payment['amount_cents']) {
                throw new DomainException('Eine Zahlung wurde mehrfach zugeordnet.');
            }
            if (!$target) {
                if ($payment['paid_on'] <= $cutoff) {
                    throw new DomainException('Zahlung vor oder am Leistungstag benötigt einen eindeutigen Steuer- und Belegnachweis.');
                }
                $other += $cents;
                continue;
            }

            $doc = $ref[$target] ?? null;
            $limit = $doc ? json_decode($doc['tax_snapshot'], true, 512, JSON_THROW_ON_ERROR)[$rate] ?? null : null;
            if (!$limit || $payment['paid_on'] >= $cutoff || !isset($rest[$rate])) {
                throw new DomainException('Anzahlung und historische Steuergruppe sind nicht eindeutig verrechenbar.');
            }
            $prior = $groups[$target][$rate] ?? self::ZERO;
            $current = $this->tax($rate, $prior['gross'] + $cents);
            $groups[$target][$rate] = $current;
            $delta = [];
            foreach (array_keys(self::ZERO) as $field) {
                $delta[$field] = $current[$field] - $prior[$field];
                $rest[$rate][$field] -= $delta[$field];
                if ($current[$field] > $limit[$field] || $rest[$rate][$field] < 0) {
                    throw new DomainException('Steuerliche Verrechnung überschreitet die belegte Anzahlung oder Leistung.');
                }
            }
            $deductions[] = [
                'document' => $target, 'number' => $doc['invoice_number'], 'payment' => (int) $payment['id'],
                'reference' => $payment['reference'], 'date' => $payment['paid_on'], 'rate' => $rate, 'amounts' => $delta,
            ];
        }
        foreach ($events as $payment) {
            if ((int) $payment['amount_cents'] !== ($used[$payment['id']] ?? 0)) {
                throw new DomainException('Alle bestätigten Zahlungen müssen eindeutig zugeordnet werden.');
            }
        }
        $residual = [];
        foreach (array_keys(self::ZERO) as $field) {
            $residual[$field] = array_sum(array_column($rest, $field));
        }
        return [
            'deductions' => $deductions, 'residual' => $residual, 'rest_rates' => $rest, 'other' => $other,
            'paid' => array_sum(array_map('intval', array_column($events, 'amount_cents'))),
            'due' => max(0, $residual['gross'] - $other), 'excess' => max(0, $other - $residual['gross']),
            'assignments' => $active, 'payment_events' => array_values($events),
        ];
    }

    public function reconcile(array $source): void
    {
        if (array_sum(array_map('intval', array_column($source['payments'], 'amount_cents')))
            !== Krone_Accounting_Rules::decimal((string) $source['booking']['totpaid'])) {
            throw new DomainException('Bestätigte Einzelzahlungen und VikBooking-Zahlungssumme widersprechen sich.');
        }
    }

    public function active(array $revisions): array
    {
        $latest = [];
        foreach ($revisions as $revision) {
            $key = $revision['payment_id'] . ':' . $revision['target_id'] . ':' . $revision['rate'];
            $latest[$key] = $revision;
        }
        return array_values(array_filter($latest, static function (array $row): bool { return (int) $row['amount_cents'] > 0; }));
    }

    public function blockedCancellation(int $bookingId): array
    {
        $source = $this->source($bookingId);
        $this->reconcile($source);
        $documents = $this->store->advanceDocuments($bookingId);
        $paid = array_sum(array_column($source['payments'], 'amount_cents'));
        if (!$documents || !$paid) {
            throw new DomainException('Die Stornoprüfung erfordert eine Anzahlungsrechnung mit bestätigter Zahlung.');
        }
        $reversals = [];
        foreach ($documents as $doc) {
            if ($doc['document_type'] !== 'deposit' || $doc['status'] !== 'issued') {
                throw new DomainException('Die genehmigte Stornoprüfung setzt ausgestellte Anzahlungen ohne Schlussbeleg voraus.');
            }
            foreach (json_decode($doc['tax_snapshot'], true, 512, JSON_THROW_ON_ERROR) as $rate => $group) {
                $reversals[] = ['number' => $doc['invoice_number'], 'rate' => $rate, 'amounts' => array_map(static function (int $value): int {
                    return -$value;
                }, $group)];
            }
        }
        return ['paid' => (int) $paid, 'documents' => $documents, 'reversals' => $reversals];
    }

    public function snapshot(array $document): array
    {
        return json_decode($document['draft_snapshot'], true, 512, JSON_THROW_ON_ERROR)['advance'];
    }

    public function integer(string $value, int $min, int $max): int
    {
        $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
        if ($number === false) {
            throw new DomainException('Betrag, Prozentsatz oder Steuergruppe fehlt oder ist ungültig.');
        }
        return $number;
    }
}
