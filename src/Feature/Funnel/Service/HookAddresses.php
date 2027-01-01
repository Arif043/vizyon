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

    /**
     * The hooks of an offer view, each with its `url`; "" without an own page, a website or WEBSITE_ORIGIN.
     *
     * @return list<array{id: string, name: string, heading: string, intro: string, url: string}>
     */
    public function hooks(array $view, string $path): array
    {
        $local = $this->origin === '' || $path === '' ? null : ($this->localize)($path, $view['locale']);
        return array_map(fn (array $hook): array => [...$hook,
            'url' => $local === null ? '' : "{$this->origin}{$this->basePath}{$local}?h={$hook['id']}"], $view['hooks']);
    }
}
