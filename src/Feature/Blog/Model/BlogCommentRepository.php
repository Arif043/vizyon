<?php

declare(strict_types=1);

namespace Vizyon\Feature\Blog\Model;

use Doctrine\ORM\EntityRepository;

/** Bounds all comment reads and filters public visibility in the query itself. */
final class BlogCommentRepository extends EntityRepository
{
    /** Loads one post's public or administrative list without exposing retry tokens. */
    public function listing(BlogPost $post, int $offset, bool $admin, ?string $status = null): array
    {
        $scope = ['post' => $post];
        if (!$admin || $status !== null) $scope['status'] = $admin ? $status : 'approved';
        $rows = $this->findBy($scope, ['createdAt' => $admin ? 'DESC' : 'ASC', 'id' => 'ASC'], 50, $offset);
        return ['comments' => array_map(static fn (BlogComment $comment): array => $comment->toArray($admin), $rows),
            'total' => $this->count($scope), 'offset' => $offset, 'limit' => 50];
    }

    /**
     * Counts comments waiting for moderation per configured blog of one language.
     *
     * @param array<string, string> $topics topic per page key
     */
    public function pending(string $locale, array $topics): array
    {
        if ($topics === []) return [];
        $query = $this->createQueryBuilder('c')->select('p.pageKey, p.topic, COUNT(c.id) AS pending')->join('c.post', 'p')
            ->where('c.status = :status AND p.locale = :locale')->setParameter('status', 'pending')->setParameter('locale', $locale)
            ->groupBy('p.pageKey, p.topic');
        $result = [];
        foreach ($query->getQuery()->getArrayResult() as $row) {
            if (($topics[$row['pageKey']] ?? null) === $row['topic']) $result[$row['pageKey']] = (int) $row['pending'];
        }
        return $result;
    }
}
