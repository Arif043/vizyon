<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Service;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Appointment\Model\{AppointmentBooking, AppointmentStaff, AppointmentType, Availability, LocalTime, OpeningInterval, OpeningOverride, StaffAbsence, Utc};

/** Loads hours, exceptions, staff, absences and confirmed bookings for a range of local days. */
final class AvailabilityLoader
{
    /** Receives the write connection, so bookings see their own transaction. */
    public function __construct(private EntityManagerInterface $manager) {}

    /** Loads the active members offering a type; $exclude leaves one booking out when it is being moved. */
    public function load(AppointmentType $type, DateTimeZone $zone, string $from, string $to, ?int $exclude = null): Availability
    {
        $staff = $this->manager->createQueryBuilder()->select('s')->from(AppointmentStaff::class, 's')->join('s.types', 't')
            ->where('t = :type')->andWhere('s.active = true')->orderBy('s.id')->setParameter('type', $type)->getQuery()->getResult();
        $limits = []; foreach ($staff as $member) $limits[$member->id()] = $member->dailyLimit();
        $start = (new DateTimeImmutable($from . ' 00:00', $zone))->modify('-1 day');
        $end = (new DateTimeImmutable($to . ' 00:00', $zone))->modify('+2 days');
        return new Availability($zone, $this->weekly(), $this->overrides($from, $to), $limits,
            $this->absences(array_keys($limits), $start, $end, $zone), $this->bookings(array_keys($limits), $start, $end, $zone, $exclude));
    }

    private function weekly(): array
    {
        $weekly = [];
        foreach ($this->manager->getRepository(OpeningInterval::class)->findAll() as $interval) {
            $view = $interval->view();
            $weekly[$view['weekday']][] = [LocalTime::minutes($view['start']), LocalTime::minutes($view['end'], true)];
        }
        return $weekly;
    }

    private function overrides(string $from, string $to): array
    {
        $rows = $this->manager->createQueryBuilder()->select('o')->from(OpeningOverride::class, 'o')->where('o.day >= :from')->andWhere('o.day <= :to')
            ->setParameter('from', new DateTimeImmutable($from), 'date_immutable')->setParameter('to', new DateTimeImmutable($to), 'date_immutable')->getQuery()->getResult();
        $overrides = [];
        foreach ($rows as $row) {
            $view = $row->view();
            $overrides[$view['date']][] = [$view['kind'], LocalTime::minutes($view['start']), LocalTime::minutes($view['end'], true)];
        }
        return $overrides;
    }

    private function absences(array $ids, DateTimeImmutable $start, DateTimeImmutable $end, DateTimeZone $zone): array
    {
        if ($ids === []) return [];
        $rows = $this->manager->createQueryBuilder()->select('a')->from(StaffAbsence::class, 'a')->where('IDENTITY(a.staff) IN (:ids)')
            ->andWhere('a.startsAt < :end')->andWhere('a.endsAt > :start')->setParameter('ids', $ids)
            ->setParameter('start', new DateTimeImmutable($start->format('Y-m-d H:i')), 'datetime_immutable')
            ->setParameter('end', new DateTimeImmutable($end->format('Y-m-d H:i')), 'datetime_immutable')->getQuery()->getResult();
        $absences = [];
        foreach ($rows as $row) {
            $view = $row->view(); $local = static fn (string $moment) => DateTimeImmutable::createFromFormat('!' . LocalTime::MOMENT, $moment, $zone)->setTimezone(Utc::zone());
            $absences[$row->staff()->id()][] = [$local($view['start']), $local($view['end'])];
        }
        return $absences;
    }

    private function bookings(array $ids, DateTimeImmutable $start, DateTimeImmutable $end, DateTimeZone $zone, ?int $exclude): array
    {
        if ($ids === []) return [];
        $query = $this->manager->createQueryBuilder()->select('b')->from(AppointmentBooking::class, 'b')->where('IDENTITY(b.staff) IN (:ids)')
            ->andWhere('b.status = :status')->andWhere('b.blockedFrom < :end')->andWhere('b.blockedUntil > :start')
            ->setParameter('ids', $ids)->setParameter('status', AppointmentBooking::CONFIRMED)
            ->setParameter('start', $start->setTimezone(Utc::zone()), 'datetime_immutable')->setParameter('end', $end->setTimezone(Utc::zone()), 'datetime_immutable');
        if ($exclude !== null) $query->andWhere('b.id <> :exclude')->setParameter('exclude', $exclude);
        $bookings = [];
        foreach ($query->getQuery()->getResult() as $booking) {
            [$from, $until] = $booking->blocked();
            $bookings[$booking->staff()->id()][] = [$from, $until, $booking->startsAt()->setTimezone($zone)->format('Y-m-d')];
        }
        return $bookings;
    }
}
