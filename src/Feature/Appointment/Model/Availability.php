<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Model;

use DateTimeImmutable;
use DateTimeZone;

/** Everything the slot calculation reads, loaded once per request; staff members are ordered by id. */
final readonly class Availability
{
    /**
     * @param array<int, list<array{int, int}>> $weekly weekday 1–7 => periods in minutes
     * @param array<string, list<array{string, ?int, ?int}>> $overrides local date => kind, start, end
     * @param array<int, ?int> $staff staff id => daily limit
     * @param array<int, list<array{DateTimeImmutable, DateTimeImmutable}>> $absences staff id => UTC periods
     * @param array<int, list<array{DateTimeImmutable, DateTimeImmutable, string}>> $bookings staff id => blocked UTC period and local day
     */
    public function __construct(
        public DateTimeZone $zone,
        public array $weekly,
        public array $overrides,
        public array $staff,
        public array $absences,
        public array $bookings,
    ) {}

    /** True when the member is neither absent nor booked during [from, until) and still below the daily limit. */
    public function free(int $staff, DateTimeImmutable $from, DateTimeImmutable $until, string $day): bool
    {
        foreach ($this->absences[$staff] ?? [] as [$start, $end]) if ($start < $until && $end > $from) return false;
        foreach ($this->bookings[$staff] ?? [] as [$start, $end]) if ($start < $until && $end > $from) return false;
        $limit = $this->staff[$staff] ?? null;
        return $limit === null || $this->bookedOn($staff, $day) < $limit;
    }

    /** Counts the member's confirmed bookings that start on a local day. */
    public function bookedOn(int $staff, string $day): int
    {
        return count(array_filter($this->bookings[$staff] ?? [], static fn (array $booking): bool => $booking[2] === $day));
    }
}
