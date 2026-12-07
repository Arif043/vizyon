<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Service;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\{EntityManagerInterface, OptimisticLockException};
use Vizyon\Feature\Appointment\Model\FieldReader;
use Vizyon\Feature\Auth\Model\SetupClaim;
use Vizyon\Shared\Http\ApiException;

/** Runs appointment changes serialized in one transaction; lost updates become 409. */
final class AppointmentWriter
{
    /** Receives the write connection. */
    public function __construct(private EntityManagerInterface $manager) {}

    /**
     * Locks the installation row, runs the change, flushes and returns its result. A change that finds a problem under the
     * lock returns an ApiException instead of throwing it, because a throw would close the entity manager; it is thrown here.
     */
    public function run(callable $change): mixed
    {
        try {
            $result = $this->manager->wrapInTransaction(function () use ($change): mixed {
                if (!$this->manager->find(SetupClaim::class, 1, LockMode::PESSIMISTIC_WRITE)) throw FieldReader::conflict();
                $outcome = $change();
                if (!$outcome instanceof ApiException) $this->manager->flush();
                return $outcome;
            });
        } catch (OptimisticLockException) {
            throw FieldReader::conflict();
        }
        if ($result instanceof ApiException) throw $result;
        return $result;
    }

    /** Reloads an entity inside run() and checks that the client edited its current version. */
    public function current(object $entity, mixed $input): void
    {
        $this->manager->refresh($entity);
        FieldReader::version($input, $entity->version());
    }
}
