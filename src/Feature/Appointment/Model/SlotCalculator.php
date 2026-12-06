<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Model;

use DateTimeImmutable;

/**
 * Turns opening hours, exceptions, absences and bookings into bookable starts. Works per local day,
 * so daylight saving changes move UTC times but never the local raster.
 */
final class SlotCalculator
{
    private DateTimeImmutable $earliest;
    private string $lastDay;

    /** @param array{duration: int, bufferBefore: int, bufferAfter: int, slotInterval: int, leadMinutes: int, windowDays: int} $type */
    public function __construct(private array $type, private Availability $availability, DateTimeImmutable $now)
    {
        $this->earliest = Utc::of($now)->modify('+' . $type['leadMinutes'] . ' minutes');
        $this->lastDay = Utc::of($now)->setTimezone($availability->zone)->modify('+' . $type['windowDays'] . ' days')->format('Y-m-d');
    }

    /**
     * Returns the free slots of each local day from $from to $to (Y-m-d, inclusive); days without slots are left out.
     * @return array<string, list<Slot>>
     */
    public function days(string $from, string $to): array
    {
        $days = [];
        for ($day = $from; $day <= $to && $day <= $this->lastDay; $day = self::next($day)) {
            $slots = array_values(array_filter($this->candidates($day), fn (Slot $slot): bool => $this->freeStaff($slot) !== []));
            if ($slots !== []) $days[$day] = $slots;
        }
        return $days;
    }

    /** Returns the slot that starts at a local moment (Y-m-d\TH:i) if it is on the raster and bookable, else null. */
    public function find(string $local): ?Slot
    {
        $day = substr($local, 0, 10);
        if ($day > $this->lastDay) return null;
        foreach ($this->candidates($day) as $slot) if ($slot->local === $local) return $slot;
        return null;
    }

    /** Returns the ids of members free for a slot, fewest bookings that day first, then the smallest id. */
    public function freeStaff(Slot $slot): array
    {
        $free = array_values(array_filter(array_keys($this->availability->staff),
            fn (int $id): bool => $this->availability->free($id, $slot->blockedFrom, $slot->blockedUntil, $slot->day)));
        usort($free, fn (int $a, int $b): int => [$this->availability->bookedOn($a, $slot->day), $a] <=> [$this->availability->bookedOn($b, $slot->day), $b]);
        return $free;
    }

    /** @return list<Slot> starts on the raster whose period including buffers lies inside an open window */
    private function candidates(string $day): array
    {
        $weekday = (int) (new DateTimeImmutable($day))->format('N');
        $slots = [];
        foreach (OpeningDay::windows($this->availability->weekly[$weekday] ?? [], $this->availability->overrides[$day] ?? []) as [$open, $close]) {
            [$opens, $closes] = [$this->instant($day, $open), $this->instant($day, $close)];
            for ($minute = $open + $this->type['bufferBefore']; $minute < $close; $minute += $this->type['slotInterval']) {
                $slot = $this->slot($day, $minute);
                if ($slot !== null && $slot->blockedFrom >= $opens && $slot->blockedUntil <= $closes && $slot->startsAt >= $this->earliest) $slots[] = $slot;
            }
        }
        return $slots;
    }

    /** Builds the slot for a local minute; null for a wall time that a daylight saving change skips. */
    private function slot(string $day, int $minute): ?Slot
    {
        $local = $day . 'T' . LocalTime::clock($minute);
        $start = $this->instant($day, $minute);
        if ($start->setTimezone($this->availability->zone)->format(LocalTime::MOMENT) !== $local) return null;
        $end = $start->modify('+' . $this->type['duration'] . ' minutes');
        return new Slot($start, $end, $start->modify('-' . $this->type['bufferBefore'] . ' minutes'),
            $end->modify('+' . $this->type['bufferAfter'] . ' minutes'), $local, $day);
    }

    /** Converts a local day and minute (1440 = next midnight) into a UTC instant. */
    private function instant(string $day, int $minute): DateTimeImmutable
    {
        $date = $minute >= 1440 ? self::next($day) : $day;
        $local = new DateTimeImmutable($date . ' ' . LocalTime::clock($minute % 1440), $this->availability->zone);
        return $local->setTimezone(Utc::zone());
    }

    private static function next(string $day): string
    {
        return (new DateTimeImmutable($day . ' 12:00', Utc::zone()))->modify('+1 day')->format('Y-m-d');
    }
}
