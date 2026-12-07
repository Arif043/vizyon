<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Model;

use DateTimeZone;

/** Everything the slot calculation of one type reads, loaded once per request. */
final readonly class Availability
{
    /**
     * @param array<int, list<array{int, int}>> $weekly weekday 1–7 => [slot id, start minute], ordered by start
     * @param array<string, list<?int>> $closures local date => blocked slot ids, null for the whole day
     * @param array<string, true> $taken keys from Slot::key() of confirmed bookings
     */
    public function __construct(
        public DateTimeZone $zone,
        public array $weekly,
        public array $closures,
        public array $taken,
    ) {}

    /** True when the date is blocked as a whole or for this slot. */
    public function closed(string $day, int $slotId): bool
    {
        $blocked = $this->closures[$day] ?? [];
        return in_array(null, $blocked, true) || in_array($slotId, $blocked, true);
    }

    /** True when no confirmed booking holds this slot date. */
    public function free(Slot $slot): bool
    {
        return !isset($this->taken[Slot::key($slot->slotId, $slot->startsAt)]);
    }
}
