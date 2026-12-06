<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Appointment\Model\AppointmentBooking;
use Vizyon\Feature\Mail\Service\MailOutbox;

/** Removes contact data after the retention period; time, type, staff and status stay for the statistics. Runs even when the module is switched off. */
final class BookingRetention
{
    /** Receives the store, rules, clock, writer and the outbox whose finished appointment e-mails are deleted too. */
    public function __construct(private EntityManagerInterface $manager, private AppointmentRules $rules, private PublicAppointments $public,
        private AppointmentWriter $writer, private MailOutbox $outbox) {}

    /** Anonymizes bookings that ended before the cutoff and returns how many. */
    public function anonymize(): int
    {
        $now = $this->public->now(); $cutoff = $this->rules->policy()->retentionCutoff($now);
        $count = $this->writer->run(fn (): int => $this->manager->createQueryBuilder()->update(AppointmentBooking::class, 'b')
            ->set('b.name', "''")->set('b.email', "''")->set('b.phone', "''")->set('b.message', "''")->set('b.note', "''")->set('b.cancelReason', "''")
            ->set('b.requestId', 'NULL')->set('b.cancelSeed', 'NULL')->set('b.anonymizedAt', ':now')->set('b.updatedAt', ':now')->set('b.version', 'b.version + 1')
            ->where('b.anonymizedAt IS NULL')->andWhere('b.endsAt < :cutoff')
            ->setParameter('now', $now, 'datetime_immutable')->setParameter('cutoff', $cutoff, 'datetime_immutable')->getQuery()->execute());
        $this->outbox->purge('appointment.', $cutoff);
        return $count;
    }
}
