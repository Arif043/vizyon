<?php

declare(strict_types=1);

namespace Vizyon\Feature\Popup\Controller;

use Psr\Http\Message\{ResponseInterface as Response, ServerRequestInterface as Request};
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\Popup\Service\{CampaignService, PublishedPopups};
use Vizyon\Shared\Http\{ApiException, JsonResponder};

/** Maps HTTP input to campaign use cases; no persistence or publication logic lives here. */
final class CampaignController
{
    /** Receives identity, campaign operations and safe JSON presentation. */
    public function __construct(private AuthService $auth, private CampaignService $campaigns, private PublishedPopups $published, private JsonResponder $json) {}
    /** Lists localized management data. */
    public function overview(Request $request, Response $response): Response
    {
        return $this->json->respond($response, ['data' => $this->campaigns->overview($this->auth->requireUser(), $this->locale($request))]);
    }
    /** Reads a single locale-isolated draft. */
    public function detail(Request $request, Response $response, array $args): Response
    {
        return $this->json->respond($response, ['data' => $this->campaigns->detail($this->auth->requireUser(), $this->locale($request), $args['id'])]);
    }
    /** Accepts JSON or one multipart payload with atomically staged media. */
    public function save(Request $request, Response $response, array $args): Response
    {
        return $this->json->respond($response, ['data' => $this->campaigns->save($this->auth->requireUser(), $this->locale($request), $args['id'] ?? null, $this->body($request), $request->getUploadedFiles())]);
    }
    /** Changes only saved campaigns, never accepts unsaved files in a publication action. */
    public function transition(Request $request, Response $response, array $args): Response
    {
        if ($request->getUploadedFiles()) throw new ApiException(422, 'invalid_campaign', 'Bitte Dateien über das Kampagnenformular speichern.');
        return $this->json->respond($response, ['data' => $this->campaigns->transition($this->auth->requireUser(), $this->locale($request), $args['id'], $this->body($request), $args['action'])]);
    }
    /** Public delivery is uncached and contains no session, draft or internal campaign metadata. */
    public function delivery(Request $request, Response $response): Response
    {
        $key = $request->getQueryParams()['pageKey'] ?? '';
        if (!is_string($key) || !preg_match('/\A[a-z][a-z0-9_]{0,79}\z/', $key)) throw new ApiException(422, 'invalid_page', 'Bitte eine gültige Seite angeben.');
        $locale = $this->locale($request);
        if ($locale === null) throw new ApiException(422, 'invalid_locale', 'Bitte eine Inhaltssprache angeben.');
        return $this->json->respond($response, ['data' => ['popup' => $this->published->forPage($key, $locale), 'serverTime' => time()]]);
    }
    private function body(Request $request): mixed
    {
        $body = $request->getParsedBody();
        if (!is_array($body) || !isset($body['payload'])) return $body;
        if (count($body) !== 1 || !is_string($body['payload']) || strlen($body['payload']) > 1048576) throw new ApiException(422, 'invalid_campaign', 'Maximal 1 MiB Kampagnendaten erlaubt.');
        try { return json_decode($body['payload'], true, 64, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new ApiException(422, 'invalid_campaign', 'Die Kampagnendaten konnten nicht gelesen werden.'); }
    }
    private function locale(Request $request): ?string
    {
        $locale = $request->getQueryParams()['locale'] ?? null;
        if ($locale !== null && (!is_string($locale) || strlen($locale) > 12)) throw new ApiException(422, 'invalid_locale', 'Bitte eine gültige Inhaltssprache auswählen.');
        return $locale;
    }
}
