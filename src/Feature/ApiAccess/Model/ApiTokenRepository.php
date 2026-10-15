<?php

declare(strict_types=1);

namespace Vizyon\Feature\ApiAccess\Model;

use Doctrine\ORM\{EntityRepository, Query};

/** Fetches current credentials and account membership together, bypassing stale identity-map data. */
final class ApiTokenRepository extends EntityRepository
{
    /** A deleted owner cannot leave an authenticating orphan token. */
    public function credential(string $id): ?ApiToken
    {
        return $this->createQueryBuilder('t')->innerJoin('t.user', 'u')->addSelect('u')
            ->where('t.id = :id')->andWhere('u.active = true')->setParameter('id', $id)
            ->getQuery()->setHint(Query::HINT_REFRESH, true)->getOneOrNullResult();
    }
}
