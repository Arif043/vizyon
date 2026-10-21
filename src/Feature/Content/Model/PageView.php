<?php

declare(strict_types=1);

namespace Vizyon\Feature\Content\Model;

use Vizyon\Feature\Blog\Model\BlogDefinition;

/** Shapes authenticated metadata without exposing executable templates or unpublished body content. */
final class PageView
{
    /** Supplies an honest page summary; missing drafts are not created during reads. */
    public static function summary(string $key, array $page, ?PageDraft $draft, ?string $locale, string $defaultTitle): array
    {
        $values = $draft?->values() ?? ['title' => '', 'seo' => [], 'version' => 0];
        return ['key' => $key, 'label' => $page['label'], 'path' => isset($page['paths']) ? ($page['paths'][$locale ?? ''] ?? null) : $page['path'],
            'title' => $values['title'] !== '' ? $values['title'] : $defaultTitle, 'hasDraft' => $draft !== null, 'version' => $values['version'],
            'sectionCount' => count($page['sections']),
            'postsEnabled' => BlogDefinition::forPage($key, $page) !== null,
            ...($draft?->publicationStatus() ?? ['status' => 'draft', 'publishedAt' => null, 'hasUnpublishedChanges' => false])];
    }

    /** Exposes only supported editable fields plus an explicit section inventory. */
    public static function detail(string $key, array $page, ?PageDraft $draft, string $locale, string $defaultTitle): array
    {
        $fields = array_filter($page['seo']['elements'] ?? [], fn (array $field): bool => $field['type'] === 'text');
        return [...self::summary($key, $page, $draft, $locale, $defaultTitle), 'locale' => $locale,
            'languageAvailable' => !isset($page['paths']) || isset($page['paths'][$locale]),
            'defaultTitle' => $defaultTitle, 'blog' => BlogDefinition::forPage($key, $page), 'values' => $draft?->values() ?? ['title' => '', 'seo' => [], 'version' => 0],
            'titleDefinition' => $page['title'] ?? null, 'seoFields' => $fields,
            'additionalSeoFields' => count($fields) !== count($page['seo']['elements'] ?? []),
            'media' => array_values(array_map(static fn ($media): array => $media->toArray(), $draft?->media() ?? [])),
            'sections' => array_map(static fn (string $sectionKey, array $section): array => [
                ...SectionView::summary($sectionKey, $section),
                'values' => $draft?->sections()[$sectionKey] ?? SectionDefaults::values($section['elements'], $key . '@' . $locale . '.' . $sectionKey),
            ], array_keys($page['sections']), array_values($page['sections']))];
    }
}
