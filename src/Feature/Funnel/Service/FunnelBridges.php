<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Closure;
use Vizyon\Feature\Blog\Model\BlogDefinition;
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Feature\Download\Model\DownloadOffer;

/**
 * Bridge pages of hooks: a page of "Inhalt" or a published blog post ("post:<id>") that warms cold readers up
 * before the form. A page belongs to one funnel and cannot be a step of it at the same time.
 */
final class FunnelBridges
{
    /** Most posts offered per blog page. */
    private const POSTS = 200;

    private array $choices = [];

    /** @param Closure(string, string, int): list<array> $posts the published posts of a blog page from an offset, at most 50 */
    public function __construct(private FunnelPages $pages, private HookAddresses $addresses, private ContentCatalog $catalog, private Closure $posts) {}

    /** @return list<array{key: string, label: string, path: string}> pages and blog posts a hook can use, in a language. */
    public function choices(string $locale): array
    {
        if (isset($this->choices[$locale])) return $this->choices[$locale];
        $choices = $this->pages->choices($locale);
        foreach ($this->catalog->read()['pages'] as $key => $page) {
            if (BlogDefinition::forPage($key, $page) === null) continue;
            $path = $this->pages->path($key, $locale);
            if ($path !== '') array_push($choices, ...$this->posts($key, $locale, $path));
        }
        return $this->choices[$locale] = $choices;
    }

    /** Public path with base path of a bridge page, or ''. */
    public function path(string $key, string $locale): string
    {
        return array_column($this->choices($locale), 'path', 'key')[$key] ?? '';
    }

    /** Hooks with a bridge page get its address as their link; `formUrl` stays the address of the form. */
    public function addresses(array $hooks, string $locale): array
    {
        return array_map(function (array $hook) use ($locale): array {
            if ($hook['bridge'] === '') return [...$hook, 'formUrl' => $hook['url']];
            return [...$hook, 'formUrl' => $hook['url'], 'url' => $this->addresses->absolute($this->path($hook['bridge'], $locale), $hook['id'])];
        }, $hooks);
    }

    /** Checks the bridge pages of sent hooks against the chosen step pages; problems are noted per hook. */
    public function check(DownloadOffer $offer, array $hooks, array $stepPages, array &$errors): void
    {
        $stored = array_column($offer->hooks(), 'bridge', 'id'); $usage = $this->pages->usage($offer->locale());
        foreach ($hooks as $index => $hook) {
            $key = $hook['bridge'] ?? $stored[$hook['id']] ?? '';
            if ($key === '') continue;
            $problem = $this->problem($offer, $key, ($stored[$hook['id']] ?? '') === $key, $usage[$key] ?? [], $stepPages);
            if ($problem !== '') $errors["optin.hooks.{$index}.bridge"] = $problem;
        }
    }

    private function problem(DownloadOffer $offer, string $key, bool $unchanged, array $uses, array $stepPages): string
    {
        if (!$unchanged && $this->path($key, $offer->locale()) === '') return 'Diese Seite gibt es nicht. Bitte neu wählen.';
        $others = array_filter($uses, static fn (array $use) => $use['id'] !== $offer->id());
        if ($others !== []) return 'Diese Seite gehört schon zum Funnel „' . reset($others)['name'] . '“.';
        if (in_array($key, $stepPages, true)) return 'Diese Seite ist schon ein Schritt des Funnels. Wähle eine andere.';
        if (($stepPages['optin'] ?? '') === '' && $offer->pagePath() === '') return 'Die Brückenseite braucht ein Ziel: Wähle unter „Formular“ eine Seite oder lege eine eigene Seite an.';
        return '';
    }

    private function posts(string $key, string $locale, string $path): array
    {
        $found = [];
        for ($offset = 0; $offset < self::POSTS; $offset += 50) {
            $batch = ($this->posts)($key, $locale, $offset);
            foreach ($batch as $post) $found[] = ['key' => "post:{$post['id']}", 'label' => "Beitrag: {$post['title']}", 'path' => rtrim($path, '/') . "/{$post['slug']}"];
            if (count($batch) < 50) break;
        }
        return $found;
    }
}
