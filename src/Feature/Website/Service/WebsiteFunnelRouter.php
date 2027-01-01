<?php

declare(strict_types=1);

namespace Vizyon\Feature\Website\Service;

use Closure;
use Vizyon\Feature\Localization\Service\WebsiteRouter;

/**
 * Resolves the own pages of published funnels at the paths chosen in the dashboard. Asked only after configured
 * pages and blog posts, and only while the website has the template `website/download-page`.
 */
final class WebsiteFunnelRouter
{
    /** Page key of funnel pages in matches; it is never a configured page. */
    public const PAGE_KEY = 'vizyon_download_page';
    public const TEMPLATE = 'website/download-page';

    /**
     * @param Closure(string, string, string): ?array $readPage published page view by locale, prefix-free path and hook id
     * @param Closure(string): list<array> $readPages published page views of one locale, for the sitemap
     */
    public function __construct(private bool $enabled, private Closure $readPage, private Closure $readPages) {}

    /** True while funnel pages are shown. */
    public function enabled(): bool { return $this->enabled; }

    /** A match like a page's, with the funnel under `downloadPage`; a trailing slash redirects to the canonical path. */
    public function resolve(WebsiteRouter $router, string $path, string $hook = ''): ?array
    {
        if (!$this->enabled) return null;
        $split = $router->split($path);
        $rest = $split === null ? '' : rtrim($split['path'], '/');
        if ($rest === '') return null;
        $funnel = ($this->readPage)($split['locale'], $rest, $hook);
        if ($funnel === null) return null;
        $canonical = $router->localized($funnel['page']['path'], $split['locale']);
        return ['pageKey' => self::PAGE_KEY, 'locale' => $split['locale'], 'funnelPage' => $funnel,
            'canonicalPath' => $canonical, 'redirectStatus' => $canonical === $path ? null : 301];
    }

    /** @return list<array{path: string, lastmod: ?string}> canonical paths of the published pages of one language. */
    public function routes(WebsiteRouter $router, string $locale): array
    {
        if (!$this->enabled) return [];
        return array_map(static fn (array $funnel) => ['path' => $router->localized($funnel['page']['path'], $locale), 'lastmod' => $funnel['updatedAt'] ?? null],
            ($this->readPages)($locale));
    }
}
