<?php

declare(strict_types=1);

namespace Vizyon\Feature\Statistics\Model;

use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;

/** Runs bounded aggregate queries rather than hydrating individual analytics records. */
final class PageViewRepository extends EntityRepository
{
    /** Counts visits across the whole range, not the sum of daily unique counts. */
    public function summary(string $from, string $to): array
    {
        return $this->scope($from, $to)->select('COUNT(v.id) AS pageViews, COUNT(DISTINCT v.visitKey) AS visits, SUM(v.activeMs) AS activeMs, AVG(v.scrollDepth) AS scrollDepth')
            ->getQuery()->getSingleResult();
    }
    /** Returns the fifty most viewed canonical paths with deterministic tie ordering. */
    public function pages(string $from, string $to): array
    {
        return $this->scope($from, $to)->select('v.path, COUNT(v.id) AS pageViews, COUNT(DISTINCT v.visitKey) AS visits, AVG(v.activeMs) AS averageMs, AVG(v.scrollDepth) AS scrollDepth')
            ->groupBy('v.path')->orderBy('pageViews', 'DESC')->addOrderBy('v.path', 'ASC')->setMaxResults(50)->getQuery()->getArrayResult();
    }
    /** Groups by a stored UTC day for portable SQLite/MariaDB reporting. */
    public function daily(string $from, string $to): array
    {
        return $this->scope($from, $to)->select('v.day, COUNT(v.id) AS pageViews, COUNT(DISTINCT v.visitKey) AS visits')
            ->groupBy('v.day')->orderBy('v.day')->getQuery()->getArrayResult();
    }
    private function scope(string $from, string $to): QueryBuilder
    {
        return $this->createQueryBuilder('v')->where('v.day >= :from AND v.day <= :to')->setParameter('from', $from)->setParameter('to', $to);
    }
}
