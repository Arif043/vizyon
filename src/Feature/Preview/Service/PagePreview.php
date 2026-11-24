<?php

declare(strict_types=1);

namespace Vizyon\Feature\Preview\Service;

use Vizyon\Api\CmsReader;
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\Content\Model\{PageInput, SectionInput};
use Vizyon\Feature\Content\Service\{ContentCatalog, ContentService};
use Vizyon\Feature\Preview\Model\{PreviewDocument, PreviewTarget, PreviewUploads};
use Vizyon\Shared\Http\ApiException;

/** Previews unsaved page title/SEO or one unsaved section over the page the website shows now. */
final class PagePreview implements PreviewBuilder
{
    /** Reuses the editor's access policy and the public reader for everything not being edited. */
    public function __construct(private ContentService $content, private ContentCatalog $catalog,
        private CmsReader $reader, private string $basePath) {}

    public function build(User $actor, PreviewTarget $target, mixed $payload, PreviewUploads $uploads): PreviewDocument
    {
        $detail = $this->content->detail($actor, $target->key, $target->locale);
        if (!$detail['canEdit']) throw new ApiException(403, 'content_forbidden', 'Dein Zugang oder die gewählte Seitensprache erlaubt keine Vorschau dieser Seite.');
        $current = $this->reader->page($detail['key'], $detail['locale']) ?? [];
        $current = ['title' => '', 'seo' => [], 'sections' => [], 'media' => [], ...$current];
        $content = $target->kind === 'section'
            ? $this->section($detail, (string) $target->section, $payload, $uploads, $current)
            : $this->metadata($detail, $payload, $current);
        return new PreviewDocument($detail['key'], $detail['locale'], content: $content);
    }

    private function metadata(array $detail, mixed $payload, array $current): array
    {
        $catalog = $this->catalog->read();
        $input = PageInput::fromInput($payload, $catalog['pages'][$detail['key']], $catalog['hash']);
        return [...$current, 'title' => $input->title, 'seo' => $input->seo];
    }

    private function section(array $detail, string $key, mixed $payload, PreviewUploads $uploads, array $current): array
    {
        $section = array_column($detail['sections'], null, 'key')[$key]
            ?? throw new ApiException(404, 'content_section_not_found', 'Dieser Abschnitt ist nicht in der Config enthalten.');
        if (!is_array($payload) || !is_array($payload['elements'] ?? null)) throw new ApiException(422, 'invalid_section', 'Bitte gültige Abschnittsdaten übermitteln.');
        if (($payload['schemaHash'] ?? null) !== $detail['schemaHash']) throw new ApiException(409, 'content_config_changed', 'Die Konfiguration wurde geändert. Bitte den aktuellen Stand laden.');
        $media = PreviewMedia::of($detail['media'], $uploads, $this->basePath);
        $values = (new SectionInput($media->accept(...)))->values((array) $section['definitions'], $payload['elements'], $section['values']);
        return [...$current, 'sections' => [...$current['sections'], $key => $values], 'media' => [...$current['media'], ...$media->documents()]];
    }
}
