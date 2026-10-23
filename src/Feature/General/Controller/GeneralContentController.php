<?php

declare(strict_types=1);

namespace Vizyon\Feature\General\Controller;

use Psr\Http\Message\{ResponseInterface as Response, ServerRequestInterface as Request};
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\General\Service\GeneralContentService;
use Vizyon\Shared\Http\{ApiException, JsonResponder};

/** Maps custom general content requests to the reusable element interpreter. */
final class GeneralContentController
{
    /** Receives persistence-independent HTTP collaborators. */
    public function __construct(private GeneralContentService $content, private AuthService $auth, private JsonResponder $json) {}
    /** Returns editor definitions and locale-specific persisted values. */
    public function read(Request $request, Response $response): Response
    {
        return $this->json->respond($response, ['data' => $this->content->read($this->locale($request), $this->auth->requireUser())]);
    }
    /** Accepts bounded multipart metadata; optimization and transactions stay in the service. */
    public function save(Request $request, Response $response): Response
    {
        $actor = $this->auth->requireUser(); $body = $request->getParsedBody();
        if (is_array($body) && isset($body['payload'])) {
            if (!is_string($body['payload']) || strlen($body['payload']) > 8388608 || count($body) !== 1) throw new ApiException(422, 'invalid_general_content', 'Ungültige allgemeine Inhalte; maximal 8 MiB erlaubt.');
            try { $body = json_decode($body['payload'], true, 64, JSON_THROW_ON_ERROR); }
            catch (\JsonException) { throw new ApiException(422, 'invalid_general_content', 'Die Inhalte konnten nicht gelesen werden.'); }
        }
        return $this->json->respond($response, ['data' => $this->content->save($actor, $this->locale($request), $body, $request->getUploadedFiles())]);
    }
    private function locale(Request $request): ?string
    {
        $locale = $request->getQueryParams()['locale'] ?? null;
        if ($locale !== null && (!is_string($locale) || strlen($locale) > 12)) throw new ApiException(422, 'invalid_locale', 'Bitte eine gültige Inhaltssprache auswählen.');
        return $locale;
    }
}
