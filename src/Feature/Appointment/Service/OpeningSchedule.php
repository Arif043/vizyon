<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Appointment\Model\{FieldReader, OpeningInterval, OpeningOverride, ScheduleInput};
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Shared\Http\ApiException;

/** Saves the shared weekly opening hours and dated exceptions. */
final class OpeningSchedule
{
    private const EXCEPTION_LIMIT = 1000;

    /** Receives persistence, access rules, the current state and the serialized writer. */
    public function __construct(private EntityManagerInterface $manager, private AppointmentAccess $access,
        private AppointmentOverview $overview, private AppointmentWriter $writer) {}

    /** Replaces all weekly periods; the revision protects against overwriting a concurrent change. */
    public function saveHours(User $actor, mixed $input): void
    {
        $this->access->context($actor); $rows = ScheduleInput::hours($input);
        $this->revision($input);
        $this->writer->run(function () use ($rows, $input): void {
            $this->revision($input);
            $this->manager->createQueryBuilder()->delete(OpeningInterval::class, 'i')->getQuery()->execute();
            foreach ($rows as [$weekday, $start, $end]) $this->manager->persist(new OpeningInterval($weekday, $start, $end));
        });
    }

    /** Adds a dated exception; at most 1000 exist. */
    public function addException(User $actor, mixed $input): void
    {
        $this->access->context($actor); $values = ScheduleInput::override($input);
        $this->writer->run(function () use ($values): void {
            if ($this->manager->getRepository(OpeningOverride::class)->count([]) >= self::EXCEPTION_LIMIT) throw new ApiException(422, 'appointment_limit', 'Höchstens 1000 Ausnahmen sind möglich. Bitte alte Ausnahmen löschen.');
            $this->manager->persist(new OpeningOverride(...$values));
        });
    }

    /** Deletes one exception. */
    public function deleteException(User $actor, int $id): void
    {
        $this->access->context($actor);
        $item = $this->manager->find(OpeningOverride::class, $id) ?? throw new ApiException(404, 'appointment_exception_not_found', 'Diese Ausnahme gibt es nicht mehr. Bitte neu laden.');
        $this->writer->run(fn () => $this->manager->remove($item));
    }

    private function revision(mixed $input): void
    {
        if (!is_array($input) || ($input['revision'] ?? null) !== $this->overview->hours()['revision']) throw FieldReader::conflict();
    }
}
