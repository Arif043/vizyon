<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Appointment\Model\{AppointmentBooking, CancelToken, LocalTime};
use Vizyon\Feature\Mail\Service\MailOutbox;
use Vizyon\Shared\Http\ApiException;

/** Shows and cancels a booking by its secret token; GET never changes anything. */
final class BookingCancellation
{
    /** Receives the booking store, the serialized writer, e-mails and the cancel deadline. */
    public function __construct(private EntityManagerInterface $manager, private PublicAppointments $public, private AppointmentWriter $writer,
        private BookingMails $mails, private MailOutbox $outbox, private AppointmentRules $rules) {}

    /** Returns the booking summary, whether it can still be cancelled online and the operator contact. */
    public function view(string $token): array
    {
        $context = $this->public->context();
        return $this->summary($this->find($token), $context['zone']);
    }

    /** Cancels a confirmed booking before the deadline; repeating the request after success changes nothing. */
    public function cancel(string $token): array
    {
        $context = $this->public->context(); $booking = $this->find($token);
        $result = $this->writer->run(function () use ($booking, $context): array|string {
            $this->manager->refresh($booking);
            if ($booking->status() === AppointmentBooking::CANCELLED_BY_CUSTOMER) return [];
            if (!$this->cancellable($booking)) return 'closed';
            $booking->changeStatus(AppointmentBooking::CANCELLED_BY_CUSTOMER);
            return $this->mails->customerCancelled($booking, $booking->staff(), $context['zone']);
        });
        if ($result === 'closed') throw new ApiException(409, 'appointment_cancel_closed', 'Dieser Termin kann online nicht mehr abgesagt werden. Bitte nimm direkt Kontakt auf.');
        $this->outbox->deliverNow(...$result);
        return $this->summary($booking, $context['zone']);
    }

    private function summary(AppointmentBooking $booking, \DateTimeZone $zone): array
    {
        $deadline = $this->rules->policy()->cancelDeadline($booking->startsAt());
        return ['booking' => $booking->publicView($zone), 'cancellable' => $this->cancellable($booking),
            'deadline' => $deadline->setTimezone($zone)->format(LocalTime::MOMENT), 'contact' => $this->mails->contact()];
    }

    private function cancellable(AppointmentBooking $booking): bool
    {
        return $booking->status() === AppointmentBooking::CONFIRMED && $this->public->now() < $this->rules->policy()->cancelDeadline($booking->startsAt());
    }

    private function find(string $token): AppointmentBooking
    {
        $hash = CancelToken::hash($token);
        $booking = $hash === null ? null : $this->manager->getRepository(AppointmentBooking::class)->findOneBy(['cancelHash' => $hash]);
        if (!$booking instanceof AppointmentBooking) throw new ApiException(404, 'appointment_booking_missing', 'Diese Buchung wurde nicht gefunden. Bitte den Link aus der E-Mail vollständig öffnen.');
        return $booking;
    }
}
