<?php

declare(strict_types=1);

namespace Vizyon\Feature\Blog\Model;

use Doctrine\ORM\EntityRepository;

/** Queries only the selected page/topic/language; list requests never load full bodies. */
final class BlogPostRepository extends EntityRepository
{
    /** Resolves only routing identity; application services still enforce configured scope and permissions. */
    public function identity(string $id): ?array
    {
        return $this->createQueryBuilder('p')->select('p.pageKey, p.locale')->where('p.id = :id')
            ->setParameter('id', $id)->getQuery()->getOneOrNullResult(\Doctrine\ORM\AbstractQuery::HYDRATE_ARRAY);
    }
    /** Returns a bounded, deterministic page of summaries and the total count. */
    public function listing(string $pageKey, string $topic, string $locale, int $offset, string $search = ''): array
    {
        $query = $this->createQueryBuilder('p')
            ->where('p.pageKey = :pageKey AND p.topic = :topic AND p.locale = :locale')
            ->setParameter('pageKey', $pageKey)->setParameter('topic', $topic)->setParameter('locale', $locale);
        if ($search !== '') $query->andWhere("LOWER(p.title) LIKE LOWER(:search) ESCAPE '!'")
            ->setParameter('search', '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%');
        $total = (int) (clone $query)->select('COUNT(p.id)')->getQuery()->getSingleScalarResult();
        $posts = $query->select('p.id, p.title, p.version, p.updatedAt, p.publishedAt')
            ->orderBy('p.updatedAt', 'DESC')->addOrderBy('p.id', 'ASC')->setFirstResult($offset)->setMaxResults(50)->getQuery()->getArrayResult();
        foreach ($posts as &$post) {
            $post['updatedAt'] = $post['updatedAt']->format(DATE_ATOM);
            $post['status'] = $post['publishedAt'] === null ? 'draft' : 'published';
            $post['publishedAt'] = $post['publishedAt']?->format(DATE_ATOM);
        }
        return ['posts' => $posts, 'total' => $total, 'offset' => $offset, 'limit' => 50];
    }
    /** Restricts public reads before pagination; never selects draft bodies or fields. */
    public function published(string $pageKey, string $topic, string $locale, int $offset, int $limit): array
    {
        return $this->createQueryBuilder('p')->select('p.id, p.publication, p.publishedAt, p.publishedSlug, p.commentMode')
            ->where('p.pageKey = :page AND p.topic = :topic AND p.locale = :locale')
            ->andWhere('p.publication IS NOT NULL AND p.publishedAt IS NOT NULL')
            ->setParameter('page', $pageKey)->setParameter('topic', $topic)->setParameter('locale', $locale)
            ->orderBy('p.publishedAt', 'DESC')->addOrderBy('p.id', 'ASC')
            ->setFirstResult($offset)->setMaxResults($limit)->getQuery()->getArrayResult();
    }
    /** Resolves canonical slugs and old reservations only while their owner is published. */
    public function publishedPost(string $pageKey, string $topic, string $locale, string $slug): ?array
    {
        return $this->createQueryBuilder('p')->select('p.id, p.publication, p.publishedAt, p.publishedSlug, p.commentMode')
            ->leftJoin(BlogPostPath::class, 'path', 'WITH', 'path.post = p AND path.slug = :slug')
            ->where('p.pageKey = :page AND p.topic = :topic AND p.locale = :locale')
            ->andWhere('p.publication IS NOT NULL AND p.publishedAt IS NOT NULL')
            ->andWhere('p.publishedSlug = :slug OR path.slug = :slug')
            ->setParameter('page', $pageKey)->setParameter('topic', $topic)->setParameter('locale', $locale)->setParameter('slug', $slug)
            ->setMaxResults(1)->getQuery()->getOneOrNullResult(\Doctrine\ORM\AbstractQuery::HYDRATE_ARRAY);
    }
}
