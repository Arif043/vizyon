<?php

declare(strict_types=1);

namespace Vizyon\Feature\Blog\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Blog\Model\{BlogDefinition, BlogPost, PostSlug};
use Vizyon\Feature\Content\Model\SectionDefaults;
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Feature\Media\Model\Media;

/** Website integration reads only explicitly published, page/topic/locale-scoped snapshots. */
final class PublishedBlog
{
    /** Receives trusted config and Doctrine persistence through DI. */
    public function __construct(private EntityManagerInterface $manager, private ContentCatalog $catalog) {}
    /** Returns bounded live documents, with no draft bodies or administrative version tokens. */
    public function posts(string $pageKey, string $locale, int $offset = 0, int $limit = 50): array
    {
        if ($offset < 0 || $limit < 1 || $limit > 50) throw new \InvalidArgumentException('Invalid blog pagination.');
        $page = $this->catalog->read()['pages'][$pageKey] ?? null;
        $blog = $page === null ? null : BlogDefinition::forPage($pageKey, $page);
        if ($blog === null) return [];
        $rows = $this->manager->getRepository(BlogPost::class)->published($pageKey, $blog['topic'], $locale, $offset, $limit);
        return array_map($this->document(...), $rows);
    }
    private function document(array $row): array
    {
        $document = $row['publication']; $media = [];
        $ids = SectionDefaults::mediaIds([$document['elements'], $document['bodyDelta'] ?? []]);
        foreach ($ids ? $this->manager->getRepository(Media::class)->findBy(['id' => array_values($ids)]) : [] as $item) {
            if ($item->ready()) $media[] = $item->toArray();
        }
        return ['id' => $row['id'], ...$document, 'slug' => $row['publishedSlug'], 'publishedAt' => $row['publishedAt']->format(DATE_ATOM), 'updatedAt' => $row['updatedAt']->format(DATE_ATOM),
            'bodyHtml' => RichTextRenderer::render($document['bodyDelta'], $document['body'], array_column($media, 'url', 'id')), 'media' => $media];
    }
    /** Public detail reads reject drafts, removed topics, foreign locales and unsafe segments. */
    public function post(string $pageKey, string $locale, string $slug): ?array
    {
        if (!PostSlug::valid($slug)) return null;
        $page = $this->catalog->read()['pages'][$pageKey] ?? null;
        $blog = $page === null ? null : BlogDefinition::forPage($pageKey, $page);
        if ($blog === null) return null;
        $row = $this->manager->getRepository(BlogPost::class)->publishedPost($pageKey, $blog['topic'], $locale, $slug);
        return $row === null ? null : [...$this->document($row), 'commentsEnabled' => $row['commentMode'] !== 'disabled'];
    }
}
