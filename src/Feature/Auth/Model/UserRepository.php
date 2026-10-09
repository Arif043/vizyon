<?php

declare(strict_types=1);

namespace Vizyon\Feature\Auth\Model;

use Doctrine\ORM\EntityRepository;

/** Encapsulates identity lookups through Doctrine ORM. */
final class UserRepository extends EntityRepository
{
    /** Finds a normalized email address. */
    public function findByEmail(string $email): ?User
    {
        return $this->findOneBy(['email' => $email]);
    }

    /** Finds an identity by its persisted identifier. */
    public function findUser(int $id): ?User
    {
        return $this->find($id);
    }

    /** Detects whether any identity has already been created. */
    public function hasUsers(): bool
    {
        return $this->count([]) > 0;
    }
}
