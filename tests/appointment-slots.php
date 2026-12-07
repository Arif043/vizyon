<?php

declare(strict_types=1);

use Vizyon\Feature\Appointment\Model\{Availability, Slot, SlotCalculator, WeeklyPlan};

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';

$zone = new DateTimeZone('Europe/Berlin'); $utc = new DateTimeZone('UTC');
$now = new DateTimeImmutable('2026-12-06 08:00', $utc);
$type = ['duration' => 30, 'leadMinutes' => 0, 'windowDays' => 60];
$at = static fn (string $value) => new DateTimeImmutable($value, $utc);
$starts = static fn (array $slots): array => array_map(static fn (Slot $slot): string => substr($slot->local, 11), $slots);
$weekly = [1 => [[11, 540], [12, 600], [13, 840]], 3 => [[14, 600]]];
$calculate = static function (array $type, array $parts = [], ?DateTimeImmutable $clock = null) use ($zone, $now, $weekly): SlotCalculator {
    return new SlotCalculator($type, new Availability($zone, $parts['weekly'] ?? $weekly, $parts['closures'] ?? [], $parts['taken'] ?? []), $clock ?? $now);
};

$days = $calculate($type)->days('2026-12-07', '2026-12-13');
authCheck(array_keys($days) === ['2026-12-07', '2026-12-09'] && $starts($days['2026-12-07']) === ['09:00', '10:00', '14:00'], 'Only the weekly slots are offered.');
authCheck($days['2026-12-07'][0]->startsAt == $at('2026-12-07 08:00') && $days['2026-12-07'][0]->endsAt == $at('2026-12-07 08:30'), 'Local winter times are stored as UTC; the type sets the end.');
authCheck($days['2026-12-07'][1]->slotId === 12, 'Each date knows its weekly slot.');

$taken = [Slot::key(12, $at('2026-12-07 09:00')) => true];
$calculator = $calculate($type, ['taken' => $taken]);
authCheck($starts($calculator->days('2026-12-07', '2026-12-07')['2026-12-07']) === ['09:00', '14:00'], 'A booked date is gone.');
authCheck($calculator->find('2026-12-07T10:00') === null && $calculator->find('2026-12-14T10:00')?->slotId === 12, 'The same slot one week later is free again.');
authCheck($calculator->find('2026-12-07T09:15') === null && $calculator->find('2026-12-08T09:00') === null, 'Times outside the plan are rejected.');

$closed = $calculate($type, ['closures' => ['2026-12-07' => [null], '2026-12-09' => [14]]])->days('2026-12-07', '2026-12-14');
authCheck(array_keys($closed) === ['2026-12-14'], 'Blocked days and blocked slots are not offered.');
$partly = $calculate($type, ['closures' => ['2026-12-07' => [11]]])->days('2026-12-07', '2026-12-07');
authCheck($starts($partly['2026-12-07']) === ['10:00', '14:00'], 'Blocking one slot keeps the others of that day.');

$spring = $calculate($type, ['weekly' => [7 => [[1, 120], [2, 150], [3, 180]]]], $at('2026-03-01 00:00'))->days('2026-03-29', '2026-03-29')['2026-03-29'];
authCheck($starts($spring) === ['03:00'], 'Wall times skipped by daylight saving are no slots: ' . json_encode($starts($spring)));
authCheck($spring[0]->startsAt == $at('2026-03-29 01:00'), 'Summer time moves the UTC instant.');
$autumn = $calculate($type, ['weekly' => [7 => [[1, 540]]]], $at('2026-10-01 00:00'))->days('2026-10-25', '2026-10-25')['2026-10-25'];
authCheck($autumn[0]->startsAt == $at('2026-10-25 08:00') && $autumn[0]->local === '2026-10-25T09:00', 'The local start stays the same after the change back.');

authCheck($starts($calculate([...$type, 'leadMinutes' => 60], [], $at('2026-12-07 08:20'))->days('2026-12-07', '2026-12-07')['2026-12-07']) === ['14:00'], 'The lead time hides starts that are too soon.');
authCheck(array_keys($calculate([...$type, 'windowDays' => 7])->days('2026-12-07', '2026-12-31')) === ['2026-12-07', '2026-12-09'], 'The booking window ends after the configured days.');

authCheck(WeeklyPlan::problem([[1, 540, 30], [1, 570, 30], [2, 540, 60]]) === null, 'Back-to-back slots fit.');
authCheck(str_contains((string) WeeklyPlan::problem([[1, 600, 30], [1, 540, 90]]), 'Montag überschneiden sich die Slots um 09:00 und 10:00'), 'Overlapping slots of one day are named.');
authCheck(str_contains((string) WeeklyPlan::problem([[7, 1410, 45]]), 'nächsten Tag'), 'Slots end on their own day.');
echo "Appointment slots: weekly plan, bookings, blocked dates, daylight saving, lead time, window and overlaps passed.\n";
