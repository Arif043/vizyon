<?php

declare(strict_types=1);

namespace Vizyon\Feature\Blog\Model;

use Doctrine\ORM\EntityRepository;

/** Queries only the selected page/topic/language; list requests never load full bodies. */
final class BlogPostRepository extends EntityRepository
{
    /** Returns a bounded, deterministic page of summaries and the total count. */
    public function listing(string $pageKey, string $topic, string $locale, int $offset): array
    {
        $scope = ['pageKey' => $pageKey, 'topic' => $topic, 'locale' => $locale];
        $posts = $this->createQueryBuilder('p')->select('p.id, p.title, p.excerpt, p.version, p.updatedAt')
            ->where('p.pageKey = :pageKey AND p.topic = :topic AND p.locale = :locale')
            ->setParameter('pageKey', $pageKey)->setParameter('topic', $topic)->setParameter('locale', $locale)
            ->orderBy('p.updatedAt', 'DESC')->addOrderBy('p.id', 'ASC')->setFirstResult($offset)->setMaxResults(50)->getQuery()->getArrayResult();
        foreach ($posts as &$post) $post['updatedAt'] = $post['updatedAt']->format(DATE_ATOM);
        return ['posts' => $posts, 'total' => $this->count($scope), 'offset' => $offset, 'limit' => 50];
    }
}
