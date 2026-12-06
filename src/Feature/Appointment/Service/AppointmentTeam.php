<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Appointment\Model\{AppointmentStaff, AppointmentStaffFeed, AppointmentType, FieldReader, ScheduleInput, StaffAbsence, StaffInput};
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Shared\Http\ApiException;

/** Creates, changes and deletes staff members and their absences. */
final class AppointmentTeam
{
    private const LIMIT = 200;
    private const ABSENCE_LIMIT = 500;

    /** Receives persistence, access rules and the serialized writer. */
    public function __construct(private EntityManagerInterface $manager, private AppointmentAccess $access, private AppointmentWriter $writer) {}

    /** Adds a staff member; at most 200 exist. */
    public function create(User $actor, mixed $input): void
    {
        $context = $this->access->context($actor); $values = StaffInput::read($input);
        FieldReader::version($input, 0);
        [$types, $user] = $this->references($values, $context, null);
        $this->writer->run(function () use ($values, $types, $user): void {
            if ($this->manager->getRepository(AppointmentStaff::class)->count([]) >= self::LIMIT) throw new ApiException(422, 'appointment_limit', 'Höchstens 200 Mitarbeiter sind möglich.');
            $this->manager->persist(new AppointmentStaff($values, $types, $user));
        });
    }

    /** Replaces contact data, offered types and the account link. */
    public function update(User $actor, int $id, mixed $input): void
    {
        $context = $this->access->context($actor); $values = StaffInput::read($input); $staff = $this->find($id);
        FieldReader::version($input, $staff->version());
        [$types, $user] = $this->references($values, $context, $staff);
        $this->writer->run(function () use ($staff, $input, $values, $types, $user): void {
            $this->writer->current($staff, $input);
            $staff->apply($values, $types, $user);
        });
    }

    /** Deletes a staff member together with all absences and the calendar address. */
    public function delete(User $actor, int $id, mixed $input): void
    {
        $this->access->context($actor); $staff = $this->find($id);
        FieldReader::version($input, $staff->version());
        $this->writer->run(function () use ($staff, $input): void {
            $this->writer->current($staff, $input);
            foreach ($this->manager->getRepository(StaffAbsence::class)->findBy(['staff' => $staff]) as $absence) $this->manager->remove($absence);
            foreach ($this->manager->getRepository(AppointmentStaffFeed::class)->findBy(['staff' => $staff]) as $feed) $this->manager->remove($feed);
            $this->manager->remove($staff);
        });
    }

    /** Adds an absence in local time; at most 500 per staff member. */
    public function addAbsence(User $actor, int $staffId, mixed $input): void
    {
        $this->access->context($actor); [$start, $end, $note] = ScheduleInput::absence($input); $staff = $this->find($staffId);
        $this->writer->run(function () use ($staff, $start, $end, $note): void {
            if ($this->manager->getRepository(StaffAbsence::class)->count(['staff' => $staff]) >= self::ABSENCE_LIMIT) throw new ApiException(422, 'appointment_limit', 'Höchstens 500 Abwesenheiten je Mitarbeiter.');
            $this->manager->persist(new StaffAbsence($staff, $start, $end, $note));
        });
    }

    /** Deletes one absence. */
    public function deleteAbsence(User $actor, int $id): void
    {
        $this->access->context($actor);
        $absence = $this->manager->find(StaffAbsence::class, $id) ?? throw new ApiException(404, 'appointment_absence_not_found', 'Diese Abwesenheit gibt es nicht mehr. Bitte neu laden.');
        $this->writer->run(fn () => $this->manager->remove($absence));
    }

    /** Resolves type ids and the CMS account; only administrators may change the account link. */
    private function references(array $values, array $context, ?AppointmentStaff $staff): array
    {
        $types = $values['typeIds'] === [] ? [] : $this->manager->getRepository(AppointmentType::class)->findBy(['id' => $values['typeIds']]);
        if (count($types) !== count($values['typeIds'])) throw new ApiException(422, 'invalid_appointment_input', 'Bitte die markierten Felder prüfen.', ['typeIds' => 'Mindestens eine Terminart gibt es nicht mehr.']);
        if (!$context['linkUsers'] && $values['userId'] !== $staff?->user()?->getId()) throw new ApiException(403, 'appointments_forbidden', 'Nur Administratoren können Benutzerkonten verknüpfen.');
        $user = $values['userId'] === null ? null : $this->manager->find(User::class, $values['userId']);
        if ($values['userId'] !== null && $user === null) throw new ApiException(422, 'invalid_appointment_input', 'Bitte die markierten Felder prüfen.', ['userId' => 'Dieses Benutzerkonto gibt es nicht mehr.']);
        return [$types, $user];
    }

    private function find(int $id): AppointmentStaff
    {
        return $this->manager->find(AppointmentStaff::class, $id) ?? throw new ApiException(404, 'appointment_staff_not_found', 'Diesen Mitarbeiter gibt es nicht mehr. Bitte neu laden.');
    }
}
