<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Model;

use DateTimeImmutable;

/** Fixed booking rules until the settings tab (stage 4) makes them editable. */
final class BookingPolicy
{
    /** Visitors may cancel online until this many hours before the start. */
    public const CANCEL_HOURS = 24;
    /** Upcoming confirmed bookings allowed per e-mail address. */
    public const OPEN_PER_EMAIL = 3;
    /** Booking attempts per visitor address and hour. */
    public const ATTEMPTS_PER_HOUR = 5;
    /** Longest range of days one slot request may cover. */
    public const SLOT_DAYS = 31;

    /** Returns the last moment of online cancellation for a start. */
    public static function cancelDeadline(DateTimeImmutable $startsAt): DateTimeImmutable
    {
        return $startsAt->modify('-' . self::CANCEL_HOURS . ' hours');
    }
}
