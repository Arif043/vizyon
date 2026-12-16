<?php

declare(strict_types=1);

namespace Vizyon\Feature\Localization\Service;

use Vizyon\Feature\General\Model\WebsiteLanguages;
use Vizyon\Feature\Localization\Model\WebsitePath;
use Vizyon\Feature\Localization\Model\WebsitePagePaths;
use InvalidArgumentException;

/** Resolves website page keys and canonical URLs without changing CMS routes. */
final class WebsiteRouter
{
    private array $routes = [];
    private array $aliases = [];
    private array $policy;

    /** Accepts enabled website locales and pages with prefix-free path/paths definitions. */
    public function __construct(array $presentation, private array $pages)
    {
        $this->policy = WebsiteLanguages::policy($presentation);
        foreach ($pages as $page) {
            foreach (isset($page['paths']) ? $page['paths'] : [$page['path'] ?? ''] as $path) {
                $this->checkPath($path);
                if (WebsitePath::reserved($path)) throw new InvalidArgumentException('Website path is reserved for CMS infrastructure.');
            }
        }
        $this->index();
    }

    /** Generates a canonical path for navigation, sitemaps or language switching. */
    public function url(string $pageKey, ?string $locale = null): string
    {
        $locale ??= $this->policy['defaultLocale'];
        $this->language($locale);
        return $this->localized($this->path($pageKey, $locale), $locale);
    }
    /** Generates a published post URL without reading its content or the database. */
    public function postUrl(string $pageKey, string $slug, ?string $locale = null): string
    {
        if (strlen($slug) > 160 || !preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $slug)) throw new InvalidArgumentException('Expected a safe post slug.');
        $path = rtrim($this->url($pageKey, $locale), '/') . '/' . $slug;
        $this->checkPath($path);
        if (WebsitePath::reserved($path)) throw new InvalidArgumentException('Post path is reserved.');
        return $path;
    }

    /** Puts the language prefix in front of a prefix-free path, as for pages (download pages use it). */
    public function localized(string $path, string $locale): string
    {
        $this->checkPath($path); $language = $this->language($locale);
        $url = $this->policy['multilingual'] ? '/' . $language['prefix'] . ($path === '/' ? '/' : $path) : $path;
        $this->checkPath($url);
        return $url;
    }

    /** Splits a requested path into its language and the prefix-free rest; null without a matching prefix. */
    public function split(string $path): ?array
    {
        $this->checkPath($path);
        if (!$this->policy['multilingual']) return ['locale' => $this->policy['defaultLocale'], 'path' => $path];
        foreach ($this->policy['languages'] as $language) {
            $prefix = '/' . $language['prefix'];
            if (str_starts_with($path, $prefix . '/')) return ['locale' => $language['locale'], 'path' => substr($path, strlen($prefix))];
        }
        return null;
    }

    /** Resolves only known pages; redirect results must be applied by the frontend. */
    public function resolve(string $path): ?array
    {
        $this->checkPath($path);
        $route = $this->routes[$path] ?? $this->aliases[$path] ?? null;
        if ($route === null) return null;
        $canonical = $this->url($route['pageKey'], $route['locale']);
        return [...$route, 'canonicalPath' => $canonical, 'redirectStatus' => $canonical === $path ? null : 301];
    }

    /** Supplies the published routing-only policy and path map to optional frontend JavaScript. */
    public function configuration(): array
    {
        return ['routing' => $this->policy, 'pages' => WebsitePagePaths::fromDefinitions($this->pages)];
    }

    private function index(): void
    {
        foreach ($this->pages as $pageKey => $page) {
            foreach ($this->policy['languages'] as $language) {
                $locale = $language['locale'];
                if (isset($page['paths']) && !array_key_exists($locale, $page['paths'])) continue;
                $canonical = $this->url($pageKey, $locale);
                if (isset($this->routes[$canonical])) throw new InvalidArgumentException('Duplicate canonical website path.');
                $this->routes[$canonical] = ['pageKey' => $pageKey, 'locale' => $locale];
                $this->alias($pageKey, $language);
            }
        }
        if (array_intersect_key($this->routes, $this->aliases)) throw new InvalidArgumentException('Website path conflicts with a language alias.');
    }

    private function alias(string $pageKey, array $language): void
    {
        $path = $this->path($pageKey, $language['locale']);
        if ($path === '/') $this->aliases['/' . $language['prefix']] = ['pageKey' => $pageKey, 'locale' => $language['locale']];
        if ($this->policy['multilingual'] && $language['locale'] !== $this->policy['defaultLocale']) return;
        $alias = $this->policy['multilingual'] ? $path : '/' . $language['prefix'] . ($path === '/' ? '/' : $path);
        $this->aliases[$alias] = ['pageKey' => $pageKey, 'locale' => $language['locale']];
    }

    private function path(string $pageKey, ?string $locale): string
    {
        $page = $this->pages[$pageKey] ?? null;
        $path = isset($page['paths']) ? ($page['paths'][$locale] ?? null) : ($page['path'] ?? null);
        if (!is_string($path)) throw new InvalidArgumentException('No published page path for the requested locale.');
        $this->checkPath($path);
        return $path;
    }

    private function language(?string $locale): array
    {
        foreach ($this->policy['languages'] as $language) if ($language['locale'] === $locale) return $language;
        throw new InvalidArgumentException('The requested website language is not enabled.');
    }

    private function checkPath(string $path): void
    {
        if (strlen($path) > 2048 || !preg_match('~\A/(?:[a-z0-9_-]+/)*[a-z0-9_-]*\z~', $path)) {
            throw new InvalidArgumentException('Expected a safe absolute website path without query or fragment.');
        }
    }
}
