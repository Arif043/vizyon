<?php

declare(strict_types=1);

namespace Vizyon\Feature\Website\Service;

use Closure;

/**
 * Builds sitemap.xml from the saved state on every request: indexable pages in every published
 * language plus their published blog posts and the own pages of published downloads, each with lastmod. Nothing is stored or scheduled.
 */
final class SitemapService
{
    /** Maximum URLs in one sitemap file (sitemaps.org protocol). */
    public const LIMIT = 50000;
    private const PAGE_SIZE = 50;

    /**
     * @param Closure(): array $readGeneral website settings incl. `seo`
     * @param Closure(string, string): ?array $readPage published page incl. `seo` and `lastModified`
     * @param Closure(string, string, int): array $readPosts published posts, paginated by offset
     */
    public function __construct(private WebsiteService $website, private Closure $readGeneral, private Closure $readPage,
        private Closure $readPosts, private string $origin, private string $basePath) {}

    /** Public address of the sitemap, or null while it cannot exist (no origin, no pages, site-wide noindex). */
    public function url(): ?string
    {
        try { return $this->blocker() === null ? $this->origin . $this->basePath . '/sitemap.xml' : null; }
        catch (\Throwable) { return null; } // robots.txt must never fail because routing is unavailable
    }

    /** @return array{available: bool, reason: string, url: ?string, urls: list<array{loc: string, lastmod: ?string}>} */
    public function build(): array
    {
        $reason = $this->blocker();
        $urls = $reason === null ? $this->entries() : [];
        if ($reason === null && $urls === []) $reason = 'empty';
        return ['available' => $reason === null, 'reason' => $reason ?? '', 'url' => $reason === null ? $this->url() : null, 'urls' => $urls];
    }

    private function blocker(): ?string
    {
        if ($this->origin === '') return 'origin';
        if ($this->website->routes() === []) return 'empty';
        return self::noindex(($this->readGeneral)()['seo']['robots'] ?? '') ? 'noindex' : null;
    }

    private function entries(): array
    {
        $urls = [];
        foreach ($this->website->routes() as $route) {
            $page = ($this->readPage)($route['pageKey'], $route['locale']) ?? [];
            if (!self::noindex($page['seo']['robots'] ?? '')) $urls[] = $this->entry($route['path'], $page['lastModified'] ?? null);
            foreach ($this->posts($route['pageKey'], $route['locale']) as $entry) $urls[] = $entry;
            if (count($urls) >= self::LIMIT) return array_slice($urls, 0, self::LIMIT);
        }
        foreach ($this->website->downloadRoutes() as $route) $urls[] = $this->entry($route['path'], $route['lastmod']);
        return array_slice($urls, 0, self::LIMIT);
    }

    private function posts(string $pageKey, string $locale): array
    {
        $entries = [];
        for ($offset = 0; $offset < self::LIMIT; $offset += self::PAGE_SIZE) {
            $page = ($this->readPosts)($pageKey, $locale, $offset);
            foreach ($page as $post) {
                $path = $this->website->postPath($pageKey, (string) ($post['slug'] ?? ''), $locale);
                if ($path !== null) $entries[] = $this->entry($path, $post['updatedAt'] ?? $post['publishedAt'] ?? null);
            }
            if (count($page) < self::PAGE_SIZE) break;
        }
        return $entries;
    }

    private function entry(string $path, ?string $modified): array
    {
        return ['loc' => $this->origin . $this->basePath . $path, 'lastmod' => $modified];
    }

    private static function noindex(string $robots): bool { return str_contains(strtolower($robots), 'noindex'); }
}
