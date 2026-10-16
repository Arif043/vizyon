<?php

declare(strict_types=1);

namespace Vizyon\Feature\Auth\Model;

use Doctrine\ORM\EntityRepository;

/** Encapsulates identity lookups through Doctrine ORM. */
final class UserRepository extends EntityRepository
{
    /** Finds a canonical username without depending on database collation rules. */
    public function findByUsername(string $username): ?User
    {
        return $this->findOneBy(['username' => $username]);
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

    /** Prevents replacing a lost secret even while other accounts still have legacy hashes. */
    public function hasPepperedPasswords(): bool
    {
        return $this->createQueryBuilder('u')->select('u.id')->where('u.passwordHash LIKE :format')
            ->setParameter('format', 'vzp%')->setMaxResults(1)->getQuery()->getOneOrNullResult() !== null;
    }
}
