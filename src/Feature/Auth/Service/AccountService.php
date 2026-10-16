<?php

declare(strict_types=1);

namespace Vizyon\Feature\Auth\Service;

use Vizyon\Feature\Auth\Model\Credentials;
use Vizyon\Feature\Auth\Model\SetupClaim;
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\Auth\Model\UserRepository;
use Vizyon\Feature\Auth\Model\UserGroup;
use Vizyon\Shared\Http\ApiException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Doctrine\ORM\EntityManagerInterface;

/** Owns initial administrator creation and subsequent account provisioning. */
final class AccountService
{
    /** Receives persistence and password hashing. */
    public function __construct(
        private EntityManagerInterface $manager,
        private UserRepository $users,
        private PasswordHasher $passwords,
        private InstallationSchema $schema,
    ) {
    }

    /** Creates the first administrator exactly once inside an atomic transaction. */
    public function setup(Credentials $credentials): User
    {
        if ($this->manager->find(SetupClaim::class, 1) !== null || $this->users->hasUsers()) {
            throw new ApiException(409, 'setup_completed', 'Die Ersteinrichtung ist bereits abgeschlossen.');
        }
        $user = $this->identity($credentials, UserGroup::Administrator);
        try {
            $this->manager->wrapInTransaction(function () use ($user): void {
                $this->manager->persist(new SetupClaim());
                $this->manager->persist($user);
            });
        } catch (UniqueConstraintViolationException) {
            throw new ApiException(409, 'setup_completed', 'Die Ersteinrichtung ist bereits abgeschlossen.');
        }

        return $user;
    }

    /** Creates a user with a validated group assigned by an administrator. */
    public function create(Credentials $credentials, User $actor, UserGroup $group = UserGroup::Editor): User
    {
        if (!$actor->isActive() || !$actor->isAdmin()) {
            throw new ApiException(403, 'admin_required', 'Diese Aktion erfordert Administratorrechte.');
        }
        $user = $this->identity($credentials, $group);
        try {
            $this->manager->wrapInTransaction(fn () => $this->manager->persist($user));
        } catch (UniqueConstraintViolationException) {
            throw new ApiException(409, 'username_exists', 'Dieser Benutzername wird bereits verwendet.');
        }

        return $user;
    }

    private function identity(Credentials $credentials, UserGroup $group): User
    {
        $name = $credentials->fullName ?? throw new ApiException(422, 'invalid_full_name', 'Bitte den vollständigen Namen angeben.');

        return new User($credentials->username, $this->passwords->hash($credentials->password), $group, $name);
    }

    /** Returns whether the first administrator can still be created. */
    public function registrationStatus(): array
    {
        try {
            return ['setupAvailable' => $this->manager->find(SetupClaim::class, 1) === null && !$this->users->hasUsers()];
        } catch (TableNotFoundException $error) {
            if (!$this->schema->isEmpty()) throw $error;
            return ['setupAvailable' => true];
        }
    }
}
