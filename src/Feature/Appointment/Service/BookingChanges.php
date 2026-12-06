<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Service;

use Closure;
use DateTimeZone;
use Vizyon\Feature\Appointment\Model\{AppointmentBooking, AppointmentStaff, FieldReader};
use Vizyon\Feature\Mail\Service\MailOutbox;
use Vizyon\Shared\Http\ApiException;

/** Validates and applies the CMS actions on a booking; e-mails are queued in the same transaction. */
final class BookingChanges
{
    public const UNAVAILABLE = 'unavailable';
    private const FIELDS = ['cancel' => ['reason'], 'no-show' => [], 'confirm' => [], 'note' => ['note'], 'assign' => ['staffId']];

    /** Receives e-mails, the outbox and the clock. */
    public function __construct(private BookingMails $mails, private MailOutbox $outbox, private PublicAppointments $public) {}

    /** Validates the body of an action before the transaction starts. */
    public function read(string $action, mixed $input): array
    {
        $fields = FieldReader::from($input, ['version', ...self::FIELDS[$action]]);
        $values = match ($action) {
            'note' => ['note' => $fields->text('note', 0, 2000, true)],
            'cancel' => ['reason' => $fields->text('reason', 0, 500, true)],
            'assign' => ['staffId' => $fields->int('staffId', 1, PHP_INT_MAX)],
            default => [],
        };
        $fields->done();
        return $values;
    }

    /** Applies an action under the lock; returns the queued e-mails or UNAVAILABLE. $candidates lists members free for the booking. */
    public function apply(AppointmentBooking $booking, string $action, array $values, DateTimeZone $zone, Closure $candidates): array|string
    {
        $status = $booking->status();
        if ($action === 'note') { $booking->annotate($values['note']); return []; }
        if ($action === 'cancel' && $status === AppointmentBooking::CONFIRMED) {
            $booking->changeStatus(AppointmentBooking::CANCELLED_BY_STAFF, $values['reason']);
            return $this->mails->operatorCancelled($booking, $zone);
        }
        if ($action === 'no-show' && $status === AppointmentBooking::CONFIRMED && $booking->startsAt() <= $this->public->now()) {
            $booking->changeStatus(AppointmentBooking::NO_SHOW); return [];
        }
        if ($action === 'confirm' && $status === AppointmentBooking::NO_SHOW) { $booking->changeStatus(AppointmentBooking::CONFIRMED); return []; }
        if ($action === 'assign') return $this->assign($booking, $values['staffId'], $zone, $candidates);
        return self::UNAVAILABLE;
    }

    /** Sends queued e-mails after the commit. */
    public function deliver(array $mails): void { $this->outbox->deliverNow(...$mails); }

    /** Tells the CMS whether e-mails leave the server and whether they can carry cancel links. */
    public function mailState(): array
    {
        return ['configured' => $this->mails->configured(), 'cancelLinks' => $this->mails->cancelLinks()];
    }

    /** The refusal for an action that does not fit the booking (any more). */
    public static function unavailable(): ApiException
    {
        return new ApiException(409, 'appointment_action_unavailable', 'Diese Aktion passt nicht (mehr) zur Buchung. Bitte neu laden.');
    }

    private function assign(AppointmentBooking $booking, int $staffId, DateTimeZone $zone, Closure $candidates): array|string
    {
        $next = array_values(array_filter($candidates(), static fn (AppointmentStaff $staff): bool => $staff->id() === $staffId))[0] ?? null;
        if ($next === null) return self::UNAVAILABLE;
        $previous = $booking->staff();
        $booking->assign($next);
        return $this->mails->reassigned($booking, $previous, $next, $zone);
    }
}
