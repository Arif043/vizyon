<?php

declare(strict_types=1);

namespace Vizyon\Api;

/** Public PHP contract for websites: bookable appointment types, never staff, bookings or notes. */
interface PublishedAppointments
{
    /** True when cms.json enables appointments. */
    public function enabled(): bool;
    /**
     * Returns active types with at least one weekly slot, localized with fallback to the default language. The location
     * is not part of it: it reaches only people who booked.
     * @return list<array{id: int, name: string, description: string, duration: int}>
     */
    public function services(string $locale): array;
}
