<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Appointment\Model\{AppointmentStaff, AppointmentType, FieldReader, TypeInput};
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Shared\Http\ApiException;

/** Creates, changes and deletes appointment types. */
final class AppointmentTypes
{
    private const LIMIT = 100;

    /** Receives persistence, access rules and the serialized writer. */
    public function __construct(private EntityManagerInterface $manager, private AppointmentAccess $access, private AppointmentWriter $writer) {}

    /** Adds a type after validation; at most 100 types exist. */
    public function create(User $actor, mixed $input): void
    {
        $values = $this->values($actor, $input);
        FieldReader::version($input, 0);
        $this->writer->run(function () use ($values): void {
            if ($this->repository()->count([]) >= self::LIMIT) throw new ApiException(422, 'appointment_limit', 'Höchstens 100 Terminarten sind möglich.');
            $this->manager->persist(new AppointmentType($values));
        });
    }

    /** Replaces the settings of an existing type. */
    public function update(User $actor, int $id, mixed $input): void
    {
        $values = $this->values($actor, $input); $type = $this->find($id);
        FieldReader::version($input, $type->version());
        $this->writer->run(function () use ($type, $input, $values): void {
            $this->writer->current($type, $input);
            $type->apply($values);
        });
    }

    /** Deletes a type; staff members stop offering it. */
    public function delete(User $actor, int $id, mixed $input): void
    {
        $this->access->context($actor); $type = $this->find($id);
        FieldReader::version($input, $type->version());
        $this->writer->run(function () use ($type, $input): void {
            $this->writer->current($type, $input);
            foreach ($this->manager->getRepository(AppointmentStaff::class)->findAll() as $staff) $staff->drop($type);
            $this->manager->remove($type);
        });
    }

    private function values(User $actor, mixed $input): array
    {
        $context = $this->access->localized($actor);
        return TypeInput::read($input, $context['locales'], $context['defaultLocale']);
    }

    private function find(int $id): AppointmentType
    {
        return $this->repository()->find($id) ?? throw new ApiException(404, 'appointment_type_not_found', 'Diese Terminart gibt es nicht mehr. Bitte neu laden.');
    }

    private function repository(): \Doctrine\ORM\EntityRepository
    {
        return $this->manager->getRepository(AppointmentType::class);
    }
}
