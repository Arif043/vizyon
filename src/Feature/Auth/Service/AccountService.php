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
    /** Receives persistence, password hashing and deployment configuration. */
    public function __construct(
        private EntityManagerInterface $manager,
        private UserRepository $users,
        private PasswordHasher $passwords,
        private array $settings,
    ) {
    }

    /** Creates the first administrator exactly once inside an atomic transaction. */
    public function setup(Credentials $credentials, #[\SensitiveParameter] string $token): User
    {
        $this->checkSetupToken($token);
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

    private function checkSetupToken(#[\SensitiveParameter] string $token): void
    {
        $expected = $this->settings['setup_token'];
        if (strlen($expected) < 32) {
            throw new ApiException(503, 'setup_not_configured', 'Die Ersteinrichtung ist noch nicht konfiguriert.');
        }
        if (!hash_equals($expected, $token)) {
            throw new ApiException(403, 'invalid_setup_token', 'Ungültiger Einrichtungsschlüssel.');
        }
    }

    /** Returns setup availability without exposing the deployment secret. */
    public function registrationStatus(): array
    {
        return [
            'setupAvailable' => $this->manager->find(SetupClaim::class, 1) === null && !$this->users->hasUsers(),
            'setupConfigured' => strlen($this->settings['setup_token']) >= 32,
        ];
    }
}
