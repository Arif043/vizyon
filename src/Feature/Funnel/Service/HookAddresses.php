<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

/** The address of a hook link: the page's own address with the query parameter `h`. It combines with `&utm_source=…`. */
final class HookAddresses
{
    public function __construct(private string $origin) {}

    /** The full address of a hook link for a public path that already has the base path; "" without path or origin. */
    public function absolute(string $path, string $hook): string
    {
        return $this->origin === '' || $path === '' ? '' : "{$this->origin}{$path}?h={$hook}";
    }

    /**
     * The hooks of a funnel view, each with `url`, the link to share: the entry page with the hook's id.
     *
     * @return list<array>
     */
    public function hooks(array $view, string $entry): array
    {
        return array_map(fn (array $hook): array => [...$hook, 'url' => $this->absolute($entry, $hook['id'])], $view['hooks']);
    }
}
