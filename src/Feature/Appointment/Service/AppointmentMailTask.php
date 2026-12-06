<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Service;

use Vizyon\Feature\Mail\Service\MailTask;

/** The appointment part of `vizyon mail:send`: reminders, then anonymization. */
final class AppointmentMailTask implements MailTask
{
    /** Receives both jobs. */
    public function __construct(private BookingReminders $reminders, private BookingRetention $retention) {}

    /** Runs both jobs once and reports the counts. */
    public function run(): string
    {
        return sprintf('Appointments: %d reminders queued, %d bookings anonymized.', $this->reminders->send(), $this->retention->anonymize());
    }
}
