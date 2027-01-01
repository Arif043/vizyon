<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Closure;

/**
 * The address of the opt-in page per hook: the page's own path with the query parameter `h`, built from the settings
 * only. It combines with campaign parameters (`&utm_source=…`).
 */
final class HookAddresses
{
    /** @param Closure(string, string): ?string $localize adds the language prefix of the website to a path */
    public function __construct(private string $origin, private string $basePath, private Closure $localize) {}

    /** The full address of a hook link for a public path that already has the base path; "" without path or origin. */
    public function absolute(string $path, string $hook): string
    {
        return $this->origin === '' || $path === '' ? '' : "{$this->origin}{$path}?h={$hook}";
    }

    /** The public path (with base path) of a prefix-free path of the website in a language, or ''. */
    public function localPath(string $path, string $locale): string
    {
        $local = $path === '' ? null : ($this->localize)($path, $locale);
        return $local === null ? '' : $this->basePath . $local;
    }

    /**
     * The hooks of a funnel view, each with its `url`; "" without an own page, a website or WEBSITE_ORIGIN.
     *
     * @return list<array{id: string, name: string, heading: string, intro: string, url: string}>
     */
    public function hooks(array $view, string $path, bool $localized = false): array
    {
        $local = $this->origin === '' || $path === '' ? null : ($localized ? $path : ($this->localize)($path, $view['locale']));
        return array_map(fn (array $hook): array => [...$hook,
            'url' => $local === null ? '' : $this->origin . ($localized ? '' : $this->basePath) . "{$local}?h={$hook['id']}"], $view['hooks']);
    }
}
