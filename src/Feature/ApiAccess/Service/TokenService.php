<?php

declare(strict_types=1);

namespace Vizyon\Feature\ApiAccess\Service;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\ApiAccess\Model\{ApiToken, TokenInput};
use Vizyon\Feature\Auth\Model\{SetupClaim, User};
use Vizyon\Shared\Http\ApiException;

/** Coordinates administrator provisioning and independent Bearer verification. */
final class TokenService
{
    /** Reuses the website's Doctrine manager, users and membership lock. */
    public function __construct(private EntityManagerInterface $manager) {}
    /** Returns a bounded metadata list without ever revealing a credential again. */
    public function listing(User $actor, int $userId): array
    {
        $this->admin($actor); $user = $this->owner($userId); $now = $this->now();
        $rows = $this->manager->getRepository(ApiToken::class)->findBy(['user' => $user], ['revokedAt' => 'ASC', 'createdAt' => 'DESC', 'id' => 'DESC'], 100);
        return ['user' => $user->toArray(), 'tokens' => array_map(fn (ApiToken $token) => $token->view($now), $rows)];
    }
    /** Generates a random 256-bit secret and returns it only after a successful commit. */
    public function create(User $actor, int $userId, mixed $input): array
    {
        $this->admin($actor); $now = $this->now(); [$name, $expires] = TokenInput::read($input, $now);
        $id = bin2hex(random_bytes(16)); $plain = 'vzy_' . $id . '.' . bin2hex(random_bytes(32));
        $token = $this->manager->wrapInTransaction(function () use ($actor, $userId, $name, $expires, $now, $id, $plain): ApiToken {
            $user = $this->guard($actor, $userId);
            if (!$user->isActive()) throw new ApiException(422, 'inactive_user', 'Für gesperrte Benutzer können keine Tokens erstellt werden.');
            if ($this->manager->getRepository(ApiToken::class)->count(['user' => $user, 'revokedAt' => null]) >= 50) throw new ApiException(422, 'token_limit', 'Bitte zuerst nicht mehr benötigte Tokens widerrufen (maximal 50).');
            $token = new ApiToken($id, $user, $name, hash('sha256', $plain), $now, $expires);
            $this->manager->persist($token); return $token;
        });
        return ['token' => $token->view($now), 'plainToken' => $plain];
    }
    /** Revokes only a credential belonging to the selected account. */
    public function revoke(User $actor, int $userId, string $id): array
    {
        $this->admin($actor);
        $this->manager->wrapInTransaction(function () use ($actor, $userId, $id): void {
            $user = $this->guard($actor, $userId);
            $token = $this->manager->getRepository(ApiToken::class)->findOneBy(['id' => $id, 'user' => $user])
                ?? throw new ApiException(404, 'api_token_not_found', 'Dieser API-Zugang wurde nicht gefunden.');
            $this->manager->refresh($token); $token->revoke($this->now());
        });
        return $this->listing($actor, $userId);
    }
    /** Invalid credentials never fall back to a browser session. */
    public function authenticate(#[\SensitiveParameter] string $plain): User
    {
        if (!preg_match('/\Avzy_([a-f0-9]{32})\.[a-f0-9]{64}\z/', $plain, $match)) throw $this->invalid();
        $token = $this->manager->getRepository(ApiToken::class)->credential($match[1]); $now = $this->now();
        if ($token === null || !$token->accepts($plain, $now) || !$token->user()->isActive()) throw $this->invalid();
        if ($token->used($now)) $this->manager->flush();
        return $token->user();
    }
    private function guard(User $actor, int $userId): User
    {
        if (!$this->manager->find(SetupClaim::class, 1, LockMode::PESSIMISTIC_WRITE)) throw new ApiException(409, 'setup_required', 'Bitte zuerst die Einrichtung abschließen.');
        $this->manager->refresh($actor); $this->admin($actor); $user = $this->owner($userId); $this->manager->refresh($user); return $user;
    }
    private function owner(int $id): User { return $this->manager->find(User::class, $id) ?? throw new ApiException(404, 'user_not_found', 'Benutzer nicht gefunden.'); }
    private function admin(User $actor): void { if (!$actor->can('manageWebsite')) throw new ApiException(403, 'admin_required', 'Nur Administratoren können API-Zugänge verwalten.'); }
    private function now(): DateTimeImmutable { return new DateTimeImmutable('now', new DateTimeZone('UTC')); }
    private function invalid(): ApiException { return new ApiException(401, 'invalid_api_token', 'Der API-Zugang ist ungültig, abgelaufen oder widerrufen.'); }
}
