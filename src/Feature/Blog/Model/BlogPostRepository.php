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
        $posts = $query->select('p.id, p.title, p.version, p.updatedAt, p.publishedAt, CASE WHEN p.publication IS NULL THEN 0 ELSE 1 END AS visible')
            ->orderBy('p.updatedAt', 'DESC')->addOrderBy('p.id', 'ASC')->setFirstResult($offset)->setMaxResults(50)->getQuery()->getArrayResult();
        foreach ($posts as &$post) {
            $post['updatedAt'] = $post['updatedAt']->format(DATE_ATOM);
            // A hidden post keeps the date of its first publication internally; only the snapshot decides about visibility.
            $post['status'] = $post['visible'] ? 'published' : 'draft';
            $post['publishedAt'] = $post['visible'] ? $post['publishedAt']?->format(DATE_ATOM) : null;
            unset($post['visible']);
        }
        return ['posts' => $posts, 'total' => $total, 'offset' => $offset, 'limit' => 50];
    }
    /**
     * Counts posts and finds the latest change per configured blog of one language.
     *
     * @param array<string, string> $topics topic per page key
     */
    public function statistics(string $locale, array $topics): array
    {
        if ($topics === []) return [];
        $rows = $this->scoped($locale, $topics)->select('p.pageKey, p.topic, COUNT(p.id) AS total, MAX(p.updatedAt) AS updatedAt')
            ->addSelect('SUM(CASE WHEN p.publication IS NULL THEN 0 ELSE 1 END) AS published')
            ->groupBy('p.pageKey, p.topic')->getQuery()->getArrayResult();
        $result = [];
        foreach ($rows as $row) $result[$row['pageKey']] = ['total' => (int) $row['total'], 'published' => (int) $row['published'],
            'updatedAt' => (new \DateTimeImmutable((string) $row['updatedAt'], new \DateTimeZone('UTC')))->format(DATE_ATOM)];
        return $result;
    }
    /**
     * Lists the most recently changed post summaries across several blogs, never their bodies.
     *
     * @param array<string, string> $topics topic per page key
     */
    public function recent(string $locale, array $topics, int $limit): array
    {
        if ($topics === []) return [];
        $posts = $this->scoped($locale, $topics)->select('p.id, p.pageKey, p.title, p.updatedAt, CASE WHEN p.publication IS NULL THEN 0 ELSE 1 END AS visible')
            ->orderBy('p.updatedAt', 'DESC')->addOrderBy('p.id', 'ASC')->setMaxResults($limit)->getQuery()->getArrayResult();
        return array_map(static fn (array $post): array => ['id' => $post['id'], 'pageKey' => $post['pageKey'], 'title' => $post['title'],
            'status' => $post['visible'] ? 'published' : 'draft', 'updatedAt' => $post['updatedAt']->format(DATE_ATOM)], $posts);
    }
    /** Limits a query to the given page/topic pairs of one language. */
    private function scoped(string $locale, array $topics): \Doctrine\ORM\QueryBuilder
    {
        $query = $this->createQueryBuilder('p')->where('p.locale = :locale')->setParameter('locale', $locale);
        $pairs = $query->expr()->orX(); $index = 0;
        foreach ($topics as $pageKey => $topic) {
            $pairs->add("p.pageKey = :page{$index} AND p.topic = :topic{$index}");
            $query->setParameter("page{$index}", $pageKey)->setParameter("topic{$index}", $topic); $index++;
        }
        return $query->andWhere($pairs);
    }
    /** Restricts public reads before pagination; never selects draft bodies or fields. */
    public function published(string $pageKey, string $topic, string $locale, int $offset, int $limit): array
    {
        return $this->createQueryBuilder('p')->select('p.id, p.publication, p.publishedAt, p.updatedAt, p.publishedSlug, p.commentMode')
            ->where('p.pageKey = :page AND p.topic = :topic AND p.locale = :locale')
            ->andWhere('p.publication IS NOT NULL AND p.publishedAt IS NOT NULL')
            ->setParameter('page', $pageKey)->setParameter('topic', $topic)->setParameter('locale', $locale)
            ->orderBy('p.publishedAt', 'DESC')->addOrderBy('p.id', 'ASC')
            ->setFirstResult($offset)->setMaxResults($limit)->getQuery()->getArrayResult();
    }
    /** Resolves canonical slugs and old reservations only while their owner is published. */
    public function publishedPost(string $pageKey, string $topic, string $locale, string $slug): ?array
    {
        return $this->createQueryBuilder('p')->select('p.id, p.publication, p.publishedAt, p.updatedAt, p.publishedSlug, p.commentMode')
            ->leftJoin(BlogPostPath::class, 'path', 'WITH', 'path.post = p AND path.slug = :slug')
            ->where('p.pageKey = :page AND p.topic = :topic AND p.locale = :locale')
            ->andWhere('p.publication IS NOT NULL AND p.publishedAt IS NOT NULL')
            ->andWhere('p.publishedSlug = :slug OR path.slug = :slug')
            ->setParameter('page', $pageKey)->setParameter('topic', $topic)->setParameter('locale', $locale)->setParameter('slug', $slug)
            ->setMaxResults(1)->getQuery()->getOneOrNullResult(\Doctrine\ORM\AbstractQuery::HYDRATE_ARRAY);
    }
}
