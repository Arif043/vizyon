<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Model;

use DateTimeImmutable;

/** One bookable start with its end and the period it blocks including buffers, all in UTC. */
final readonly class Slot
{
    /** Receives UTC instants; $local is the start as local wall time (Y-m-d\TH:i), $day its local date. */
    public function __construct(
        public DateTimeImmutable $startsAt,
        public DateTimeImmutable $endsAt,
        public DateTimeImmutable $blockedFrom,
        public DateTimeImmutable $blockedUntil,
        public string $local,
        public string $day,
    ) {}

    /** True when this slot's blocked period overlaps [from, until). */
    public function overlaps(DateTimeImmutable $from, DateTimeImmutable $until): bool
    {
        return $from < $this->blockedUntil && $until > $this->blockedFrom;
    }
}
