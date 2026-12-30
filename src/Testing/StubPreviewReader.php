<?php

declare(strict_types=1);

namespace Vizyon\Testing;

use Vizyon\Api\PreviewReader;
use Vizyon\Shared\Http\ApiException;

/** Fixed drafts for preview templates, without a database or page catalog. */
final class StubPreviewReader implements PreviewReader
{
    private array $drafts = [];

    /** Adds a draft from the keys of previewPage(); missing keys are empty. */
    public function addPage(string $key, string $locale, array $draft = []): self
    {
        $this->drafts[$key][$locale] = $draft + ['pageLabel' => $key, 'definitions' => [], 'title' => '', 'seo' => [],
            'values' => [], 'media' => [], 'blog' => null];
        return $this;
    }

    /** Returns the draft or the 404 of the real reader; `navigation` defaults to all added pages. */
    public function previewPage(string $key, string $locale): array
    {
        $draft = $this->drafts[$key][$locale]
            ?? throw new ApiException(404, 'page_not_found', 'Diese Seite ist nicht vorhanden.');
        return $draft + ['navigation' => $this->navigation()];
    }

    private function navigation(): array
    {
        return array_map(static fn (array $locales): array => ['label' => reset($locales)['pageLabel']], $this->drafts);
    }
}
