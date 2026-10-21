<?php

declare(strict_types=1);

namespace Vizyon\Api;

/** Public PHP contract: websites receive documents, never persistence objects. */
interface CmsReader
{
    /** Returns website-wide settings and media URLs. */
    public function general(): array;
    /** Returns saved custom general values for an active language. */
    public function generalContent(string $locale): array;
    /** Returns an explicitly published page snapshot or null; never returns drafts. */
    public function page(string $key, string $locale): ?array;
    /** Returns explicitly published posts only. */
    public function posts(string $key, string $locale, int $offset = 0, int $limit = 50): array;
    /** Resolves a published post, including retained URL aliases. */
    public function post(string $key, string $locale, string $slug): ?array;
}
