<?php

declare(strict_types=1);

namespace App\Feature\Auth\Model;

use Doctrine\ORM\Mapping as ORM;

/** Persisted CMS identity with a server-controlled administrator flag. */
#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'auth_users')]
final class User
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(length: 254, unique: true)]
    private string $email;

    #[ORM\Column(length: 255)]
    private string $passwordHash;

    #[ORM\Column(type: 'boolean')]
    private bool $admin;

    #[ORM\Column(type: 'boolean')]
    private bool $active = true;

    /** Creates an identity; only services decide whether it is an administrator. */
    public function __construct(string $email, string $passwordHash, bool $admin = false)
    {
        $this->email = $email;
        $this->passwordHash = $passwordHash;
        $this->admin = $admin;
    }

    /** Returns the persisted identifier. */
    public function getId(): ?int
    {
        return $this->id;
    }

    /** Returns the hash used exclusively for password verification. */
    public function getPasswordHash(): string
    {
        return $this->passwordHash;
    }

    /** Updates an outdated password hash after successful verification. */
    public function changePasswordHash(string $hash): void
    {
        $this->passwordHash = $hash;
    }

    /** Reports whether this identity may access the CMS. */
    public function isActive(): bool
    {
        return $this->active;
    }

    /** Reports whether this identity may administer other identities. */
    public function isAdmin(): bool
    {
        return $this->admin;
    }

    /** Exposes identity data without password hashes. */
    public function toArray(): array
    {
        return ['id' => $this->id, 'email' => $this->email, 'admin' => $this->admin];
    }
}
