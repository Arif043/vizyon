<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Service;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Appointment\Model\{AppointmentBooking, AppointmentFeed, CancelToken, FeedToken, IcsCalendar};
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Shared\Http\ApiException;

/**
 * The secret calendar address of all bookings (one way: Vizyon to Google, Outlook or Apple). The feed lists confirmed
 * bookings with type and visitor name only; contact data stays in the CMS, which each event links to.
 */
final class CalendarFeed
{
    private const PAST_DAYS = 30;
    private const FUTURE_DAYS = 365;
    private const LIMIT = 2000;

    /** Receives persistence, permissions, the serialized writer, the private key, the clock and the public origin. */
    public function __construct(private EntityManagerInterface $manager, private AppointmentAccess $access, private AppointmentWriter $writer,
        private CancelKey $key, private PublicAppointments $public, private string $origin, private string $basePath) {}

    /** Returns the subscription address, or null without one or without a public origin, because calendars need an absolute URL. */
    public function url(): ?string
    {
        $feed = $this->origin === '' ? null : $this->row();
        if ($feed === null) return null;
        return rtrim($this->origin, '/') . $this->basePath . '/api/v1/appointments/feeds/' . FeedToken::derive($this->key->read(), $feed->seed()) . '.ics';
    }

    /** Creates the address or replaces it; the previous address stops working at once. */
    public function renew(User $actor): void
    {
        $this->access->context($actor);
        if ($this->origin === '') throw new ApiException(422, 'appointment_origin_missing', 'Für die Kalender-Adresse fehlt WEBSITE_ORIGIN in der .env.');
        [, $hash, $seed] = FeedToken::create($this->key->read()); $now = $this->public->now();
        $this->writer->run(function () use ($hash, $seed, $now): void {
            $feed = $this->row();
            if ($feed === null) $this->manager->persist(new AppointmentFeed($seed, $hash, $now));
            else $feed->replace($seed, $hash, $now);
        });
    }

    /** Deletes the address; subscribed calendars keep their last copy until they notice the error. */
    public function remove(User $actor): void
    {
        $this->access->context($actor);
        $this->writer->run(function (): void {
            $feed = $this->row();
            if ($feed !== null) $this->manager->remove($feed);
        });
    }

    /** Returns the calendar of a token: confirmed bookings from 30 days back to one year ahead. */
    public function calendar(string $token): string
    {
        $this->public->context(); $hash = CancelToken::hash($token);
        $feed = $hash === null ? null : $this->manager->getRepository(AppointmentFeed::class)->findOneBy(['hash' => $hash]);
        if ($feed === null) throw new ApiException(404, 'appointment_feed_not_found', 'Diese Kalender-Adresse gilt nicht mehr.');
        $now = $this->public->now();
        return IcsCalendar::feed('Termine', array_map(fn (AppointmentBooking $booking): array => $this->event($booking), $this->bookings($now)), $now);
    }

    private function row(): ?AppointmentFeed
    {
        return $this->manager->find(AppointmentFeed::class, AppointmentFeed::ID);
    }

    private function bookings(DateTimeImmutable $now): array
    {
        return $this->manager->getRepository(AppointmentBooking::class)->createQueryBuilder('b')
            ->where('b.status = :confirmed')->andWhere('b.startsAt >= :from')->andWhere('b.startsAt < :to')
            ->setParameter('confirmed', AppointmentBooking::CONFIRMED)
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
}
