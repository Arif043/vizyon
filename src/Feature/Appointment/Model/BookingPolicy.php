<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Model;

use DateTimeImmutable;

/** Booking rules: the editable ones come from AppointmentSettings, the abuse limits stay fixed. */
final readonly class BookingPolicy
{
    /** Booking attempts per visitor address and hour. */
    public const ATTEMPTS_PER_HOUR = 5;
    /** Longest range of days one slot request may cover. */
    public const SLOT_DAYS = 31;
    /** Default values and allowed ranges of the editable rules. */
    public const RULES = [
        'cancelHours' => [24, 0, 168], 'reminderHours' => [48, 0, 168], 'retentionMonths' => [6, 1, 60], 'openPerEmail' => [3, 1, 20],
    ];

    /** Holds hours before the start for online cancellation and the reminder (0 = none), months of retention and open bookings per address. */
    public function __construct(public int $cancelHours = 24, public int $reminderHours = 48, public int $retentionMonths = 6, public int $openPerEmail = 3) {}

    /** Returns the last moment of online cancellation for a start. */
    public function cancelDeadline(DateTimeImmutable $startsAt): DateTimeImmutable
    {
        return $startsAt->modify('-' . $this->cancelHours . ' hours');
    }

    /** Returns when the reminder for a start is due, or null when reminders are off. */
    public function reminderAt(DateTimeImmutable $startsAt): ?DateTimeImmutable
    {
        return $this->reminderHours === 0 ? null : $startsAt->modify('-' . $this->reminderHours . ' hours');
    }

    /** Returns the end before which contact data is anonymized. */
    public function retentionCutoff(DateTimeImmutable $now): DateTimeImmutable
    {
        return $now->modify('-' . $this->retentionMonths . ' months');
    }

    /** Returns the editable rules for the CMS. */
    public function view(): array
    {
        return ['cancelHours' => $this->cancelHours, 'reminderHours' => $this->reminderHours,
            'retentionMonths' => $this->retentionMonths, 'openPerEmail' => $this->openPerEmail];
    }
}
