<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Service;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Appointment\Model\{AppointmentBooking, AppointmentStaff, AppointmentStaffFeed, CancelToken, FeedToken, IcsCalendar};
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Shared\Http\ApiException;

/**
 * Secret calendar addresses per staff member (one way: Vizyon to Google, Outlook or Apple). The feed lists confirmed
 * bookings with type and visitor name only; contact data stays in the CMS, which each event links to.
 */
final class StaffFeeds
{
    private const PAST_DAYS = 30;
    private const FUTURE_DAYS = 365;
    private const LIMIT = 2000;

    /** Receives persistence, permissions, the serialized writer, the private key, the clock and the public origin. */
    public function __construct(private EntityManagerInterface $manager, private AppointmentAccess $access, private AppointmentWriter $writer,
        private CancelKey $key, private PublicAppointments $public, private string $origin, private string $basePath) {}

    /** Returns the subscription address per staff id; empty without a public origin, because calendars need an absolute URL. */
    public function urls(): array
    {
        if ($this->origin === '') return [];
        $urls = [];
        foreach ($this->manager->getRepository(AppointmentStaffFeed::class)->findAll() as $feed) {
            $urls[$feed->staff()->id()] = rtrim($this->origin, '/') . $this->basePath . '/api/v1/appointments/feeds/' . FeedToken::derive($this->key->read(), $feed->seed()) . '.ics';
        }
        return $urls;
    }

    /** Creates the address of a staff member or replaces it; the previous address stops working at once. */
    public function renew(User $actor, int $staffId): void
    {
        $this->access->context($actor); $this->requireOrigin(); $staff = $this->staff($staffId);
        [, $hash, $seed] = FeedToken::create($this->key->read()); $now = $this->public->now();
        $this->writer->run(function () use ($staff, $hash, $seed, $now): void {
            $feed = $this->manager->getRepository(AppointmentStaffFeed::class)->findOneBy(['staff' => $staff]);
            if ($feed === null) $this->manager->persist(new AppointmentStaffFeed($staff, $seed, $hash, $now));
            else $feed->replace($seed, $hash, $now);
        });
    }

    /** Deletes the address; subscribed calendars keep their last copy until they notice the error. */
    public function remove(User $actor, int $staffId): void
    {
        $this->access->context($actor); $staff = $this->staff($staffId);
        $this->writer->run(function () use ($staff): void {
            $feed = $this->manager->getRepository(AppointmentStaffFeed::class)->findOneBy(['staff' => $staff]);
            if ($feed !== null) $this->manager->remove($feed);
        });
    }

    /** Returns the calendar of a token: confirmed bookings from 30 days back to one year ahead. */
    public function calendar(string $token): string
    {
        $this->public->context(); $hash = CancelToken::hash($token);
        $feed = $hash === null ? null : $this->manager->getRepository(AppointmentStaffFeed::class)->findOneBy(['hash' => $hash]);
        if ($feed === null) throw new ApiException(404, 'appointment_feed_not_found', 'Diese Kalender-Adresse gilt nicht mehr.');
        $now = $this->public->now(); $staff = $feed->staff();
        $events = array_map(fn (AppointmentBooking $booking): array => $this->event($booking), $this->bookings($staff, $now));
        return IcsCalendar::feed('Termine ' . $staff->name(), $events, $now);
    }

    private function bookings(AppointmentStaff $staff, DateTimeImmutable $now): array
    {
        return $this->manager->getRepository(AppointmentBooking::class)->createQueryBuilder('b')
            ->where('b.staff = :staff')->andWhere('b.status = :confirmed')->andWhere('b.startsAt >= :from')->andWhere('b.startsAt < :to')
            ->setParameter('staff', $staff)->setParameter('confirmed', AppointmentBooking::CONFIRMED)
            ->setParameter('from', $now->modify('-' . self::PAST_DAYS . ' days'), 'datetime_immutable')
            ->setParameter('to', $now->modify('+' . self::FUTURE_DAYS . ' days'), 'datetime_immutable')
            ->orderBy('b.startsAt')->setMaxResults(self::LIMIT)->getQuery()->getResult();
    }

    private function event(AppointmentBooking $booking): array
    {
        $details = $booking->details(); $name = $details['name'] === '' ? 'Anonymisiert' : $details['name'];
        $link = rtrim($this->origin, '/') . $this->basePath . '/admin#appointments/bookings/' . $details['id'];
        return ['uid' => 'appointment-feed-' . $details['calendarId'] . '@' . (parse_url($this->origin, PHP_URL_HOST) ?: 'vizyon.invalid'),
            'sequence' => $details['version'], 'startsAt' => $details['startsAt'], 'endsAt' => $details['endsAt'],
            'summary' => $details['typeName'] . ': ' . $name, 'location' => $details['location'],
            'description' => 'Kontakt und Nachricht im CMS: ' . $link, 'organizer' => null];
    }

    private function requireOrigin(): void
    {
        if ($this->origin === '') throw new ApiException(422, 'appointment_origin_missing', 'Für Kalender-Adressen fehlt WEBSITE_ORIGIN in der .env.');
    }

    private function staff(int $id): AppointmentStaff
    {
        return $this->manager->find(AppointmentStaff::class, $id) ?? throw new ApiException(404, 'appointment_staff_not_found', 'Diesen Mitarbeiter gibt es nicht mehr. Bitte neu laden.');
    }
}
