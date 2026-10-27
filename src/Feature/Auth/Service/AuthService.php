<?php

declare(strict_types=1);

namespace Vizyon\Feature\Auth\Service;

use Vizyon\Feature\Auth\Model\Credentials;
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\Auth\Model\UserRepository;
use Vizyon\Shared\Http\ApiException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\DBAL\Exception\TableNotFoundException;

/** Verifies credentials and manages authenticated session identity. */
final class AuthService
{
    /** Receives ORM persistence and session/password collaborators. */
    public function __construct(
        private UserRepository $users,
        private PasswordHasher $passwords,
        private SessionStore $session,
        private EntityManagerInterface $manager,
        private InstallationSchema $schema,
        private ?RequestIdentity $identity = null,
    ) {
    }

    /** Authenticates an active user and rotates the session on success. */
    public function login(Credentials $credentials): User
    {
        $user = $this->users->findByUsername($credentials->username);
        $valid = $this->passwords->verify($credentials->password, $user?->getPasswordHash());
        if (!$valid || !$user?->isActive()) {
            throw new ApiException(401, 'invalid_login', 'Benutzername oder Passwort ist ungültig.');
        }
        if ($this->passwords->needsRehash($user->getPasswordHash())) {
            $user->changePasswordHash($this->passwords->hash($credentials->password));
            $this->manager->flush();
        }
        $this->establishSession($user);

        return $user;
    }

    /** Keeps only the initiating browser session alive after its own password change. */
    public function refreshPasswordSession(User $user): ?string
    {
        if ($this->identity?->bearer() || $this->session->get('user_id') !== $user->getId()) return null;
        $this->establishSession($user);
        return $this->csrfToken();
    }

    private function establishSession(User $user): void
    {
        $this->session->regenerate();
        $this->session->set('user_id', $user->getId());
        $this->session->set('credential_version', $user->credentialVersion());
        $this->session->set('csrf_token', bin2hex(random_bytes(32)));
        $this->session->set('last_activity', time());
    }

    /** Re-checks the identity and permissions from the database on every request. */
    public function currentUser(): ?User
    {
        if ($this->identity?->bearer()) return $this->identity->user();
        $id = $this->session->get('user_id');
        if (is_int($id) && (int) $this->session->get('last_activity') < time() - 1800) {
            $this->session->clear();

            return null;
        }
        try {
            $user = is_int($id) ? $this->users->findUser($id) : null;
        } catch (TableNotFoundException $error) {
            if (!$this->schema->isEmpty()) throw $error;
            $this->session->clear();
            return null;
        }
        if ($user && (int) ($this->session->get('credential_version') ?? 1) !== $user->credentialVersion()) {
            $this->session->clear(); return null;
        }
        if ($user?->isActive()) {
            $this->session->set('last_activity', time());
        }

        return $user?->isActive() ? $user : null;
    }

    /** Requires a valid identity instead of trusting session role claims. */
    public function requireUser(): User
    {
        return $this->currentUser() ?? throw new ApiException(401, 'login_required', 'Bitte zuerst anmelden.');
    }

    /** Returns or creates the current session's CSRF token. */
    public function csrfToken(): string
    {
        $token = $this->session->get('csrf_token');
        if (!is_string($token)) {
            $token = bin2hex(random_bytes(32));
            $this->session->set('csrf_token', $token);
        }

        return $token;
    }

    /** Removes authentication and creates a fresh anonymous CSRF token. */
    public function logout(): void
    {
        $this->session->clear();
        $this->csrfToken();
    }
}
