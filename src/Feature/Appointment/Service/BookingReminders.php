<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Service;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Appointment\Model\{AppointmentBooking, BookingPolicy, CancelToken};
use Vizyon\Feature\Mail\Service\MailOutbox;

/** Queues each confirmed booking's reminder once, when its reminder time has come; called by mail:send every minute. */
final class BookingReminders
{
    private const BATCH = 100;

    /** Receives the store, the switch, rules, clock, writer, e-mails and the cancel key. */
    public function __construct(private EntityManagerInterface $manager, private AppointmentAccess $access, private AppointmentRules $rules,
        private PublicAppointments $public, private AppointmentWriter $writer, private BookingMails $mails, private MailOutbox $outbox, private CancelKey $key) {}

    /** Sends the due reminders and returns how many were queued; bookings made after their reminder time get none. */
    public function send(): int
    {
        $policy = $this->rules->policy();
        if (!$this->access->enabled() || $policy->reminderHours === 0) return 0;
        $zone = new DateTimeZone($this->access->website()['timezone']); $now = $this->public->now();
        $mails = $this->writer->run(fn (): array => $this->queue($policy, $zone, $now));
        $this->outbox->deliverNow(...$mails);
        return count($mails);
    }

    private function queue(BookingPolicy $policy, DateTimeZone $zone, DateTimeImmutable $now): array
    {
        $mails = [];
        foreach ($this->due($policy, $now) as $booking) {
            $booking->remind($now);
            if ($booking->createdAt() >= $policy->reminderAt($booking->startsAt())) continue;
            $mails[] = $this->mails->reminder($booking, $this->token($booking), $zone, $now);
        }
        return $mails;
    }

    /** @return list<AppointmentBooking> */
    private function due(BookingPolicy $policy, DateTimeImmutable $now): array
    {
        return $this->manager->createQueryBuilder()->select('b')->from(AppointmentBooking::class, 'b')
            ->where('b.status = :confirmed')->andWhere('b.remindedAt IS NULL')->andWhere('b.anonymizedAt IS NULL')
            ->andWhere('b.startsAt > :now')->andWhere('b.startsAt <= :until')->orderBy('b.startsAt')->addOrderBy('b.id')->setMaxResults(self::BATCH)
            ->setParameter('confirmed', AppointmentBooking::CONFIRMED)->setParameter('now', $now, 'datetime_immutable')
            ->setParameter('until', $now->modify("+{$policy->reminderHours} hours"), 'datetime_immutable')->getQuery()->getResult();
    }

    /** Rebuilds the cancel token; null for bookings without a seed or when the key was replaced. */
    private function token(AppointmentBooking $booking): ?string
    {
        [$seed, $hash] = $booking->cancelSeed();
        if ($seed === null) return null;
        $token = CancelToken::derive($this->key->read(), $seed);
        return hash_equals($hash, (string) CancelToken::hash($token)) ? $token : null;
    }
}
