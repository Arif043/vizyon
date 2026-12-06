<?php

declare(strict_types=1);

use Vizyon\Feature\Appointment\Model\{Availability, OpeningDay, Slot, SlotCalculator};

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';

$zone = new DateTimeZone('Europe/Berlin'); $utc = new DateTimeZone('UTC');
$now = new DateTimeImmutable('2026-12-06 08:00', $utc);
$type = ['duration' => 30, 'bufferBefore' => 0, 'bufferAfter' => 0, 'slotInterval' => 15, 'leadMinutes' => 0, 'windowDays' => 60];
$at = static fn (string $value) => new DateTimeImmutable($value, $utc);
$starts = static fn (array $slots): array => array_map(static fn (Slot $slot): string => substr($slot->local, 11), $slots);
$calculate = static function (array $type, array $parts = [], ?DateTimeImmutable $clock = null) use ($zone, $now): SlotCalculator {
    $availability = new Availability($zone, $parts['weekly'] ?? [1 => [[540, 720]]], $parts['overrides'] ?? [], $parts['staff'] ?? [3 => null, 5 => null],
        $parts['absences'] ?? [], $parts['bookings'] ?? []);
    return new SlotCalculator($type, $availability, $clock ?? $now);
};

authCheck(OpeningDay::windows([[540, 720], [780, 1020]], [['open', 700, 800], ['closed', 900, 960]]) === [[540, 900], [960, 1020]], 'Extra openings join and partial closings cut periods.');
authCheck(OpeningDay::windows([[540, 720]], [['closed', null, null], ['open', 600, 660]]) === [], 'A closed whole day wins over extra openings.');

$days = $calculate($type)->days('2026-12-07', '2026-12-13');
authCheck(array_keys($days) === ['2026-12-07'] && count($days['2026-12-07']) === 11 && $starts($days['2026-12-07'])[10] === '11:30', 'Slots follow the raster inside the opening hours.');
authCheck($days['2026-12-07'][0]->startsAt == $at('2026-12-07 08:00'), 'Local winter times are stored as UTC.');
$buffered = $calculate([...$type, 'bufferBefore' => 10, 'bufferAfter' => 10])->days('2026-12-07', '2026-12-07')['2026-12-07'];
authCheck($starts($buffered)[0] === '09:10' && end($buffered)->local === '2026-12-07T11:10', 'Buffers must lie inside the opening hours too.');
authCheck($buffered[0]->blockedFrom == $at('2026-12-07 08:00') && $buffered[0]->blockedUntil == $at('2026-12-07 08:50'), 'The blocked period includes both buffers.');

$spring = $calculate([...$type, 'slotInterval' => 30], ['weekly' => [7 => [[60, 240]]]], $at('2026-03-01 00:00'))->days('2026-03-29', '2026-03-29')['2026-03-29'];
authCheck($starts($spring) === ['01:00', '01:30', '03:00', '03:30'], 'Wall times skipped by daylight saving are no slots: ' . json_encode($starts($spring)));
authCheck($spring[2]->startsAt == $at('2026-03-29 01:00'), 'Summer time moves the UTC instant.');
$autumn = $calculate($type, ['weekly' => [7 => [[540, 600]]]], $at('2026-10-01 00:00'))->days('2026-10-25', '2026-10-25')['2026-10-25'];
authCheck($autumn[0]->startsAt == $at('2026-10-25 08:00') && $autumn[0]->local === '2026-10-25T09:00', 'The local raster stays the same after the change back.');

$overrides = ['2026-12-07' => [['closed', null, null]], '2026-12-08' => [['open', 600, 660]]];
$days = $calculate($type, ['overrides' => $overrides])->days('2026-12-07', '2026-12-08');
authCheck(array_keys($days) === ['2026-12-08'] && $starts($days['2026-12-08']) === ['10:00', '10:15', '10:30'], 'Exceptions close days and open extra times.');

$absent = ['absences' => [3 => [[$at('2026-12-07 08:00'), $at('2026-12-07 11:00')]], 5 => [[$at('2026-12-07 08:00'), $at('2026-12-07 09:00')]]]];
authCheck($starts($calculate($type, $absent)->days('2026-12-07', '2026-12-07')['2026-12-07'])[0] === '10:00', 'A slot needs one member who is not absent.');
$calculator = $calculate([...$type, 'bufferAfter' => 15], ['bookings' => [3 => [[$at('2026-12-07 08:00'), $at('2026-12-07 08:45'), '2026-12-07']]]]);
$slot = $calculator->find('2026-12-07T10:00');
authCheck($slot !== null && $calculator->freeStaff($slot) === [5, 3], 'The member with fewer bookings that day is assigned first.');
authCheck($calculator->freeStaff($calculator->find('2026-12-07T09:00')) === [5], 'Bookings block their buffers.');
authCheck($calculator->find('2026-12-07T09:05') === null && $calculator->find('2026-12-07T12:00') === null, 'Starts off the raster or after closing are rejected.');
$limited = $calculate($type, ['staff' => [3 => 1], 'bookings' => [3 => [[$at('2026-12-07 08:00'), $at('2026-12-07 08:30'), '2026-12-07']]]]);
authCheck(!isset($limited->days('2026-12-07', '2026-12-07')['2026-12-07']), 'The daily limit closes the remaining day.');
authCheck($calculate([...$type, 'leadMinutes' => 60], [], $at('2026-12-07 08:20'))->days('2026-12-07', '2026-12-07')['2026-12-07'][0]->local === '2026-12-07T10:30', 'The lead time hides starts that are too soon.');
authCheck(array_keys($calculate([...$type, 'windowDays' => 7])->days('2026-12-07', '2026-12-31')) === ['2026-12-07'], 'The booking window ends after the configured days.');
echo "Appointment slots: raster, buffers, daylight saving, exceptions, absences, limits and windows passed.\n";
