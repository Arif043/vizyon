<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Service;

use DateTimeImmutable;
use DateTimeZone;
use Vizyon\Feature\Appointment\Model\{AppointmentBooking, AppointmentStaff, BookingMailText, IcsCalendar, Utc};
use Vizyon\Feature\Mail\Model\{MailAttachment, MailMessage, MailSettings, OutboxMail};
use Vizyon\Feature\Mail\Service\{MailOutbox, MailTransport};

/** Queues the booking e-mails with calendar files inside the caller's transaction; delivery follows after commit. */
final class BookingMails
{
    /** Builds cancel links from WEBSITE_ORIGIN only, never from request headers. */
    public function __construct(private MailOutbox $outbox, private MailTransport $transport, private MailSettings $settings,
        private AppointmentRules $rules, private string $origin, private string $basePath) {}

    /** Returns the visitor's cancel page, or null without a configured website origin. */
    public function cancelUrl(string $token): ?string
    {
        return $this->origin === '' ? null : $this->origin . $this->basePath . '/appointments/cancel#' . $token;
    }

    /** True when e-mails can carry cancel links, that is when WEBSITE_ORIGIN is set. */
    public function cancelLinks(): bool { return $this->origin !== ''; }

    /** True when the SMTP host is configured; otherwise e-mails wait in the outbox. */
    public function configured(): bool { return $this->transport->configured(); }

    /** Returns the operator contact for visitors: the sender address, if configured. */
    public function contact(): ?array
    {
        return $this->settings->from === '' ? null : ['name' => $this->settings->fromName, 'email' => $this->settings->from];
    }

    /** Confirms a new booking to the visitor and informs the assigned member; a passed deadline leaves the cancel link out. */
    public function booked(AppointmentBooking $booking, string $token, AppointmentStaff $staff, DateTimeZone $zone, DateTimeImmutable $now): array
    {
        $details = $booking->details();
        return [$this->send('confirmation', $details['email'], $details['name'], $details, $zone, 'PUBLISH', 0, $this->cancel($token, $details['startsAt'], $now)),
            $this->send('staff_booked', $staff->email(), $staff->name(), $details, $zone, 'PUBLISH', 0)];
    }

    /** Reminds the visitor; $token is null when the link cannot be rebuilt (old booking or replaced key). No calendar file. */
    public function reminder(AppointmentBooking $booking, ?string $token, DateTimeZone $zone, DateTimeImmutable $now): OutboxMail
    {
        $details = $booking->details();
        return $this->send('reminder', $details['email'], $details['name'], $details, $zone, null, 0, $token === null ? null : $this->cancel($token, $details['startsAt'], $now));
    }

    /** Informs the member and confirms the cancellation to the visitor. */
    public function customerCancelled(AppointmentBooking $booking, ?AppointmentStaff $staff, DateTimeZone $zone): array
    {
        $details = $booking->details();
        $mails = [$this->send('customer_cancelled', $details['email'], $details['name'], $details, $zone, 'CANCEL', $details['version'])];
        if ($staff !== null) $mails[] = $this->send('staff_cancelled', $staff->email(), $staff->name(), $details, $zone, 'CANCEL', $details['version']);
        return $mails;
    }

    /** Tells the visitor that the operator cancelled, with the reason if one was given. */
    public function operatorCancelled(AppointmentBooking $booking, DateTimeZone $zone): array
    {
        $details = $booking->details();
        return [$this->send('operator_cancelled', $details['email'], $details['name'], $details, $zone, 'CANCEL', $details['version'])];
    }

    /** Removes the appointment from the previous member's calendar and sends it to the new one. */
    public function reassigned(AppointmentBooking $booking, ?AppointmentStaff $previous, AppointmentStaff $next, DateTimeZone $zone): array
    {
        $details = $booking->details();
        $mails = [$this->send('staff_booked', $next->email(), $next->name(), $details, $zone, 'PUBLISH', $details['version'])];
        if ($previous !== null) $mails[] = $this->send('staff_reassigned', $previous->email(), $previous->name(), $details, $zone, 'CANCEL', $details['version']);
        return $mails;
    }

    /** Returns the cancel link with its deadline, or null without WEBSITE_ORIGIN or after the deadline. */
    private function cancel(string $token, DateTimeImmutable $startsAt, DateTimeImmutable $now): ?array
    {
        $url = $this->cancelUrl($token); $deadline = $this->rules->policy()->cancelDeadline($startsAt);
        return $url === null || $deadline <= $now ? null : ['url' => $url, 'deadline' => $deadline];
    }

    private function send(string $kind, string $to, string $name, array $details, DateTimeZone $zone, ?string $method, int $sequence, ?array $cancel = null): OutboxMail
    {
        [$subject, $lines] = BookingMailText::compose($kind, $details, $zone, $cancel);
        $files = $method === null ? [] : [$this->calendar($details, $method, $sequence)];
        return $this->outbox->queue(new MailMessage('appointment.' . $kind, $to, $name, $subject, implode("\n", $lines) . "\n", $this->html($lines), $files));
    }

    private function calendar(array $details, string $method, int $sequence): MailAttachment
    {
        $calendar = IcsCalendar::event($method, ['uid' => 'appointment-' . $details['calendarId'] . '@' . $this->host(), 'sequence' => $sequence,
            'startsAt' => $details['startsAt'], 'endsAt' => $details['endsAt'], 'summary' => $details['typeName'], 'location' => $details['location'],
            'description' => '', 'organizer' => $this->settings->from === '' ? null : $this->settings->from], Utc::now());
        return new MailAttachment($method === 'CANCEL' ? 'cancel.ics' : 'appointment.ics', 'text/calendar', $calendar);
    }

    private function html(array $lines): string
    {
        $paragraphs = array_map(static function (string $line): string {
            $escaped = htmlspecialchars($line, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            return '<p>' . preg_replace('~https?://[^\s<]+~', '<a href="$0">$0</a>', $escaped) . '</p>';
        }, array_filter($lines, static fn (string $line): bool => $line !== ''));
        return '<!DOCTYPE html><html><body>' . implode('', $paragraphs) . '</body></html>';
    }

    private function host(): string
    {
        return parse_url($this->origin, PHP_URL_HOST) ?: 'vizyon.invalid';
    }
}
