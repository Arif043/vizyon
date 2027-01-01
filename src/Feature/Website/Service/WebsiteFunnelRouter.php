<?php

declare(strict_types=1);

namespace Vizyon\Feature\Website\Service;

use Closure;
use Vizyon\Feature\Localization\Service\WebsiteRouter;

/** Resolves the pages of funnels at the addresses chosen in the dashboard. Asked only after configured pages and blog posts. */
final class WebsiteFunnelRouter
{
    /** Page key of funnel pages in matches; it is never a configured page. */
    public const PAGE_KEY = 'vizyon_funnel_page';

    /**
     * @param Closure(string, string, string): ?array $readPage page view by locale, prefix-free path and hook id
     * @param Closure(string): list<array{path: string, updatedAt: string}> $readPages listed pages of one locale, for the sitemap
     */
    public function __construct(private Closure $readPage, private Closure $readPages) {}

    /** A match like a page's, with the funnel page under `funnelPage`; a trailing slash redirects to the canonical path. */
    public function resolve(WebsiteRouter $router, string $path, string $hook = ''): ?array
    {
        $split = $router->split($path);
        $rest = $split === null ? '' : rtrim($split['path'], '/');
        if ($rest === '' || preg_match('~\A(?:/[a-z0-9]+(?:-[a-z0-9]+)*)+\z~', $rest) !== 1) return null;
        $page = ($this->readPage)($split['locale'], $rest, $hook);
        if ($page === null) return null;
        $canonical = $router->localized($page['path'], $split['locale']);
        return ['pageKey' => self::PAGE_KEY, 'locale' => $split['locale'], 'funnelPage' => $page,
            'canonicalPath' => $canonical, 'redirectStatus' => $canonical === $path ? null : 301];
    }

    /** @return list<array{path: string, lastmod: ?string}> canonical paths of the listed pages of one language. */
    public function routes(WebsiteRouter $router, string $locale): array
    {
        return array_map(static fn (array $page) => ['path' => $router->localized($page['path'], $locale), 'lastmod' => $page['updatedAt']],
            ($this->readPages)($locale));
    }
}
