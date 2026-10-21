<?php

declare(strict_types=1);

namespace Vizyon\Feature\Auth\Service;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\DBAL\LockMode;
use Vizyon\Feature\Auth\Model\{Credentials, User};
use Vizyon\Feature\ApiAccess\Model\ApiToken;

/** Operator-only recovery of an existing administrator; never creates identities or changes roles. */
final readonly class AdminRecovery
{
    /** Uses the installation's normal write connection and immutable pepper. */
    public function __construct(private EntityManagerInterface $manager, private PasswordHasher $passwords) {}

    /** Replaces one password and revokes that account's sessions and API credentials atomically. */
    public function recover(string $username, #[\SensitiveParameter] string $password): void
    {
        $credentials = Credentials::fromInput(['username' => $username, 'password' => $password, 'fullName' => 'Recovery'], true);
        $user = $this->manager->getRepository(User::class)->findByUsername($credentials->username);
        if (!$user || !$user->isActive() || !$user->isAdmin()) throw new \RuntimeException('Kein aktiver Administrator mit diesem Benutzernamen vorhanden.');
        $this->manager->wrapInTransaction(function () use ($credentials, $user): void {
            $this->manager->refresh($user, LockMode::PESSIMISTIC_WRITE);
            if (!$user->isActive() || !$user->isAdmin()) throw new \RuntimeException('Der Zugang ist kein aktiver Administrator mehr.');
            $user->resetPassword($this->passwords->hash($credentials->password));
            $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
            foreach ($this->manager->getRepository(ApiToken::class)->findBy(['user' => $user]) as $token) $token->revoke($now);
        });
    }
}
