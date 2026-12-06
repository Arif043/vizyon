<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Service;

use DateTimeImmutable;
use DateTimeZone;
use Vizyon\Feature\Appointment\Model\{AppointmentBooking, LocalTime};
use Vizyon\Feature\Auth\Model\User;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Shared\Http\ApiException;

/** Counts bookings by appointment day in the website time zone; anonymized bookings still count. */
final class BookingMetrics
{
    private const KEYS = ['total', 'held', 'upcoming', 'noShow', 'cancelledByCustomer', 'cancelledByStaff'];

    /** Receives the store, permissions and the clock. */
    public function __construct(private EntityManagerInterface $manager, private AppointmentAccess $access, private PublicAppointments $public) {}

    /** Returns totals, rates and one row per appointment type for bookings starting between two local days (at most 366 days). */
    public function report(User $actor, mixed $from, mixed $to): array
    {
        $timezone = $this->access->context($actor)['timezone']; $zone = new DateTimeZone($timezone);
        [$first, $last] = $this->range($from, $to);
        $rows = $this->rows($this->instant($first, $zone), $this->instant($last->modify('+1 day'), $zone));
        $types = array_map(fn (array $row): array => ['name' => $row['typeName'], ...$this->counts($row)], $rows);
        $summary = array_fill_keys(self::KEYS, 0);
        foreach ($types as $type) foreach (self::KEYS as $key) $summary[$key] += $type[$key];
        return ['from' => $first->format('Y-m-d'), 'to' => $last->format('Y-m-d'), 'timezone' => $timezone, 'summary' => $this->rates($summary), 'types' => $types];
    }

    private function rows(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $count = static fn (string $condition): string => "SUM(CASE WHEN {$condition} THEN 1 ELSE 0 END)";
        return $this->manager->createQueryBuilder()->select('b.typeName', 'COUNT(b.id) AS total')
            ->addSelect($count("b.status = 'confirmed' AND b.startsAt < :now") . ' AS held', $count("b.status = 'confirmed' AND b.startsAt >= :now") . ' AS upcoming')
            ->addSelect($count("b.status = 'no_show'") . ' AS noShow', $count("b.status = 'cancelled_by_customer'") . ' AS cancelledByCustomer')
            ->addSelect($count("b.status = 'cancelled_by_staff'") . ' AS cancelledByStaff')
            ->from(AppointmentBooking::class, 'b')->where('b.startsAt >= :from')->andWhere('b.startsAt < :to')->groupBy('b.typeName')->orderBy('total', 'DESC')->addOrderBy('b.typeName')
            ->setParameter('from', $from, 'datetime_immutable')->setParameter('to', $to, 'datetime_immutable')
            ->setParameter('now', $this->public->now(), 'datetime_immutable')->getQuery()->getArrayResult();
    }

    private function counts(array $row): array
    {
        return $this->rates(array_map('intval', array_intersect_key($row, array_flip(self::KEYS))));
    }

    /** Adds the no-show share of past appointments and the cancellation share of all bookings, in percent. */
    private function rates(array $counts): array
    {
        $past = $counts['held'] + $counts['noShow']; $cancelled = $counts['cancelledByCustomer'] + $counts['cancelledByStaff'];
        return [...$counts, 'noShowRate' => $past ? round(100 * $counts['noShow'] / $past, 1) : 0, 'cancellationRate' => $counts['total'] ? round(100 * $cancelled / $counts['total'], 1) : 0];
    }

    private function range(mixed $from, mixed $to): array
    {
        $first = LocalTime::date($from); $last = LocalTime::date($to);
        if ($first === null || $last === null || $last < $first || $first->diff($last)->days > 365) {
            throw new ApiException(422, 'invalid_appointment_range', 'Bitte einen Zeitraum von höchstens 366 Tagen wählen.');
        }
        return [$first, $last];
    }

    private function instant(DateTimeImmutable $day, DateTimeZone $zone): DateTimeImmutable
    {
        return (new DateTimeImmutable($day->format('Y-m-d') . ' 00:00', $zone))->setTimezone(new DateTimeZone('UTC'));
    }
}
