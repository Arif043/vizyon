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
        return $this->json->respond($response, ['data' => $this->blog->overview($this->auth->requireUser(), $args['key'], $this->locale($request), (int) $offset, $this->search($request))]);
    }
    /** Reads only the selected scoped post. */
    public function detail(Request $request, Response $response, array $args): Response
    {
        return $this->json->respond($response, ['data' => $this->blog->detail($this->auth->requireUser(), $args['key'], $this->locale($request), $args['id'])]);
    }
    /** Saves directly visible posts or deletes them, protected by CSRF. */
    public function save(Request $request, Response $response, array $args): Response
    {
        return $this->json->respond($response, ['data' => $this->blog->save($this->auth->requireUser(), $args['key'],
            $this->locale($request), $args['id'] ?? null, $this->body($request), $request->getMethod() === 'DELETE', $request->getUploadedFiles())]);
    }
    /** Supports the CMS's existing POST-based delete convention. */
    public function delete(Request $request, Response $response, array $args): Response
    {
        return $this->json->respond($response, ['data' => $this->blog->save($this->auth->requireUser(), $args['key'],
            $this->locale($request), $args['id'], $this->body($request), true, $request->getUploadedFiles())]);
    }
    private function body(Request $request): mixed
    {
        $body = $request->getParsedBody();
        if (!is_array($body) || !isset($body['payload'])) return $body;
        if (count($body) !== 1 || !is_string($body['payload']) || strlen($body['payload']) > 8388608) throw new ApiException(422, 'invalid_blog', 'Ungültige Beitragsdaten; maximal 8 MiB erlaubt.');
        try { return json_decode($body['payload'], true, 64, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new ApiException(422, 'invalid_blog', 'Die Beitragsdaten konnten nicht gelesen werden.'); }
    }
    /** Changes publication visibility without accepting unsaved editor data or uploads. */
    public function publication(Request $request, Response $response, array $args): Response
    {
        if ($request->getUploadedFiles()) throw new ApiException(422, 'invalid_blog', 'Bitte Dateien über das Beitragsformular speichern.');
        return $this->json->respond($response, ['data' => $this->blog->publication($this->auth->requireUser(), $args['key'],
            $this->locale($request), $args['id'], $this->body($request), $args['action'] === 'publish')]);
    }
    private function locale(Request $request): ?string
    {
        $locale = $request->getQueryParams()['locale'] ?? null;
        if ($locale !== null && (!is_string($locale) || strlen($locale) > 12)) throw new ApiException(422, 'invalid_locale', 'Bitte eine gültige Inhaltssprache auswählen.');
        return $locale;
    }

    private function search(Request $request): string
    {
        $query = $request->getQueryParams()['q'] ?? '';
        if (!is_string($query) || strlen($query) > 800 || !preg_match('/\A[^\p{C}]{0,200}\z/u', $query)) {
            throw new ApiException(422, 'invalid_blog_search', 'Bitte einen Suchtext mit maximal 200 Zeichen eingeben.', ['q' => 'Maximal 200 Zeichen ohne Steuerzeichen.']);
        }
        return trim($query);
    }
}
