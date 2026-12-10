<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Service;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Api\PublishedAppointments;
use Vizyon\Feature\Appointment\Model\{AppointmentSlot, AppointmentType, BookingPolicy, LocalTime, Slot, SlotCalculator, Utc};
use Vizyon\Shared\Http\ApiException;

/** Lists bookable types and free slot dates for visitors; never shows other bookings. */
final class PublicAppointments implements PublishedAppointments
{
    /** @param Closure(): DateTimeImmutable|null $clock */
    public function __construct(private EntityManagerInterface $manager, private AppointmentAccess $access,
        private AvailabilityLoader $loader, private ?Closure $clock = null) {}

    /** True when cms.json enables appointments. */
    public function enabled(): bool { return $this->access->enabled(); }

    /** Returns zone, locales and default locale; 404 while the module is off. */
    public function context(): array
    {
        if (!$this->enabled()) throw new ApiException(404, 'appointments_disabled', 'Terminbuchung ist nicht verfügbar.');
        $website = $this->access->website();
        return [...$website, 'zone' => new DateTimeZone($website['timezone']), 'defaultLocale' => $website['defaultLocale'] ?? 'de-DE'];
    }

    /**
     * Lists active types with at least one weekly slot, in their configured order. The location stays out: it may be a
     * meeting link and reaches only people who booked, through their e-mails and calendar file.
     */
    public function services(string $locale): array
    {
        $context = $this->context();
        $types = $this->manager->createQueryBuilder()->select('t')->from(AppointmentType::class, 't')->where('t.active = true')
            ->andWhere('EXISTS (SELECT s.id FROM ' . AppointmentSlot::class . ' s WHERE s.type = t)')
            ->orderBy('t.position')->addOrderBy('t.id')->getQuery()->getResult();
        return array_map(static function (AppointmentType $type) use ($locale, $context): array {
            $text = $type->text($locale, $context['defaultLocale']);
            return ['id' => $type->id(), 'name' => $text['name'], 'description' => $text['description'], 'duration' => $type->view()['duration']];
        }, $types);
    }

    /** Returns free starts per local day between two dates, at most BookingPolicy::SLOT_DAYS days. */
    public function slots(mixed $service, mixed $from, mixed $to): array
    {
        $context = $this->context(); [$first, $last] = $this->range($from, $to);
        $type = $this->type($service);
        $days = $this->calculator($type, $context['zone'], $first, $last)->days($first, $last);
        $list = [];
        foreach ($days as $day => $slots) $list[] = ['date' => $day, 'slots' => array_map(static fn (Slot $slot): array =>
            ['start' => substr($slot->local, 11), 'startsAt' => $slot->startsAt->format(DATE_ATOM)], $slots)];
        return ['service' => $type->id(), 'timezone' => $context['timezone'], 'from' => $first, 'to' => $last, 'days' => $list];
    }

    /** Returns an active type by id or throws 404. */
    public function type(mixed $id): AppointmentType
    {
        $type = is_int($id) || (is_string($id) && preg_match('/\A[1-9][0-9]{0,8}\z/', $id) === 1) ? $this->manager->find(AppointmentType::class, (int) $id) : null;
        if (!$type instanceof AppointmentType || !$type->view()['active']) throw new ApiException(404, 'appointment_service_missing', 'Diese Terminart ist nicht buchbar.');
        return $type;
    }

    /** Builds the calculator for a type and a range of local days. */
    public function calculator(AppointmentType $type, DateTimeZone $zone, string $from, string $to): SlotCalculator
    {
        return new SlotCalculator($type->view(), $this->loader->load($type, $zone, $from, $to), $this->now());
    }

    /** Returns the current instant in UTC. */
    public function now(): DateTimeImmutable { return $this->clock !== null ? Utc::of(($this->clock)()) : Utc::now(); }

    private function range(mixed $from, mixed $to): array
    {
        $first = LocalTime::date($from); $last = LocalTime::date($to);
        if ($first === null || $last === null || $last < $first || $first->diff($last)->days >= BookingPolicy::SLOT_DAYS) {
            throw new ApiException(422, 'invalid_appointment_range', 'Bitte einen Zeitraum von höchstens ' . BookingPolicy::SLOT_DAYS . ' Tagen wählen.');
        }
        return [$first->format('Y-m-d'), $last->format('Y-m-d')];
    }
}
