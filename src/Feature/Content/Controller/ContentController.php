<?php

declare(strict_types=1);

namespace Vizyon\Feature\Content\Controller;

use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\Content\Service\ContentService;
use Vizyon\Shared\Http\{ApiException, JsonResponder};
use Psr\Http\Message\{ResponseInterface as Response, ServerRequestInterface as Request};

/** Exposes authenticated page metadata without business logic in HTTP actions. */
final class ContentController
{
    /** Receives identity, application service and response rendering. */
    public function __construct(private AuthService $auth, private ContentService $content, private JsonResponder $json) {}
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
    /** Saves validated metadata as a draft, with CSRF enforced by route middleware. */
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
