<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Model;

use DateTimeImmutable;

/** One date of a weekly slot with its start and end in UTC. */
final readonly class Slot
{
    /** Receives the weekly slot id and UTC instants; $local is the start as local wall time (Y-m-d\TH:i), $day its local date. */
    public function __construct(
        public int $slotId,
        public DateTimeImmutable $startsAt,
        public DateTimeImmutable $endsAt,
        public string $local,
        public string $day,
    ) {}

    /** Identifies one date of a weekly slot; a confirmed booking with the same key takes it. */
    public static function key(int $slotId, DateTimeImmutable $startsAt): string
    {
        return $slotId . '@' . Utc::of($startsAt)->format('Y-m-d\TH:i');
    }
}
