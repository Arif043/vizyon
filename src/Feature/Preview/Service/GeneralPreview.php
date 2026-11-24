<?php

declare(strict_types=1);

namespace Vizyon\Feature\Preview\Service;

use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\Content\Model\SectionInput;
use Vizyon\Feature\General\Service\GeneralContentService;
use Vizyon\Feature\Preview\Model\{PreviewDocument, PreviewTarget, PreviewUploads};
use Vizyon\Feature\Website\Service\WebsiteService;
use Vizyon\Shared\Http\ApiException;

/** Previews unsaved general content (footer, contact data …) on the language's homepage. */
final class GeneralPreview implements PreviewBuilder
{
    /** Reuses the general content editor's language and access policy. */
    public function __construct(private GeneralContentService $general, private WebsiteService $website) {}

    public function build(User $actor, PreviewTarget $target, mixed $payload, PreviewUploads $uploads): PreviewDocument
    {
        $data = $this->general->read($target->locale, $actor);
        if (!$data['canEdit']) throw new ApiException(403, 'general_content_forbidden', 'Nur Administratoren können allgemeine Inhalte in einer aktiven Sprache ansehen.');
        if (!is_array($payload) || !is_array($payload['elements'] ?? null)) throw new ApiException(422, 'invalid_general_content', 'Bitte gültige Inhalte übermitteln.');
        if (($payload['schemaHash'] ?? null) !== $data['schemaHash']) throw new ApiException(409, 'general_content_conflict', 'Die Config wurde geändert. Bitte neu laden.');
        $media = PreviewMedia::of($data['media'], $uploads);
        $values = (new SectionInput($media->accept(...)))->values((array) $data['definitions'], $payload['elements'], (array) $data['elements']);
        $pageKey = $target->key ?? $this->website->homeKey($data['locale']) ?? throw PreviewService::unavailable();
        return new PreviewDocument($pageKey, $data['locale'], generalContent: ['elements' => $values, 'media' => array_values($media->documents())]);
    }
}
