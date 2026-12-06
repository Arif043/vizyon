<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Service;

use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Appointment\Model\{AppointmentBooking, AppointmentStaff, AppointmentType, BookingInput, BookingPolicy, CancelToken};
use Vizyon\Feature\Mail\Service\MailOutbox;
use Vizyon\Shared\Http\ApiException;

/** Books a visitor into a free slot; the slot is checked again under the appointment lock, so two visitors never get one place. */
final class BookingService
{
    /** Receives the slot source, the serialized writer, e-mails and the attempt budget. */
    public function __construct(private EntityManagerInterface $manager, private PublicAppointments $public, private AppointmentWriter $writer,
        private BookingMails $mails, private MailOutbox $outbox, private BookingRateLimiter $limiter) {}

    /** Returns the public view of the new (or, for a repeated requestId, the earlier) booking. */
    public function book(mixed $input, string $address): array
    {
        $context = $this->public->context();
        $values = BookingInput::read($input, $context['locales'], $context['defaultLocale']);
        if ($values['bot']) return ['booking' => null];
        $this->limiter->consume($address);
        $type = $this->public->type($values['service']);
        $result = $this->writer->run(fn () => $this->reserve($type, $values, $context));
        if (is_string($result)) throw $this->refusal($result);
        [$booking, $mails] = $result;
        $this->outbox->deliverNow(...$mails);
        return ['booking' => $booking->publicView($context['zone']), 'mail' => $this->mails->configured()];
    }

    /** Returns [booking, queued e-mails] or the reason the slot cannot be booked; runs under the lock. */
    private function reserve(AppointmentType $type, array $values, array $context): array|string
    {
        $earlier = $values['requestId'] === null ? null : $this->manager->getRepository(AppointmentBooking::class)->findOneBy(['requestId' => $values['requestId']]);
        if ($earlier !== null) return [$earlier, []];
        if ($this->openBookings($values['email']) >= BookingPolicy::OPEN_PER_EMAIL) return 'email_limit';
        $day = substr($values['start'], 0, 10);
        $calculator = $this->public->calculator($type, $context['zone'], $day, $day);
        $slot = $calculator->find($values['start']);
        $staffId = $slot === null ? null : ($calculator->freeStaff($slot)[0] ?? null);
        if ($staffId === null) return 'taken';
        $staff = $this->manager->find(AppointmentStaff::class, $staffId);
        [$token, $hash] = CancelToken::create();
        $booking = new AppointmentBooking($type, $type->text($values['locale'], $context['defaultLocale']), $staff, $slot, $values, $hash);
        $this->manager->persist($booking); $this->manager->flush();
        return [$booking, $this->mails->booked($booking, $token, $staff, $context['zone'], $this->public->now())];
    }

    private function openBookings(string $email): int
    {
        return (int) $this->manager->createQueryBuilder()->select('COUNT(b.id)')->from(AppointmentBooking::class, 'b')
            ->where('b.email = :email')->andWhere('b.status = :status')->andWhere('b.startsAt > :now')
            ->setParameter('email', $email)->setParameter('status', AppointmentBooking::CONFIRMED)
            ->setParameter('now', $this->public->now(), 'datetime_immutable')->getQuery()->getSingleScalarResult();
    }

    private function refusal(string $reason): ApiException
    {
        if ($reason === 'email_limit') return new ApiException(422, 'appointment_email_limit', 'Mit dieser E-Mail-Adresse sind bereits '
            . BookingPolicy::OPEN_PER_EMAIL . ' Termine gebucht. Bitte zuerst einen absagen.', ['email' => 'Zu viele offene Termine für diese Adresse.']);
        return new ApiException(409, 'appointment_slot_taken', 'Dieses Zeitfenster ist leider nicht mehr frei. Bitte ein anderes wählen.');
    }
}
