<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Model;

use DateTimeImmutable;

/**
 * Turns the weekly slots of one type, blocked dates and bookings into bookable dates. Works per local day, so
 * daylight saving changes move UTC times but never the local start; a start the change skips is left out.
 */
final class SlotCalculator
{
    private DateTimeImmutable $earliest;
    private string $lastDay;

    /** @param array{duration: int, leadMinutes: int, windowDays: int} $type */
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
            $slots = array_values(array_filter($this->candidates($day), fn (Slot $slot): bool => $this->availability->free($slot)));
            if ($slots !== []) $days[$day] = $slots;
        }
        return $days;
    }

    /** Returns the free slot that starts at a local moment (Y-m-d\TH:i), else null. */
    public function find(string $local): ?Slot
    {
        $day = substr($local, 0, 10);
        if ($day > $this->lastDay) return null;
        foreach ($this->candidates($day) as $slot) if ($slot->local === $local && $this->availability->free($slot)) return $slot;
        return null;
    }

    /** @return list<Slot> the day's weekly slots that are neither blocked nor too soon */
    private function candidates(string $day): array
    {
        $weekday = (int) (new DateTimeImmutable($day))->format('N');
        $slots = [];
        foreach ($this->availability->weekly[$weekday] ?? [] as [$id, $minute]) {
            if ($this->availability->closed($day, $id)) continue;
            $slot = $this->slot($id, $day, $minute);
            if ($slot !== null && $slot->startsAt >= $this->earliest) $slots[] = $slot;
        }
        return $slots;
    }

    /** Builds the slot date for a local minute; null for a wall time that a daylight saving change skips. */
    private function slot(int $id, string $day, int $minute): ?Slot
    {
        $local = $day . 'T' . LocalTime::clock($minute);
        $start = (new DateTimeImmutable($day . ' ' . LocalTime::clock($minute), $this->availability->zone))->setTimezone(Utc::zone());
        if ($start->setTimezone($this->availability->zone)->format(LocalTime::MOMENT) !== $local) return null;
        return new Slot($id, $start, $start->modify('+' . $this->type['duration'] . ' minutes'), $local, $day);
    }

    private static function next(string $day): string
    {
        return (new DateTimeImmutable($day . ' 12:00', Utc::zone()))->modify('+1 day')->format('Y-m-d');
    }
}
