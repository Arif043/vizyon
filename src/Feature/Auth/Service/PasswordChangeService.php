<?php

declare(strict_types=1);

namespace Vizyon\Feature\Auth\Service;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Auth\Model\{PasswordChangeInput, SetupClaim, User};
use Vizyon\Feature\ApiAccess\Model\ApiToken;
use Vizyon\Shared\Http\ApiException;

/** Changes credentials and revokes existing access atomically without changing identity or role. */
final readonly class PasswordChangeService
{
    /** Reuses the normal write connection, password hashing and installation pepper. */
    public function __construct(private EntityManagerInterface $manager, private PasswordHasher $passwords) {}

    /** Requires the current password for self-service, even when the caller is an administrator. */
    public function change(User $actor, int $id, #[\SensitiveParameter] PasswordChangeInput $input): User
    {
        $this->authorize($actor, $id); $version = $actor->credentialVersion();
        if ($actor->getId() === $id && !$this->passwords->verify($input->currentPassword ?? '', $actor->getPasswordHash())) {
            throw new ApiException(422, 'current_password_invalid', 'Das aktuelle Passwort ist nicht korrekt.', ['currentPassword' => 'Bitte das aktuelle Passwort prüfen.']);
        }
        $hash = $this->passwords->hash($input->password);
        return $this->manager->wrapInTransaction(fn (): User => $this->commit($actor, $id, $version, $hash));
    }

    private function commit(User $actor, int $id, int $version, string $hash): User
    {
        if (!$this->manager->find(SetupClaim::class, 1, LockMode::PESSIMISTIC_WRITE)) throw new ApiException(409, 'setup_required', 'Bitte zuerst die Einrichtung abschließen.');
        $this->manager->refresh($actor, LockMode::PESSIMISTIC_WRITE);
        if ($actor->credentialVersion() !== $version) throw new ApiException(401, 'login_required', 'Dein Zugang wurde geändert. Bitte erneut anmelden.');
        $this->authorize($actor, $id);
        $user = $this->manager->find(User::class, $id) ?? throw new ApiException(404, 'user_not_found', 'Benutzer nicht gefunden.');
        $this->manager->refresh($user, LockMode::PESSIMISTIC_WRITE);
        $user->resetPassword($hash);
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        foreach ($this->manager->getRepository(ApiToken::class)->findBy(['user' => $user, 'revokedAt' => null]) as $token) $token->revoke($now);
        return $user;
    }

    private function authorize(User $actor, int $id): void
    {
        if (!$actor->isActive() || ($actor->getId() !== $id && !$actor->isAdmin())) {
            throw new ApiException(403, 'password_change_forbidden', 'Nur Administratoren dürfen Passwörter anderer Benutzer ändern.');
        }
    }
}
