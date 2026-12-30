<?php

declare(strict_types=1);

namespace Vizyon\Testing;

use InvalidArgumentException;
use Vizyon\Api\CmsReader;
use Vizyon\Feature\General\Model\WebsiteLanguages;

/** Serves fixed published documents in the shapes of the real reader, so website templates run without a database. */
final class StubCmsReader implements CmsReader
{
    private array $general;
    private array $generalContent = [];
    private array $pages = [];
    private array $posts = [];

    /** @param array<string, mixed> $general Keys of general() that differ from an untouched installation. */
    public function __construct(array $general = [])
    {
        $presentation = $general['presentation'] ?? ['language' => 'de-DE', 'languages' => ['de-DE'],
            'timezone' => 'Europe/Berlin', 'dateFormat' => '', 'timeFormat' => ''];
        $this->general = $general + ['defaultTitle' => '', 'favicon' => null, 'seo' => [], 'headTags' => [], 'headLinks' => [],
            'seoMedia' => ['preview' => null, 'logo' => null], 'socialProfiles' => [], 'presentation' => $presentation,
            'routing' => WebsiteLanguages::policy($presentation)];
    }

    /** Sets the custom general values of one language; `media` is a list. */
    public function setGeneralContent(string $locale, array $elements, array $media = []): self
    {
        $this->generalContent[$locale] = ['elements' => $elements, 'media' => $media];
        return $this;
    }

    /** Publishes a page from `title`, `seo`, `sections`, `media` (by ID) and `lastModified`. */
    public function addPage(string $key, string $locale, array $document = []): self
    {
        $this->pages[$key][$locale] = ['key' => $key, 'locale' => $locale, ...$document + ['title' => '', 'seo' => [],
            'sections' => [], 'media' => [], 'lastModified' => null]];
        return $this;
    }

    /** @param list<string> $aliases Earlier slugs that still resolve to this post. */
    public function addPost(string $key, string $locale, array $post, array $aliases = [], bool $commentsEnabled = true): self
    {
        $id = count($this->posts[$key][$locale] ?? []) + 1;
        $post += ['id' => $id, 'title' => '', 'body' => '', 'bodyDelta' => null, 'elements' => [], 'slug' => 'post-' . $id,
            'publishedAt' => '2026-01-01T00:00:00+00:00', 'bodyHtml' => '', 'media' => []];
        $post += ['updatedAt' => $post['publishedAt']];
        $this->posts[$key][$locale][] = [$post, $aliases, $commentsEnabled];
        return $this;
    }

    /** Returns the website-wide settings. */
    public function general(): array
    {
        return $this->general;
    }

    /** Returns the custom general values, empty for languages without any. */
    public function generalContent(string $locale): array
    {
        return $this->generalContent[$locale] ?? ['elements' => [], 'media' => []];
    }

    /** Returns the added page or null. */
    public function page(string $key, string $locale): ?array
    {
        return $this->pages[$key][$locale] ?? null;
    }

    /** Lists posts newest first, with the pagination limits of the real reader. */
    public function posts(string $key, string $locale, int $offset = 0, int $limit = 50): array
    {
        if ($offset < 0 || $limit < 1 || $limit > 50) throw new InvalidArgumentException('Invalid blog pagination.');
        $posts = array_column($this->posts[$key][$locale] ?? [], 0);
        usort($posts, static fn (array $a, array $b): int => [$b['publishedAt'], $a['id']] <=> [$a['publishedAt'], $b['id']]);
        return array_slice($posts, $offset, $limit);
    }

    /** Resolves a slug or alias; only this detail carries `commentsEnabled`. */
    public function post(string $key, string $locale, string $slug): ?array
    {
        foreach ($this->posts[$key][$locale] ?? [] as [$post, $aliases, $commentsEnabled]) {
            if ($post['slug'] === $slug || in_array($slug, $aliases, true)) return [...$post, 'commentsEnabled' => $commentsEnabled];
        }
        return null;
    }
}
