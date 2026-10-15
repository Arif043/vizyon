<?php

declare(strict_types=1);

namespace Vizyon\Feature\Blog\Controller;

use Psr\Http\Message\{ResponseInterface as Response, ServerRequestInterface as Request};
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\Blog\Service\BlogService;
use Vizyon\Shared\Http\{ApiException, JsonResponder};

/** Maps authenticated HTTP requests to blog use cases without persistence logic. */
final class BlogController
{
    /** Receives identity, application logic and JSON response rendering. */
    public function __construct(private AuthService $auth, private BlogService $blog, private JsonResponder $json) {}
    /** Reads a bounded page of post summaries. */
    public function overview(Request $request, Response $response, array $args): Response
    {
        $offset = $request->getQueryParams()['offset'] ?? '0';
        if (!is_string($offset) || !preg_match('/\A\d{1,7}\z/', $offset)) throw new ApiException(422, 'invalid_offset', 'Ungültige Seitennummer.');
        return $this->json->respond($response, ['data' => $this->blog->overview($this->auth->requireUser(), $args['key'], $this->locale($request), (int) $offset)]);
    }
    /** Reads only the selected scoped draft. */
    public function detail(Request $request, Response $response, array $args): Response
    {
        return $this->json->respond($response, ['data' => $this->blog->detail($this->auth->requireUser(), $args['key'], $this->locale($request), $args['id'])]);
    }
    /** Creates, updates or deletes a CSRF-protected draft. */
    public function save(Request $request, Response $response, array $args): Response
    {
        return $this->json->respond($response, ['data' => $this->blog->save($this->auth->requireUser(), $args['key'],
            $this->locale($request), $args['id'] ?? null, $request->getParsedBody(), $request->getMethod() === 'DELETE')]);
    }
    /** Supports the CMS's existing POST-based delete convention. */
    public function delete(Request $request, Response $response, array $args): Response
    {
        return $this->json->respond($response, ['data' => $this->blog->save($this->auth->requireUser(), $args['key'],
            $this->locale($request), $args['id'], $request->getParsedBody(), true)]);
    }
    private function locale(Request $request): ?string
    {
        $locale = $request->getQueryParams()['locale'] ?? null;
        if ($locale !== null && (!is_string($locale) || strlen($locale) > 12)) throw new ApiException(422, 'invalid_locale', 'Bitte eine gültige Inhaltssprache auswählen.');
        return $locale;
    }
}
