<?php

declare(strict_types=1);

namespace App\Feature\Auth\Service;

use App\Feature\Auth\Model\Credentials;
use App\Feature\Auth\Model\SetupClaim;
use App\Feature\Auth\Model\User;
use App\Feature\Auth\Model\UserRepository;
use App\Shared\Http\ApiException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

/** Owns initial administrator creation and subsequent account provisioning. */
final class AccountService
{
    /** Receives persistence and password hashing. */
    public function __construct(
        private EntityManagerInterface $manager,
        private UserRepository $users,
        private PasswordHasher $passwords,
    ) {
    }

    /** Creates the first administrator exactly once inside an atomic transaction. */
    public function setup(Credentials $credentials): User
    {
        if ($this->manager->find(SetupClaim::class, 1) !== null || $this->users->hasUsers()) {
            throw new ApiException(409, 'setup_completed', 'Die Ersteinrichtung ist bereits abgeschlossen.');
        }
        $user = new User($credentials->email, $this->passwords->hash($credentials->password), true);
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

    /** Creates a regular user; request input cannot grant administrator privileges. */
    public function create(Credentials $credentials, User $actor): User
    {
        if (!$actor->isActive() || !$actor->isAdmin()) {
            throw new ApiException(403, 'admin_required', 'Diese Aktion erfordert Administratorrechte.');
        }
        $user = new User($credentials->email, $this->passwords->hash($credentials->password));
        try {
            $this->manager->wrapInTransaction(fn () => $this->manager->persist($user));
        } catch (UniqueConstraintViolationException) {
            throw new ApiException(409, 'email_exists', 'Diese E-Mail-Adresse wird bereits verwendet.');
        }

        return $user;
    }

    /** Returns whether the first administrator can still be created. */
    public function registrationStatus(): array
    {
        return [
            'setupAvailable' => $this->manager->find(SetupClaim::class, 1) === null && !$this->users->hasUsers(),
        ];
    }
}
