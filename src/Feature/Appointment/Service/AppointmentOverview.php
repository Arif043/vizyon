<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Service;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Appointment\Model\{AppointmentClosure, AppointmentSlot, AppointmentType};
use Vizyon\Feature\Auth\Model\User;

/** Builds the complete management state of the appointment area in one response. */
final class AppointmentOverview
{
    /** Receives access rules, persistence, the booking rules, the calendar address and optionally a clock for tests. */
    public function __construct(private EntityManagerInterface $manager, private AppointmentAccess $access, private AppointmentRules $rules, private CalendarFeed $feed,
        private ?Closure $clock = null) {}

    /** Returns types, the weekly slots, blocked dates from today on, the booking rules and the calendar address. */
    public function view(User $actor): array
    {
        $context = $this->access->context($actor);
        $types = $this->manager->getRepository(AppointmentType::class)->findBy([], ['position' => 'ASC', 'id' => 'ASC']);
        $slots = $this->manager->getRepository(AppointmentSlot::class)->findBy([], ['weekday' => 'ASC', 'startMinute' => 'ASC', 'id' => 'ASC']);
        return [...$context, 'types' => array_map(static fn (AppointmentType $type) => $type->view(), $types),
            'slots' => array_map(static fn (AppointmentSlot $slot) => $slot->view(), $slots),
            'closures' => $this->closures($context['timezone']), 'settings' => $this->rules->view(), 'feedUrl' => $this->feed->url()];
    }

    private function closures(string $timezone): array
    {
        $now = $this->clock !== null ? ($this->clock)() : new DateTimeImmutable('now');
        $today = $now->setTimezone(new DateTimeZone($timezone))->format('Y-m-d');
        $rows = $this->manager->createQueryBuilder()->select('c')->from(AppointmentClosure::class, 'c')->where('c.day >= :today')
            ->setParameter('today', new DateTimeImmutable($today), 'date_immutable')->orderBy('c.day')->addOrderBy('c.id')->getQuery()->getResult();
        return array_map(static fn (AppointmentClosure $closure) => $closure->view(), $rows);
    }
}
