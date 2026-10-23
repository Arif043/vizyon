<?php

declare(strict_types=1);

namespace Vizyon\Feature\Content\Controller;

use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\Content\Service\{ContentService, SectionService, PagePublication};
use Vizyon\Shared\Http\{ApiException, JsonResponder};
use Psr\Http\Message\{ResponseInterface as Response, ServerRequestInterface as Request};

/** Exposes authenticated page metadata without business logic in HTTP actions. */
final class ContentController
{
    /** Receives identity, application service and response rendering. */
    public function __construct(private AuthService $auth, private ContentService $content, private JsonResponder $json, private SectionService $sections, private PagePublication $publication) {}
    /** Publishes only a saved snapshot, with no additional content or uploaded files. */
    public function publication(Request $request, Response $response, array $arguments): Response
    {
        if ($request->getUploadedFiles()) throw new ApiException(422, 'invalid_page', 'Bitte Dateien über das zugehörige Inhaltsformular speichern.');
        return $this->json->respond($response, ['data' => $this->publication->change($this->auth->requireUser(), $arguments['key'],
            $this->locale($request), $request->getParsedBody(), $arguments['action'] === 'publish')]);
    }
    /** Accepts JSON metadata plus bounded multipart files; services own validation and transactions. */
    public function saveSection(Request $request, Response $response, array $arguments): Response
    {
        $actor = $this->auth->requireUser(); $body = $request->getParsedBody();
        if (is_array($body) && isset($body['payload'])) {
            if (!is_string($body['payload']) || strlen($body['payload']) > 8388608 || count($body) !== 1) throw new ApiException(422, 'invalid_section', 'Ungültige Abschnittsdaten; maximal 8 MiB erlaubt.');
            try { $body = json_decode($body['payload'], true, 64, JSON_THROW_ON_ERROR); }
            catch (\JsonException) { throw new ApiException(422, 'invalid_section', 'Die Abschnittsdaten konnten nicht gelesen werden.'); }
        }
        return $this->json->respond($response, ['data' => $this->sections->save($actor, $arguments['key'], $arguments['section'], $this->locale($request), $body, $request->getUploadedFiles())]);
    }
    /** Lists configured content for the selected editing language. */
    public function overview(Request $request, Response $response): Response
    {
        return $this->json->respond($response, ['data' => $this->content->overview($this->auth->requireUser(), $this->locale($request))]);
    }
    /** Loads one config-owned page. */
    public function detail(Request $request, Response $response, array $arguments): Response
    {
        return $this->json->respond($response, ['data' => $this->content->detail($this->auth->requireUser(), $arguments['key'], $this->locale($request))]);
    }
    /** Applies validated metadata directly, with CSRF enforced by route middleware. */
    public function save(Request $request, Response $response, array $arguments): Response
    {
        return $this->json->respond($response, ['data' => $this->content->save($this->auth->requireUser(), $arguments['key'], $this->locale($request), $request->getParsedBody())]);
    }
    private function locale(Request $request): ?string
    {
        $locale = $request->getQueryParams()['locale'] ?? null;
        if ($locale !== null && (!is_string($locale) || strlen($locale) > 12)) throw new ApiException(422, 'invalid_locale', 'Bitte eine gültige Inhaltssprache auswählen.');
        return $locale;
    }
}
