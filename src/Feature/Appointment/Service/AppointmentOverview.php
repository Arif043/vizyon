<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Service;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Appointment\Model\{AppointmentStaff, AppointmentType, OpeningInterval, OpeningOverride, StaffAbsence};
use Vizyon\Feature\Auth\Model\User;

/** Builds the complete management state of the appointment area in one response. */
final class AppointmentOverview
{
    /** Receives access rules and persistence. */
    public function __construct(private EntityManagerInterface $manager, private AppointmentAccess $access, private AppointmentRules $rules, private StaffFeeds $feeds) {}

    /** Returns hours, exceptions, types, staff with upcoming absences and calendar addresses, linkable accounts and the booking rules. */
    public function view(User $actor): array
    {
        $context = $this->access->context($actor);
        $staff = $this->manager->getRepository(AppointmentStaff::class)->findBy([], ['name' => 'ASC', 'id' => 'ASC']);
        return [...$context, 'hours' => $this->hours(),
            'exceptions' => array_map(static fn (OpeningOverride $item) => $item->view(),
                $this->manager->getRepository(OpeningOverride::class)->findBy([], ['day' => 'ASC', 'startMinute' => 'ASC', 'id' => 'ASC'])),
            'types' => $this->types($staff),
            'staff' => $this->staff($staff, $context['timezone']),
            'users' => $context['linkUsers'] ? $this->users() : [], 'settings' => $this->rules->view()];
    }

    /** Returns the weekly hours with a revision that detects concurrent changes. */
    public function hours(): array
    {
        $rows = $this->manager->getRepository(OpeningInterval::class)->findBy([], ['weekday' => 'ASC', 'startMinute' => 'ASC']);
        $intervals = array_map(static fn (OpeningInterval $item) => $item->view(), $rows);
        return ['revision' => hash('sha256', json_encode($intervals, JSON_THROW_ON_ERROR)), 'intervals' => $intervals];
    }

    private function types(array $staff): array
    {
        $types = $this->manager->getRepository(AppointmentType::class)->findBy([], ['position' => 'ASC', 'id' => 'ASC']);
        return array_map(static function (AppointmentType $type) use ($staff): array {
            $ids = array_values(array_map(static fn (AppointmentStaff $member) => $member->id(),
                array_filter($staff, static fn (AppointmentStaff $member) => in_array($type->id(), $member->typeIds(), true))));
            return [...$type->view(), 'staffIds' => $ids];
        }, $types);
    }

    private function staff(array $staff, string $timezone): array
    {
        $today = new DateTimeImmutable('today', new DateTimeZone($timezone));
        $absences = $this->manager->getRepository(StaffAbsence::class)->createQueryBuilder('a')
            ->where('a.endsAt > :today')->setParameter('today', new DateTimeImmutable($today->format('Y-m-d')))
            ->orderBy('a.startsAt')->addOrderBy('a.id')->getQuery()->getResult();
        $grouped = []; $urls = $this->feeds->urls();
        foreach ($absences as $absence) $grouped[$absence->staff()->id()][] = $absence->view();
        return array_map(static fn (AppointmentStaff $member) => [...$member->view(), 'absences' => $grouped[$member->id()] ?? [],
            'feedUrl' => $urls[$member->id()] ?? null], $staff);
    }

    private function users(): array
    {
        $users = $this->manager->getRepository(User::class)->findBy([], ['username' => 'ASC'], 500);
        return array_map(static function (User $user): array {
            $data = $user->toArray();
            return ['id' => $data['id'], 'label' => $data['fullName'] ?: $data['username']];
        }, $users);
    }
}
