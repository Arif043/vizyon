<?php

declare(strict_types=1);

namespace Vizyon\Api;

/** Public PHP contract for websites: bookable appointment types, never staff, bookings or notes. */
interface PublishedAppointments
{
    /** True when cms.json enables appointments. */
    public function enabled(): bool;
    /**
     * Returns active types with at least one active staff member, localized with fallback to the default language.
     * @return list<array{id: int, name: string, description: string, duration: int, location: string}>
     */
    public function services(string $locale): array;
}
