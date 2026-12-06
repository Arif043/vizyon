<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Service;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\{EntityManagerInterface, OptimisticLockException};
use Vizyon\Feature\Appointment\Model\FieldReader;
use Vizyon\Feature\Auth\Model\SetupClaim;

/** Runs appointment changes serialized in one transaction; lost updates become 409. */
final class AppointmentWriter
{
    /** Receives the write connection. */
    public function __construct(private EntityManagerInterface $manager) {}

    /** Locks the installation row, runs the change and flushes; validate before calling. */
    public function run(callable $change): void
    {
        try {
            $this->manager->wrapInTransaction(function () use ($change): void {
                if (!$this->manager->find(SetupClaim::class, 1, LockMode::PESSIMISTIC_WRITE)) throw FieldReader::conflict();
                $change();
                $this->manager->flush();
            });
        } catch (OptimisticLockException) {
            throw FieldReader::conflict();
        }
    }

    /** Reloads an entity inside run() and checks that the client edited its current version. */
    public function current(object $entity, mixed $input): void
    {
        $this->manager->refresh($entity);
        FieldReader::version($input, $entity->version());
    }
}
