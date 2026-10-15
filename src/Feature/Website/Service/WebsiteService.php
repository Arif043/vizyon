<?php

declare(strict_types=1);

namespace Vizyon\Feature\Website\Service;

use Vizyon\Feature\Localization\Model\WebsitePath;
use Vizyon\Feature\Localization\Service\WebsiteRouter;
use Vizyon\Feature\General\Model\SeoHead;
use Closure;
use InvalidArgumentException;

/** Connects published frontend definitions to the shared language router. */
final class WebsiteService
{
    private ?WebsiteRouter $router = null;

    /** Lazy providers keep unconfigured sites DB-free; optional content reads follow route resolution. */
    public function __construct(private array $pages, private Closure $createRouter,
        private Closure $readGeneral, private string $basePath, private string $origin = '',
        private ?Closure $readContent = null, private ?WebsiteBlogRouter $blogs = null)
    {
        if ($origin !== '' && (!preg_match('~\Ahttps?://[^/?#]+\z~', $origin) || filter_var($origin, FILTER_VALIDATE_URL) === false
            || isset(parse_url($origin)['user']) || isset(parse_url($origin)['pass']))) throw new InvalidArgumentException('WEBSITE_ORIGIN must contain only the trusted HTTP(S) origin.');
        foreach ($pages as $page) {
            foreach (['template', ...(isset($page['postTemplate']) ? ['postTemplate'] : [])] as $field) {
                if (!is_string($page[$field] ?? null)
                    || !preg_match('~\Awebsite/(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-]+\z~', $page[$field])) {
                    throw new InvalidArgumentException('Expected a trusted website template name without a file extension.');
                }
            }
        }
    }

    /** Returns null for infrastructure and unknown/unsafe paths, never a CMS fallback. */
    public function resolve(string $path): ?array
    {
        if ($this->pages === [] || WebsitePath::reserved($path)) return null;
        $this->router = ($this->createRouter)($this->pages);
        try { return $this->router->resolve($path) ?? $this->blogs?->resolve($this->router, $path); }
        catch (InvalidArgumentException) { return null; }
    }

    /** Lists only published canonical URLs from the local routing snapshot, without database reads. */
    public function sitemap(): array
    {
        if ($this->pages === [] || $this->origin === '') return [];
        $router = ($this->createRouter)($this->pages);
        $urls = [];
        foreach (array_keys($this->pages) as $pageKey) {
            foreach ($router->configuration()['routing']['languages'] as $language) {
                try { $urls[] = $this->origin . $this->basePath . $router->url($pageKey, $language['locale']); }
                catch (InvalidArgumentException) { /* Unpublished language variants are omitted. */ }
            }
        }
        return array_values(array_unique($urls));
    }

    /** Supplies only the selected public page and general website settings to its template. */
    public function page(array $match): array
    {
        $general = ($this->readGeneral)();
        $page = $this->pages[$match['pageKey']];
        $post = $match['blogPost'] ?? null;
        $content = $this->readContent === null ? [] : ($this->readContent)($match['pageKey'], $match['locale'], $post);
        if ($post !== null) $content = [...$content, 'title' => $post['title'], 'seo' => [], 'blogPost' => $post];
        $page = array_replace($page, array_intersect_key($content, ['title' => true, 'seo' => true]));
        $page['home'] = $post === null && ($page['paths'][$match['locale']] ?? $page['path'] ?? '') === '/';
        $head = SeoHead::build($general, $page, $match['locale'], $this->basePath . $match['canonicalPath'], $this->alternates($match), $this->origin);
        return ['template' => $post === null ? $page['template'] : ($page['postTemplate'] ?? $page['template']), 'data' => [
            ...$content,
            'pageKey' => $match['pageKey'], 'locale' => $match['locale'],
            'basePath' => $this->basePath, 'general' => $general,
            ...$head, 'websiteRouter' => $this->router,
            'routingSettings' => $this->router->configuration(),
        ]];
    }
    private function alternates(array $match): array
    {
        if (isset($match['blogPost'])) return [$match['locale'] => $this->basePath . $match['canonicalPath']];
        $alternates = [];
        foreach ($this->router->configuration()['routing']['languages'] as $language) {
            try { $alternates[$language['locale']] = $this->basePath . $this->router->url($match['pageKey'], $language['locale']); }
            catch (InvalidArgumentException) { /* Missing translations never receive alternate links. */ }
        }
        return $alternates;
    }
}
