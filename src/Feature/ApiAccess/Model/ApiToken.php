<?php

declare(strict_types=1);

namespace Vizyon\Feature\ApiAccess\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Vizyon\Feature\Auth\Model\User;

/** A revocable credential inheriting its owner's live permissions, without separate scopes. */
#[ORM\Entity(repositoryClass: ApiTokenRepository::class)]
#[ORM\Table(name: 'auth_api_tokens')]
#[ORM\Index(name: 'api_tokens_owner_created', columns: ['user_id', 'createdAt'])]
final class ApiToken
{
    #[ORM\Id, ORM\Column(length: 32)]
    private string $id;
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', nullable: false, onDelete: 'CASCADE')]
    private User $user;
    #[ORM\Column(length: 100)]
    private string $name;
    #[ORM\Column(length: 64)]
    private string $secretHash;
    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;
    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $expiresAt;
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $lastUsedAt = null;
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $revokedAt = null;

    /** Receives only a one-way hash, never the plaintext token. */
    public function __construct(string $id, User $user, string $name, string $hash, DateTimeImmutable $now, DateTimeImmutable $expires)
    {
        $this->id = $id; $this->user = $user; $this->name = $name; $this->secretHash = $hash;
        $this->createdAt = $now; $this->expiresAt = $expires;
    }
    /** Returns the account whose current group authorizes requests. */
    public function user(): User { return $this->user; }
    /** Compares the credential in constant time and rejects expired/revoked records. */
    public function accepts(#[\SensitiveParameter] string $plain, DateTimeImmutable $now): bool
    {
        return hash_equals($this->secretHash, hash('sha256', $plain)) && $this->revokedAt === null && $this->expiresAt > $now;
    }
    /** Records the last successful use at most once per minute. */
    public function used(DateTimeImmutable $now): bool
    {
        if ($this->lastUsedAt !== null && $now->getTimestamp() - $this->lastUsedAt->getTimestamp() < 60) return false;
        $this->lastUsedAt = $now; return true;
    }
    /** Invalidates the credential immediately while retaining non-secret metadata. */
    public function revoke(DateTimeImmutable $now): void { $this->revokedAt ??= $now; }
    /** Exposes metadata only; hashes and plaintext are deliberately absent. */
    public function view(DateTimeImmutable $now): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'createdAt' => $this->createdAt->format(DATE_ATOM),
            'expiresAt' => $this->expiresAt->format(DATE_ATOM), 'lastUsedAt' => $this->lastUsedAt?->format(DATE_ATOM),
            'status' => $this->revokedAt !== null ? 'revoked' : ($this->expiresAt <= $now ? 'expired' : 'active')];
    }
}
