<?php

declare(strict_types=1);

namespace Vizyon\Feature\Preview\Service;

use Vizyon\Api\{CmsReader, PreviewReader};

/**
 * The page state previews start from: what the website shows now, or for a hidden page the saved
 * editing state, so editors see their content instead of template fallbacks. Never public output.
 */
final readonly class PageState
{
    /** Receives the public reader and the explicit draft contract. */
    public function __construct(private CmsReader $reader, private PreviewReader $drafts) {}

    /** @return array{title: string, seo: array, sections: array, media: array} */
    public function current(string $key, string $locale): array
    {
        $page = $this->reader->page($key, $locale);
        if ($page === null) {
            $draft = $this->drafts->previewPage($key, $locale);
            $page = ['title' => $draft['title'], 'seo' => $draft['seo'], 'sections' => $draft['values'], 'media' => $draft['media']];
        }
        return ['title' => '', 'seo' => [], 'sections' => [], 'media' => [], ...$page];
    }
}
