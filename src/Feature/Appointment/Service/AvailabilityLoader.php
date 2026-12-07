<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Service;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Appointment\Model\{AppointmentBooking, AppointmentClosure, AppointmentSlot, AppointmentType, Availability, Utc};

/** Loads a type's weekly slots, the blocked dates and the confirmed bookings for a range of local days. */
final class AvailabilityLoader
{
    /** Receives the write connection, so bookings see their own transaction. */
    public function __construct(private EntityManagerInterface $manager) {}

    /** Loads what SlotCalculator needs for one type between two local days. */
    public function load(AppointmentType $type, DateTimeZone $zone, string $from, string $to): Availability
    {
        $slots = $this->manager->getRepository(AppointmentSlot::class)->findBy(['type' => $type], ['weekday' => 'ASC', 'startMinute' => 'ASC']);
        $weekly = [];
        foreach ($slots as $slot) { [$weekday, $minute] = $slot->when(); $weekly[$weekday][] = [(int) $slot->id(), $minute]; }
        return new Availability($zone, $weekly, $this->closures($from, $to), $this->taken($slots, $zone, $from, $to));
    }

    private function closures(string $from, string $to): array
    {
        $rows = $this->manager->createQueryBuilder()->select('c')->from(AppointmentClosure::class, 'c')->where('c.day >= :from')->andWhere('c.day <= :to')
            ->setParameter('from', new DateTimeImmutable($from), 'date_immutable')->setParameter('to', new DateTimeImmutable($to), 'date_immutable')->getQuery()->getResult();
        $closures = [];
        foreach ($rows as $row) { [$day, $slot] = $row->blocks(); $closures[$day][] = $slot; }
        return $closures;
    }

    /** @param list<AppointmentSlot> $slots */
    private function taken(array $slots, DateTimeZone $zone, string $from, string $to): array
    {
        if ($slots === []) return [];
        $rows = $this->manager->createQueryBuilder()->select('b')->from(AppointmentBooking::class, 'b')
            ->where('b.slot IN (:slots)')->andWhere('b.status = :status')->andWhere('b.startsAt >= :start')->andWhere('b.startsAt < :end')
            ->setParameter('slots', $slots)->setParameter('status', AppointmentBooking::CONFIRMED)
            ->setParameter('start', (new DateTimeImmutable($from . ' 00:00', $zone))->modify('-1 day')->setTimezone(Utc::zone()), 'datetime_immutable')
            ->setParameter('end', (new DateTimeImmutable($to . ' 00:00', $zone))->modify('+2 days')->setTimezone(Utc::zone()), 'datetime_immutable')
            ->getQuery()->getResult();
        $taken = [];
        foreach ($rows as $booking) if (($key = $booking->occupies()) !== null) $taken[$key] = true;
        return $taken;
    }
}
