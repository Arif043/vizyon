<?php

declare(strict_types=1);

namespace Vizyon\Feature\Preview\Service;

use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\Preview\Model\{PreviewDocument, PreviewTarget, PreviewUploads};
use Vizyon\Feature\Website\Service\WebsiteService;
use Vizyon\Shared\Http\ApiException;

/** Use case: turn an editor's unsaved state into a private, short-lived website preview. */
final class PreviewService
{
    /** @param array<string, PreviewBuilder> $builders one strategy per PreviewTarget kind */
    public function __construct(private array $builders, private PreviewStore $store, private WebsiteService $website) {}

    /** Validates like a save, checks the page has a website URL and stores the result in the session. */
    public function create(User $actor, mixed $body): string
    {
        if (!is_array($body) || array_diff(array_keys($body), ['target', 'payload', 'uploads'])) throw new ApiException(422, 'invalid_preview', 'Bitte gültige Vorschaudaten übermitteln.');
        $target = PreviewTarget::fromInput($body['target'] ?? null);
        $builder = $this->builders[$target->kind] ?? throw new ApiException(422, 'invalid_preview', 'Für diesen Bereich gibt es keine Vorschau.');
        $document = $builder->build($actor, $target, $body['payload'] ?? null, PreviewUploads::fromInput($body['uploads'] ?? null));
        $this->match($document);
        return $this->store->put((int) $actor->getId(), $document);
    }

    /** Resolves a stored preview of this user to its document and website route match. */
    public function open(User $actor, string $token): array
    {
        $document = $this->store->get((int) $actor->getId(), $token)
            ?? throw new ApiException(404, 'preview_expired', 'Diese Vorschau ist abgelaufen oder gehört zu einer anderen Sitzung. Bitte im Editor erneut „Vorschau“ wählen.');
        return [$document, $this->match($document)];
    }

    /** Shared failure for content that has no page on the connected website. */
    public static function unavailable(): ApiException
    {
        return new ApiException(404, 'preview_unavailable', 'Für diesen Inhalt gibt es keine Seite auf der angebundenen Website. Die Vorschau braucht eine Website-Seite mit Adresse in der gewählten Sprache.');
    }

    private function match(PreviewDocument $document): array
    {
        return $this->website->match($document->pageKey, $document->locale, $document->post) ?? throw self::unavailable();
    }
}
