<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli' || defined('ABSPATH')) {
    exit(1);
}

require dirname(__DIR__) . '/includes/class-accounting-draft.php';

function expect(bool $value, string $message): void
{
    if (!$value) {
        throw new RuntimeException($message);
    }
}

function balanced(array $draft): void
{
    $summary = $draft['totals_before_adjustments'];
    foreach (['net', 'tax', 'gross'] as $field) {
        expect(array_sum(array_column($draft['positions'], $field)) === $summary[$field], "Position total $field");
        expect(array_sum(array_column($summary['rates'], $field)) === $summary[$field], "Rate total $field");
    }
    foreach ($draft['positions'] as $position) {
        expect($position['net'] + $position['tax'] === $position['gross'], 'Unbalanced line');
    }
    foreach ($summary['rates'] as $rate => $expected) {
        $positions = array_filter($draft['positions'], static function ($position) use ($rate) { return $position['rate'] === $rate; });
        foreach (['net', 'tax', 'gross'] as $field) {
            expect(array_sum(array_column($positions, $field)) === $expected[$field], "Unbalanced rate $rate/$field");
        }
    }
}

$rule = [
    'version' => '2026-1', 'valid_from' => '2026-01-01', 'room_rate' => 700,
    'components' => [
        ['name' => 'Speisen', 'unit_cents' => 700, 'rate' => 700],
        ['name' => 'Getränke', 'unit_cents' => 300, 'rate' => 1900],
    ],
];
$booking = ['id' => 52, 'revision' => 'rev1', 'channel' => 'direct', 'gross' => 7000, 'currency' => 'EUR'];
$room = [
    'id' => 1, 'gross' => 7000, 'guests' => 1, 'nights' => 1,
    'first_date' => '2026-12-09', 'last_date' => '2026-12-10',
    'breakfast' => ['included' => true, 'status' => 'resolved', 'included_people' => 1, 'source' => 'direct_rate'],
];
$model = new Krone_Accounting_Draft();
$draft = $model->build($booking, [$room], $rule);
balanced($draft);
expect(array_column($draft['positions'], 'gross') === [6000, 700, 300], 'Reference positions');
expect(array_column($draft['positions'], 'tax') === [392, 46, 48], 'Deterministic cent allocation');
expect($draft['totals']['net'] === 6514 && $draft['totals']['tax'] === 486, 'Reference totals');
expect($draft === $model->build($booking, [$room], $rule), 'Repeatability');

$ota = $model->build(array_replace($booking, ['channel' => 'booking.com']), [
    array_replace($room, ['breakfast' => array_replace($room['breakfast'], ['source' => 'room_meals'])]),
], $rule);
expect($ota['positions'] === $draft['positions'] && $ota['totals'] === $draft['totals'], 'Channel parity');

$second = array_replace($room, ['id' => 2, 'gross' => 9000, 'guests' => 2,
    'breakfast' => ['included' => false, 'status' => 'resolved', 'included_people' => 0]]);
$multi = $model->build(array_replace($booking, ['gross' => 16000]), [$room, $second], $rule);
balanced($multi);
expect($multi['totals']['tax'] === 1075 && count($multi['positions']) === 4, 'Mixed multi-room');

$extra = array_replace($room, ['extras' => [['name' => 'Parkplatz', 'gross' => 1200, 'rate' => 1900, 'breakfast_overlap' => false]]]);
$draftWithExtra = $model->build(array_replace($booking, ['gross' => 8200]), [$extra], $rule);
balanced($draftWithExtra);
expect($draftWithExtra['totals']['tax'] === 677, 'Known distinct service');
$extra['extras'][0]['breakfast_overlap'] = true;
expect($model->build(array_replace($booking, ['gross' => 8200]), [$extra], $rule)['totals'] === null, 'Duplicate component blocks total');

foreach (['coupon', 'discount', 'refund'] as $kind) {
    $blocked = $model->build($booking + ['adjustments' => [['kind' => $kind, 'cents' => 700]]], [$room], $rule);
    balanced($blocked);
    expect($blocked['status'] === 'blocked' && $blocked['totals'] === null, "$kind must block allocation");
}
$deposit = $model->build($booking + ['payment_events' => [['id' => 'test-deposit', 'kind' => 'deposit', 'cents' => 2000]]], [$room], $rule);
expect($deposit['totals'] === $draft['totals'] && $deposit['payment_events'][0]['cents'] === 2000, 'Payment is a separate observation');
$unknown = array_replace($room, ['breakfast' => ['included' => null, 'status' => 'unknown']]);
expect($model->build($booking, [$unknown], $rule)['totals'] === null, 'Unresolved breakfast blocks total');
expect($model->build(array_replace($booking, ['gross' => 6999]), [$room], $rule)['totals'] === null, 'Gross discrepancy is blocked');
expect($model->build($booking, [$room], array_replace($rule, ['valid_from' => '2027-01-01']))['totals'] === null, 'Future rule is blocked');

for ($gross = 6701; $gross < 6900; $gross++) {
    balanced($model->build(array_replace($booking, ['gross' => $gross]), [array_replace($room, ['gross' => $gross])], $rule));
}
echo "Phase 2 draft: reference, blocking rules and 199 rounding cases passed.\n";
