<?php

declare(strict_types=1);

use Vizyon\Api\Dates;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';

// "Sprache und Darstellung" decides how website templates show CMS timestamps (stored in UTC).
$berlin = Dates::fromPresentation(['timezone' => 'Europe/Berlin', 'dateFormat' => 'day_month_year', 'timeFormat' => '24h']);
authCheck($berlin->date('2026-11-26T23:30:00+00:00') === '27.11.2026', 'UTC instants move into the website timezone before the date is shown.');
authCheck($berlin->time('2026-11-26T23:30:00+00:00') === '00:30', 'Times use the website timezone.');
authCheck($berlin->dateTime('2026-07-01T12:00:00+00:00') === '01.07.2026, 14:00', 'Daylight saving time is applied.');
authCheck($berlin->iso('2026-11-26T23:30:00+00:00') === '2026-11-27T00:30:00+01:00', 'datetime attributes carry the local offset.');
authCheck($berlin->date('2026-10-09') === '09.10.2026', 'Calendar dates are formatted without a timezone shift.');
authCheck($berlin->date(new DateTimeImmutable('2026-11-26 23:30', new DateTimeZone('UTC'))) === '27.11.2026', 'DateTime objects are converted too.');

$us = Dates::fromPresentation(['timezone' => 'America/New_York', 'dateFormat' => 'month_day_year', 'timeFormat' => '12h']);
authCheck($us->dateTime('2026-11-27T19:05:00+00:00') === '11/27/2026, 2:05 PM', 'US date and 12-hour formats are applied.');

$unset = Dates::fromPresentation(['timezone' => null, 'dateFormat' => null, 'timeFormat' => null]);
authCheck($unset->dateTime('2026-11-26T23:30:00+00:00') === '2026-11-26, 23:30', 'Unset choices fall back to UTC, ISO and 24 hours.');
authCheck(Dates::fromPresentation(['timezone' => 'Mars/Base', 'dateFormat' => 'x'])->date('2026-11-26T23:30:00+00:00') === '2026-11-26', 'Unknown choices never throw.');
foreach ([null, '', 'tomorrow', 'kein Datum', '2026-02-30'] as $invalid) {
    authCheck($berlin->date($invalid) === null && $berlin->dateTime($invalid) === null, 'Unreadable values return null: ' . var_export($invalid, true));
}
echo "Dates: website timezone, date and time formats, calendar dates, fallbacks and invalid values passed.\n";
