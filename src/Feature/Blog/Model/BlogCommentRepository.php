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
}
