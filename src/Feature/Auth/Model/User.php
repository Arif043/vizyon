<?php

declare(strict_types=1);

namespace Vizyon\Feature\Auth\Model;

use Doctrine\ORM\Mapping as ORM;

/** Persisted CMS identity with one server-controlled group. */
#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'auth_users')]
#[ORM\Index(name: 'auth_users_group_active', columns: ['userGroup', 'active'])]
final class User
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(length: 64, unique: true)]
    private string $username;

    // Legacy accounts have no known name until an administrator supplies it.
    #[ORM\Column(length: 200, nullable: true)]
    private ?string $fullName = null;

    #[ORM\Column(length: 255)]
    private string $passwordHash;

    #[ORM\Column(type: 'integer', options: ['default' => 1])]
    private int $credentialVersion = 1;

    #[ORM\Column(name: 'userGroup', length: 32, enumType: UserGroup::class)]
    private UserGroup $group;

    #[ORM\Column(type: 'boolean')]
    private bool $active = true;

    /** Creates an identity; only services decide whether it is an administrator. */
    public function __construct(string $username, string $passwordHash, UserGroup $group = UserGroup::Editor, ?FullName $fullName = null)
    {
        $this->username = Username::fromInput(['username' => $username])->value;
        $this->passwordHash = $passwordHash;
        $this->group = $group;
        $this->fullName = $fullName?->value;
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

    /** Invalidates previously issued sessions when an operator replaces credentials. */
    public function resetPassword(string $hash): void { $this->passwordHash = $hash; $this->credentialVersion++; }
    /** Returns a non-secret session revocation counter. */
    public function credentialVersion(): int { return $this->credentialVersion; }

    /** Reports whether this identity may access the CMS. */
    public function isActive(): bool
    {
        return $this->active;
    }

    /** Reports whether this identity may administer other identities. */
    public function isAdmin(): bool
    {
        return $this->group === UserGroup::Administrator;
    }

    /** Returns the assigned group. */
    public function getGroup(): UserGroup
    {
        return $this->group;
    }

    /** Uses current persisted membership, never client-supplied permission claims. */
    public function can(string $permission): bool
    {
        return $this->active && ($this->group->permissions()[$permission] ?? false);
    }

    /** Changes membership after authorization and consistency checks by the service. */
    public function changeGroup(UserGroup $group): void
    {
        $this->group = $group;
    }

    /** Stores an administrator-validated complete name. */
    public function changeName(FullName $name): void
    {
        $this->fullName = $name->value;
    }

    /** Exposes identity data without password hashes. */
    public function toArray(): array
    {
        return ['id' => $this->id, 'username' => $this->username, 'fullName' => $this->fullName, 'admin' => $this->isAdmin(),
            'group' => $this->group->value, 'groupLabel' => $this->group->label(), 'permissions' => $this->group->permissions()];
    }
}
