<?php

declare(strict_types=1);

namespace Vizyon\Feature\Blog\Service;

use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\Blog\Model\{BlogCommentRepository, BlogPostRepository};
use Vizyon\Feature\Content\Service\ContentService;

/** Summarizes every blog the account may open, for the dashboard's collected view. */
final class BlogOverview
{
    private const RECENT = 8;

    /** Receives configured page access and the post and comment queries. */
    public function __construct(private ContentService $content, private BlogPostRepository $posts,
        private BlogCommentRepository $comments) {}

    /** Lists blogs with counts and the latest changed posts in one content language. */
    public function summary(User $actor, ?string $locale): array
    {
        $catalog = $this->content->overview($actor, $locale);
        if ($catalog['locale'] === null) return ['locale' => null, 'blogs' => [], 'recent' => []];
        $blogs = $this->blogs($actor, $catalog['pages'], $catalog['locale']);
        $topics = array_column($blogs, 'topic', 'pageKey');
        $statistics = $this->posts->statistics($catalog['locale'], $topics);
        $pending = $actor->can('moderateComments') ? $this->comments->pending($catalog['locale'], $topics) : null;
        foreach ($blogs as &$blog) {
            $counts = $statistics[$blog['pageKey']] ?? ['total' => 0, 'published' => 0, 'updatedAt' => null];
            $blog = [...$blog, ...$counts, 'pendingComments' => $pending === null ? null : ($pending[$blog['pageKey']] ?? 0)];
        }
        return ['locale' => $catalog['locale'], 'blogs' => $blogs,
            'recent' => $this->posts->recent($catalog['locale'], $topics, self::RECENT)];
    }

    /** Keeps only pages with a blog that exists in the selected language. */
    private function blogs(User $actor, array $pages, string $locale): array
    {
        $blogs = [];
        foreach ($pages as $page) {
            if (!$page['postsEnabled']) continue;
            $detail = $this->content->detail($actor, $page['key'], $locale);
            if (!$detail['languageAvailable'] || !$detail['blog']) continue;
            $blogs[] = ['pageKey' => $page['key'], 'pageLabel' => $page['label'], 'path' => $page['path'],
                'label' => $detail['blog']['label'], 'topic' => $detail['blog']['topic'], 'canCreatePosts' => $detail['canEditPosts']];
        }
        return $blogs;
    }
}
