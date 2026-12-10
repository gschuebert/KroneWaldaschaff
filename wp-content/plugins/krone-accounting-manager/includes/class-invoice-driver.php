<?php

declare(strict_types=1);

defined('ABSPATH') || exit;

require_once __DIR__ . '/class-breakfast-allocation.php';
require_once __DIR__ . '/class-breakfast-provider.php';

final class VikBookingEInvoicingKroneAccountingPrototype extends VikBookingEInvoicing
{
    // This driver has no persistent settings or session state. The parent
    // constructor sets VBO_EINVOICING_RUN for the entire request.
    public function __construct() {}

    public function getFileName() { return 'krone_accounting_prototype.php'; }
    public function getName() { return 'Krone Accounting Phase 1b'; }
    public function getFilters() { return []; }
    public function getButtons() { return []; }
    public function getBookingsData() { return []; }
    protected function prepareSavingSettings() { return []; }
    public function generateEInvoices() { return false; }
    public function generateEInvoice($data) { return false; }
    public function prepareCustomInvoiceData($invoice, $customer) { return []; }
    public function eInvoiceExists($data) { return false; }
    public function obliterateEInvoice($data) { return false; }

    public function elaborateBookingDetails(array &$booking, array &$rooms = [])
    {
        if (!krone_accounting_prototype_enabled()) {
            return;
        }

        $fixture = KRONE_ACCOUNTING_TEST_FIXTURES[(int) ($booking['id'] ?? 0)] ?? null;
        if ($fixture === null) {
            return;
        }
        if (!VikBooking::ivaInclusa() || !empty($booking['pkg']) || !empty($booking['split_stay'])
            || ($fixture['fingerprint'] ?? '') !== self::fingerprint($booking)) {
            throw new DomainException('The booking does not match the authorized gross-price fixture.');
        }
        if (count($rooms) !== count($fixture['rooms'] ?? [])) {
            throw new DomainException('Unexpected number of room records.');
        }

        $transformed = $rooms;
        $seen = [];
        $allocation = new Krone_Accounting_Breakfast_Allocation();
        $breakfast = new Krone_Accounting_Breakfast_Provider();
        foreach ($transformed as &$room) {
            $id = (int) ($room['id'] ?? 0);
            $basis = $fixture['rooms'][$id] ?? null;
            if (!$id || isset($seen[$id]) || !is_array($basis)
                || !is_int($basis['adults'] ?? null) || !is_int($basis['tariff'] ?? null)
                || !is_int($basis['room_type'] ?? null)
                || !is_int($basis['rate'] ?? null) || !is_int($basis['gross'] ?? null)
                || !is_array($basis['extras'] ?? null)
                || (int) ($room['idorder'] ?? 0) !== (int) $booking['id']
                || (int) ($room['adults'] ?? 0) !== $basis['adults'] || (int) ($room['children'] ?? 0) !== 0
                || (int) ($room['idroom'] ?? 0) !== $basis['room_type']
                || (int) ($room['idtar'] ?? 0) !== $basis['tariff']) {
                throw new DomainException('The room cannot be assigned unambiguously to the authorized fixture.');
            }
            $seen[$id] = true;
            $details = $breakfast->resolve($booking, $room);
            if (!$details['included']) {
                continue;
            }
            if ($details['included_people'] <= 0
                || $details['breakfast_count'] !== $details['included_people'] * (int) $booking['days']) {
                throw new DomainException('The shared breakfast period does not match the authorized stay.');
            }

            $custom = !empty($room['cust_cost']) && (float) $room['cust_cost'] > 0;
            $field = $custom ? 'cust_cost' : 'room_cost';
            $rate = $this->roomTaxRate($room, $custom);
            if ($rate !== $basis['rate'] || !empty($room['optionals'])) {
                throw new DomainException('Unexpected room tax or ambiguous native optionals.');
            }
            $lines = $allocation->room(
                $basis['gross'], $rate, $details['included_people'], (int) $booking['days'], true, $fixture['components'] ?? []
            );
            $knownExtras = $basis['extras'];
            $outputExtras = $knownExtras;
            foreach (array_slice($lines, 1) as $line) {
                foreach ($knownExtras as $extra) {
                    if (!is_string($extra['name'] ?? null)) {
                        throw new DomainException('An existing extra is missing its name.');
                    }
                    if (strcasecmp(trim($extra['name']), $line['name']) === 0) {
                        throw new DomainException('An existing breakfast position needs explicit reconciliation.');
                    }
                }
                $taxId = $fixture['tax_ids'][$line['rate']] ?? 0;
                if (!is_int($taxId) || $taxId <= 0
                    || $this->taxRate(VBOTaxonomySummary::getTaxRateRecord($taxId)) !== $line['rate']) {
                    throw new DomainException('Breakfast tax ID does not match its configured rate.');
                }
                $outputExtras[] = [
                    'name' => $line['name'],
                    'cost' => self::decimal($line['gross']),
                    'idtax' => $taxId,
                ];
            }

            $amount = self::cents($room[$field] ?? null);
            $extras = empty($room['extracosts']) ? [] : json_decode($room['extracosts'], true, 512, JSON_THROW_ON_ERROR);
            if ($amount === $lines[0]['gross'] && $extras === $outputExtras) {
                continue;
            }
            if ($amount !== $basis['gross'] || $extras !== $knownExtras) {
                throw new DomainException('Unexpected accommodation amount or extra positions.');
            }
            $room[$field] = self::decimal($lines[0]['gross']);
            $room['extracosts'] = json_encode($outputExtras, JSON_THROW_ON_ERROR);
        }
        unset($room);

        // Publish the in-memory changes only after validating every room.
        $rooms = $transformed;
    }

    public static function fingerprint(array $booking): string
    {
        $values = [];
        foreach (['id', 'idorderota', 'channel', 'currencyname', 'chcurrency', 'status', 'checkin',
            'checkout', 'days', 'total', 'coupon', 'refund', 'pkg', 'split_stay'] as $field) {
            $values[$field] = (string) ($booking[$field] ?? '');
        }
        return hash('sha256', json_encode($values, JSON_THROW_ON_ERROR));
    }

    private function roomTaxRate(array $room, bool $custom): int
    {
        if ($custom) {
            return $this->taxRate(VBOTaxonomySummary::getTaxRateRecord((int) ($room['cust_idiva'] ?? 0)));
        }
        [, $planId] = VBOMealplanManager::getInstance()->getPriceData((int) ($room['idtar'] ?? 0));
        return $this->taxRate(VBOTaxonomySummary::getTaxRecordFromRatePlan((int) $planId));
    }

    private function taxRate(array $record): int
    {
        if (!isset($record['aliq']) || !empty((float) ($record['taxcap'] ?? 0))) {
            throw new DomainException('Missing tax record or unsupported tax cap.');
        }
        return self::cents($record['aliq']);
    }

    private static function cents($amount): int
    {
        if (!is_scalar($amount) || !preg_match('/^\d{1,7}(?:\.\d{1,2}0*)?$/D', (string) $amount)) {
            throw new DomainException('Expected a non-negative decimal amount with cent precision.');
        }
        $parts = explode('.', (string) $amount, 2);
        return (int) $parts[0] * 100 + (int) substr(str_pad($parts[1] ?? '', 2, '0'), 0, 2);
    }

    private static function decimal(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
