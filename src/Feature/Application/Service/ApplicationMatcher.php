<?php

declare(strict_types=1);

namespace Vizyon\Feature\Application\Service;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Appointment\Model\AppointmentBooking;
use Vizyon\Feature\Application\Model\Application;
use Vizyon\Feature\Download\Model\{DownloadLead, DownloadOffer};
use Vizyon\Feature\Download\Service\FunnelCounter;
use Vizyon\Feature\Mail\Service\MailTask;

/**
 * Notes which applicants booked a conversation after applying (same e-mail address, not cancelled). Runs with
 * `vizyon mail:send` and when the dashboard lists applications. A booking counts once per funnel and contact.
 */
final class ApplicationMatcher implements MailTask
{
    /** Applications older than this are no longer matched. */
    private const DAYS = 90;

    /** Receives persistence and the funnel counter. */
    public function __construct(private EntityManagerInterface $manager, private FunnelCounter $counter) {}

    /** Marks the applications with a booking and reports the count. */
    public function run(): string
    {
        $count = 0; $since = new DateTimeImmutable('-' . self::DAYS . ' days', new DateTimeZone('UTC'));
        $open = $this->manager->createQueryBuilder()->select('a')->from(Application::class, 'a')
            ->where('a.bookedAt IS NULL')->andWhere('a.createdAt >= :since')->setParameter('since', $since, 'datetime_immutable')
            ->setMaxResults(500)->getQuery()->getResult();
        foreach ($open as $application) {
            $at = $this->bookedAt($application);
            if ($at === null) continue;
            $application->booked($at); $this->count($application, $at); $count++;
        }
        $this->manager->flush();
        return sprintf('Applications: %d applicants booked a conversation.', $count);
    }

    private function bookedAt(Application $application): ?DateTimeImmutable
    {
        $first = $this->manager->createQueryBuilder()->select('MIN(b.createdAt)')->from(AppointmentBooking::class, 'b')
            ->where('LOWER(b.email) = :email')->andWhere('b.createdAt >= :from')->andWhere('b.status NOT IN (:cancelled)')
            ->setParameter('email', $application->email())->setParameter('from', $application->createdAt(), 'datetime_immutable')
            ->setParameter('cancelled', [AppointmentBooking::CANCELLED_BY_CUSTOMER, AppointmentBooking::CANCELLED_BY_STAFF])
            ->getQuery()->getSingleScalarResult();
        return $first === null ? null : new DateTimeImmutable((string) $first, new DateTimeZone('UTC'));
    }

    /** The contact of the funnel counts it too, so the goal task does not count the same booking again. */
    private function count(Application $application, DateTimeImmutable $at): void
    {
        $offer = $this->manager->find(DownloadOffer::class, $application->offerId());
        if ($offer === null) return;
        $lead = $this->manager->getRepository(DownloadLead::class)->findOneBy(['offer' => $offer, 'email' => $application->email()]);
        if ($lead !== null && $lead->view()['bookedAt'] !== null) return;
        $lead?->booked($at, true);
        $this->counter->count($offer->id(), $application->hook(), 'bookings', $at, $application->originKey());
    }
}
