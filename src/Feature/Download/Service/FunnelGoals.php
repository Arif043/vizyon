<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Service;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Appointment\Model\AppointmentBooking;
use Vizyon\Feature\Download\Model\DownloadLead;
use Vizyon\Feature\Mail\Service\MailTask;

/**
 * The goal part of `vizyon mail:send`: notes which confirmed contacts booked an appointment with the same address
 * after their request (cancelled bookings do not count). That is the last step of the funnel; a series that stops on bookings ends for them.
 */
final class FunnelGoals implements MailTask
{
    /** Contacts per run; the next run continues. */
    private const BATCH = 200;
    private const CANCELLED = [AppointmentBooking::CANCELLED_BY_CUSTOMER, AppointmentBooking::CANCELLED_BY_STAFF];

    /** Receives the entity manager and the funnel counter. */
    public function __construct(private EntityManagerInterface $manager, private FunnelCounter $counter) {}

    /** Marks the contacts with the time of their booking and reports the count. */
    public function run(): string
    {
        $count = 0;
        foreach ($this->reached() as $lead) {
            $offer = $lead->offer(); $at = $this->bookedAt($lead);
            $lead->booked($at, $offer?->series()['stopOnBooking'] ?? true);
            if ($offer !== null) $this->counter->count($offer->id(), $lead->variant(), 'bookings', $at, $lead->originKey());
            $count++;
        }
        $this->manager->flush();
        return sprintf('Funnel: %d contacts booked an appointment.', $count);
    }

    /** @return list<DownloadLead> */
    private function reached(): array
    {
        $dql = 'SELECT l FROM ' . DownloadLead::class . ' l WHERE l.confirmedAt IS NOT NULL AND l.bookedAt IS NULL AND EXISTS (' . $this->bookings('b.id') . ')';
        return $this->manager->createQuery($dql)->setParameter('cancelled', self::CANCELLED)->setMaxResults(self::BATCH)->getResult();
    }

    /** When the contact booked: the first booking after the request, so old bookings count on their own day. */
    private function bookedAt(DownloadLead $lead): DateTimeImmutable
    {
        $dql = 'SELECT l.id, (' . $this->bookings('MIN(b.createdAt)') . ') AS booked FROM ' . DownloadLead::class . ' l WHERE l.id = :id';
        $row = $this->manager->createQuery($dql)->setParameter('cancelled', self::CANCELLED)->setParameter('id', $lead->view()['id'])->getSingleResult();
        return new DateTimeImmutable((string) $row['booked'], new DateTimeZone('UTC'));
    }

    /** Bookings of the contact's address (any letter case) made after its request and not cancelled. */
    private function bookings(string $select): string
    {
        return "SELECT {$select} FROM " . AppointmentBooking::class . ' b WHERE LOWER(b.email) = l.email AND b.createdAt >= l.requestedAt AND b.status NOT IN (:cancelled)';
    }
}
