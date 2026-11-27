<?php

declare(strict_types=1);

namespace Vizyon\Feature\Content\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Api\{CmsReader, PreviewReader};
use Vizyon\Feature\Blog\Model\BlogDefinition;
use Vizyon\Feature\Blog\Service\PublishedBlog;
use Vizyon\Feature\Content\Model\PageDraft;
use Vizyon\Feature\General\Service\{GeneralContentService, GeneralService};
use Vizyon\Shared\Http\ApiException;

/** CMS boundary for website reads; Doctrine and entity lifetimes remain internal. */
final class CmsReadService implements CmsReader, PreviewReader
{
    /**
     * Keeps database services lazy so unconfigured/static pages need no connection.
     * @param \Closure(): EntityManagerInterface $manager
     * @param \Closure(): GeneralService $settings
     * @param \Closure(): GeneralContentService $custom
     * @param \Closure(): PublishedBlog $blog
     */
    public function __construct(private \Closure $manager, private ContentCatalog $catalog,
        private \Closure $settings, private \Closure $custom, private \Closure $blog,
        private string $basePath) {}
    /** Returns settings without exposing managed entities. */
    public function general(): array { return ($this->settings)()->get()->toArray($this->basePath); }
    /** Returns configured values only; absent general definitions need no database query. */
    public function generalContent(string $locale): array
    {
        return $this->catalog->read()['general'] === [] ? ['elements' => [], 'media' => []] : ($this->custom)()->publicValues($locale);
    }
    /** Public reads use the protected reader and include only snapshot-owned media. */
    public function page(string $key, string $locale): ?array
    {
        $page = $this->catalog->read()['pages'][$key] ?? null;
        if (!$page || !in_array($locale, ($this->settings)()->get()->presentation()['languages'], true)
            || (isset($page['paths']) && !isset($page['paths'][$locale]))) return null;
        $draft = ($this->manager)()->find(PageDraft::class, PageDraft::identity($key, $locale));
        $document = $draft?->publication(); if ($document === null) return null;
        $ids = \Vizyon\Feature\Content\Model\SectionDefaults::mediaIds($document['sections']); $media = [];
        foreach ($draft->media() as $item) if (isset($ids[$item->id()]) && $item->ready()) $media[$item->id()] = $item->toArray($this->basePath);
        return ['key' => $key, 'locale' => $locale, ...$document, 'media' => $media, 'lastModified' => $draft->publishedAt()?->format(DATE_ATOM)];
    }
    /** Returns published snapshots through the CMS publication policy. */
    public function posts(string $key, string $locale, int $offset = 0, int $limit = 50): array
    {
        return ($this->blog)()->posts($key, $locale, $offset, $limit);
    }
    /** Resolves published slugs through the CMS publication policy. */
    public function post(string $key, string $locale, string $slug): ?array { return ($this->blog)()->post($key, $locale, $slug); }
    /** Provides explicit preview data, without treating drafts as published content. */
    public function previewPage(string $key, string $locale): array
    {
        $pages = $this->catalog->read()['pages'];
        $page = $pages[$key] ?? throw new ApiException(404, 'page_not_found', 'Diese Seite ist nicht vorhanden.');
        if (!in_array($locale, ($this->settings)()->get()->presentation()['languages'], true)
            || (isset($page['paths']) && !isset($page['paths'][$locale]))) throw new ApiException(404, 'page_not_found', 'Diese Sprachvariante ist nicht vorhanden.');
        $draft = ($this->manager)()->find(PageDraft::class, PageDraft::identity($key, $locale));
        $media = [];
        foreach ($draft?->media() ?? [] as $item) $media[$item->id()] = $item->toArray($this->basePath);
        return ['navigation' => $pages, 'pageLabel' => $page['label'], 'definitions' => $page['sections'],
            'title' => $draft?->values()['title'] ?? '', 'seo' => $draft?->values()['seo'] ?? [],
            'values' => $draft?->sections() ?? [], 'media' => $media, 'blog' => BlogDefinition::forPage($key, $page)];
    }
}
