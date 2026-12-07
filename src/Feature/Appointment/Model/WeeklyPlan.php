<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Model;

/** Rules of the weekly plan: one operator takes one appointment at a time, so slots never overlap and end on their day. */
final class WeeklyPlan
{
    private const WEEKDAYS = ['Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag'];

    /**
     * Returns why the slots do not fit together, or null when they do.
     * @param list<array{int, int, int}> $slots weekday, start minute, duration in minutes
     */
    public static function problem(array $slots): ?string
    {
        sort($slots);
        $previous = null;
        foreach ($slots as [$weekday, $start, $duration]) {
            $day = self::WEEKDAYS[$weekday - 1]; $clock = LocalTime::clock($start);
            if ($start + $duration > 1440) return "Der Slot am {$day} um {$clock} würde erst am nächsten Tag enden.";
            if ($previous !== null && $previous[0] === $weekday && $previous[1] + $previous[2] > $start) {
                return "Am {$day} überschneiden sich die Slots um " . LocalTime::clock($previous[1]) . " und {$clock}.";
            }
            $previous = [$weekday, $start, $duration];
        }
        return null;
    }
}
