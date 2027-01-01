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
        private ?Closure $readContent = null, private ?WebsiteBlogRouter $blogs = null, private ?Closure $readPosts = null,
        private ?WebsiteDownloadRouter $downloads = null, private ?Closure $readFunnelStep = null)
    {
        if ($origin !== '' && (!preg_match('~\Ahttps?://[^/?#]+\z~', $origin) || filter_var($origin, FILTER_VALIDATE_URL) === false
            || isset(parse_url($origin)['user']) || isset(parse_url($origin)['pass']))) throw new InvalidArgumentException('WEBSITE_ORIGIN must contain only the trusted HTTP(S) origin.');
        foreach ($pages as $page) {
            if (!is_bool($page['listPosts'] ?? false)) throw new InvalidArgumentException('listPosts must be a boolean.');
            foreach (['template', ...(isset($page['postTemplate']) ? ['postTemplate'] : [])] as $field) {
                if (!is_string($page[$field] ?? null)
                    || !preg_match('~\Awebsite/(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-]+\z~', $page[$field])) {
                    throw new InvalidArgumentException('Expected a trusted website template name without a file extension.');
                }
            }
        }
    }

    /** Returns null for infrastructure and unknown/unsafe paths, never a CMS fallback. `h` of the query names the hook of a download page. */
    public function resolve(string $path, array $query = []): ?array
    {
        if ($this->pages === [] || WebsitePath::reserved($path)) return null;
        $this->router = ($this->createRouter)($this->pages);
        $hook = is_string($query['h'] ?? null) ? $query['h'] : '';
        try {
            $match = $this->router->resolve($path);
            $match ??= $this->blogs?->resolve($this->router, $path);
            if ($match !== null && $hook !== '') $match['hook'] = $hook;
            return $match ?? $this->downloads?->resolve($this->router, $path, $hook);
        }
        catch (InvalidArgumentException) { return null; }
    }

    /** A prefix-free path with the language prefix of the website, or null without a website or for an unsafe path. */
    public function localized(string $path, string $locale): ?string
    {
        if ($this->pages === []) return null;
        try { return ($this->createRouter)($this->pages)->localized($path, $locale); }
        catch (InvalidArgumentException) { return null; }
    }

    /** True when a configured page or a blog post answers the prefix-free path in this language (download pages must not hide them). */
    public function owns(string $path, string $locale): bool
    {
        if ($this->pages === []) return false;
        if (WebsitePath::reserved($path)) return true;
        $this->router = ($this->createRouter)($this->pages);
        try { $url = $this->router->localized($path, $locale); return ($this->router->resolve($url) ?? $this->blogs?->resolve($this->router, $url)) !== null; }
        catch (InvalidArgumentException) { return false; }
    }

    /** @return list<array{path: string, lastmod: ?string}> own pages of published downloads in every language, for the sitemap. */
    public function downloadRoutes(): array
    {
        if ($this->pages === [] || $this->downloads === null || !$this->downloads->enabled()) return [];
        $this->router = ($this->createRouter)($this->pages); $routes = [];
        foreach ($this->router->configuration()['routing']['languages'] as $language) {
            try { array_push($routes, ...$this->downloads->routes($this->router, $language['locale'])); } catch (InvalidArgumentException) { /* Unsafe stored paths are left out. */ }
        }
        return $routes;
    }

    /** @return list<array{pageKey: string, locale: string, path: string}> canonical routes from the routing snapshot. */
    public function routes(): array
    {
        if ($this->pages === []) return [];
        $this->router = ($this->createRouter)($this->pages); $routes = [];
        foreach (array_keys($this->pages) as $pageKey) {
            foreach ($this->router->configuration()['routing']['languages'] as $language) {
                try { $routes[] = ['pageKey' => $pageKey, 'locale' => $language['locale'], 'path' => $this->router->url($pageKey, $language['locale'])]; }
                catch (InvalidArgumentException) { /* Unpublished language variants are omitted. */ }
            }
        }
        return $routes;
    }

    /** Canonical path of a published post beneath its page, or null for unsafe slugs. */
    public function postPath(string $pageKey, string $slug, string $locale): ?string
    {
        $this->router ??= ($this->createRouter)($this->pages);
        try { return $this->router->postUrl($pageKey, $slug, $locale); } catch (InvalidArgumentException) { return null; }
    }

    /** Resolves a configured page (optionally one post beneath it) to its canonical match; null without a URL. */
    public function match(string $pageKey, string $locale, ?array $post = null): ?array
    {
        if (!isset($this->pages[$pageKey])) return null;
        $this->router = ($this->createRouter)($this->pages);
        try {
            $match = $this->router->resolve($this->router->url($pageKey, $locale));
            if ($match === null || $post === null) return $match;
            return [...$match, 'blogPost' => $post, 'canonicalPath' => $this->router->postUrl($pageKey, $post['slug'], $locale), 'redirectStatus' => null];
        } catch (InvalidArgumentException) { return null; }
    }

    /** Names the page for site-wide previews: the language's homepage, else the first configured page. */
    public function homeKey(string $locale): ?string
    {
        foreach ($this->pages as $key => $page) if (($page['paths'][$locale] ?? $page['path'] ?? null) === '/') return $key;
        return array_key_first($this->pages);
    }

    /** Supplies the selected page and general website settings; previews pass their own content document. */
    public function page(array $match, ?array $content = null): array
    {
        $general = ($this->readGeneral)();
        if (isset($match['downloadPage'])) return $this->downloadPage($match, $general);
        $page = $this->pages[$match['pageKey']];
        $post = $match['blogPost'] ?? null;
        $content ??= $this->readContent === null ? [] : ($this->readContent)($match['pageKey'], $match['locale'], $post);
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
            ...$this->postList($match, $page, $post),
            ...$this->funnelStep($match, $post),
        ]];
    }
    /** A page that is a step of a funnel gets `funnelStep` for templates/website/funnel-step.php. */
    private function funnelStep(array $match, ?array $post): array
    {
        // A blog post can be the bridge page of a hook; it is asked for as "post:<id>".
        $key = $post === null ? $match['pageKey'] : 'post:' . ($post['id'] ?? '');
        $step = $this->readFunnelStep === null ? null : ($this->readFunnelStep)($key, $match['locale'], $match['hook'] ?? '');
        if ($step === null) return [];
        // The sign-up page also gets the contents of the shown hook as `funnelHook`.
        $hook = isset($step['values']) ? ['funnelHook' => ['id' => $step['hook'], 'values' => $step['values'], 'media' => $step['media'] ?? []]] : [];
        return ['funnelStep' => $step, ...$hook];
    }

    /** The own page of a download offer: its texts as title and description, rendered by `website/download-page`. */
    private function downloadPage(array $match, array $general): array
    {
        $offer = $match['downloadPage'];
        $page = ['title' => $offer['page']['title'], 'seo' => array_filter(['description' => $offer['page']['description']]), 'home' => false];
        $head = SeoHead::build($general, $page, $match['locale'], $this->basePath . $match['canonicalPath'], [$match['locale'] => $this->basePath . $match['canonicalPath']], $this->origin);
        return ['template' => WebsiteDownloadRouter::TEMPLATE, 'data' => ['title' => $page['title'], 'seo' => $page['seo'], 'downloadPage' => $offer,
            'pageKey' => $match['pageKey'], 'locale' => $match['locale'], 'basePath' => $this->basePath, 'general' => $general,
            ...$head, 'websiteRouter' => $this->router, 'routingSettings' => $this->router->configuration()]];
    }

    /** Opt-in (`listPosts`) list of the newest published posts for a blog overview page. */
    private function postList(array $match, array $page, ?array $post): array
    {
        if ($post !== null || !($page['listPosts'] ?? false) || $this->readPosts === null) return [];
        return ['blogPosts' => ($this->readPosts)($match['pageKey'], $match['locale'])];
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
