<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Service;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Appointment\Model\{AppointmentBooking, AppointmentStaff, AppointmentType, FieldReader, LocalTime};
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Shared\Http\ApiException;

/** Booking list and the CMS actions on one booking: cancel, no-show, note and assigning another free member. */
final class BookingAdmin
{
    private const STATUSES = [AppointmentBooking::CONFIRMED, AppointmentBooking::CANCELLED_BY_CUSTOMER, AppointmentBooking::CANCELLED_BY_STAFF, AppointmentBooking::NO_SHOW];

    /** Receives the store, permissions, slot checks, the writer and e-mails. */
    public function __construct(private EntityManagerInterface $manager, private AppointmentAccess $access, private PublicAppointments $public,
        private AppointmentWriter $writer, private BookingChanges $changes, private AppointmentRules $rules) {}

    /** Lists bookings that start in a range of local days (default: today and the next 13 days), with optional filters. */
    public function listing(User $actor, array $query): array
    {
        $context = $this->access->context($actor); $zone = new DateTimeZone($context['timezone']);
        [$from, $to] = $this->range($query, $zone);
        $builder = $this->manager->createQueryBuilder()->select('b')->from(AppointmentBooking::class, 'b')
            ->where('b.startsAt >= :from')->andWhere('b.startsAt < :to')->orderBy('b.startsAt')->addOrderBy('b.id')->setMaxResults(500)
            ->setParameter('from', $this->instant($from, $zone), 'datetime_immutable')->setParameter('to', $this->instant($to, $zone, 1), 'datetime_immutable');
        foreach (['staff' => 'IDENTITY(b.staff)', 'type' => 'IDENTITY(b.type)'] as $key => $field) {
            if (isset($query[$key]) && $query[$key] !== '') $builder->andWhere("{$field} = :{$key}")->setParameter($key, $this->id($query[$key]));
        }
        if (isset($query['status']) && $query['status'] !== '') $builder->andWhere('b.status = :status')->setParameter('status', $this->status($query['status']));
        $bookings = array_map(static fn (AppointmentBooking $booking): array => $booking->view($zone), $builder->getQuery()->getResult());
        return ['timezone' => $context['timezone'], 'from' => $from, 'to' => $to, 'bookings' => $bookings, ...$this->filters($context), 'mail' => $this->changes->mailState()];
    }

    /** Returns one booking with the members it could be moved to. */
    public function detail(User $actor, int $id): array
    {
        $zone = new DateTimeZone($this->access->context($actor)['timezone']);
        return $this->present($this->booking($id), $zone);
    }

    /** Applies one versioned action and returns the fresh detail. */
    public function change(User $actor, int $id, string $action, mixed $input): array
    {
        $zone = new DateTimeZone($this->access->context($actor)['timezone']); $booking = $this->booking($id);
        $values = $this->changes->read($action, $input); FieldReader::version($input, $booking->version());
        $mails = $this->writer->run(function () use ($booking, $action, $values, $input, $zone): array|string {
            $this->writer->current($booking, $input);
            return $this->changes->apply($booking, $action, $values, $zone, fn () => $this->candidates($booking, $zone));
        });
        if ($mails === BookingChanges::UNAVAILABLE) throw BookingChanges::unavailable();
        $this->changes->deliver($mails);
        return $this->present($booking, $zone);
    }

    private function present(AppointmentBooking $booking, DateTimeZone $zone): array
    {
        $candidates = array_map(static fn (AppointmentStaff $staff): array => ['id' => $staff->id(), 'name' => $staff->name()], $this->candidates($booking, $zone));
        return ['booking' => $booking->view($zone), 'candidates' => $candidates, 'cancelHours' => $this->rules->policy()->cancelHours];
    }

    /** @return list<AppointmentStaff> active members of the type who are free for the booked period, without the current one */
    private function candidates(AppointmentBooking $booking, DateTimeZone $zone): array
    {
        $type = $booking->type();
        if ($type === null || $booking->status() !== AppointmentBooking::CONFIRMED) return [];
        $slot = $booking->slot($zone);
        $free = $this->public->calculator($type, $zone, $slot->day, $slot->day, $booking->id())->freeStaff($slot);
        $ids = array_values(array_filter($free, static fn (int $id): bool => $id !== $booking->staff()?->id())); sort($ids);
        return array_map(fn (int $id): AppointmentStaff => $this->manager->find(AppointmentStaff::class, $id), $ids);
    }

    private function filters(array $context): array
    {
        $staff = $this->manager->getRepository(AppointmentStaff::class)->findBy([], ['name' => 'ASC']);
        $types = $this->manager->getRepository(AppointmentType::class)->findBy([], ['position' => 'ASC', 'id' => 'ASC']);
        return ['staff' => array_map(static fn (AppointmentStaff $member): array => ['id' => $member->id(), 'name' => $member->name()], $staff),
            'types' => array_map(static fn (AppointmentType $type): array => ['id' => $type->id(), 'name' => $type->text($context['defaultLocale'] ?? '', $context['defaultLocale'])['name']], $types)];
    }

    private function range(array $query, DateTimeZone $zone): array
    {
        $today = (new DateTimeImmutable('now', $zone))->format('Y-m-d');
        $from = LocalTime::date($query['from'] ?? $today); $to = LocalTime::date($query['to'] ?? (new DateTimeImmutable($today))->modify('+13 days')->format('Y-m-d'));
        if ($from === null || $to === null || $to < $from || $from->diff($to)->days > 92) throw new ApiException(422, 'invalid_appointment_range', 'Bitte einen Zeitraum von höchstens 93 Tagen wählen.');
        return [$from->format('Y-m-d'), $to->format('Y-m-d')];
    }

    private function instant(string $day, DateTimeZone $zone, int $plusDays = 0): DateTimeImmutable
    {
        return (new DateTimeImmutable($day . ' 00:00', $zone))->modify("+{$plusDays} days")->setTimezone(new DateTimeZone('UTC'));
    }

    private function id(mixed $value): int
    {
        if (!is_string($value) || preg_match('/\A[1-9][0-9]{0,8}\z/', $value) !== 1) throw new ApiException(422, 'invalid_appointment_filter', 'Ungültiger Filter.');
        return (int) $value;
    }

    private function status(mixed $value): string
    {
        if (!in_array($value, self::STATUSES, true)) throw new ApiException(422, 'invalid_appointment_filter', 'Ungültiger Filter.');
        return $value;
    }

    private function booking(int $id): AppointmentBooking
    {
        $booking = $this->manager->find(AppointmentBooking::class, $id);
        if (!$booking instanceof AppointmentBooking) throw new ApiException(404, 'appointment_booking_missing', 'Diese Buchung gibt es nicht mehr.');
        return $booking;
    }
}
