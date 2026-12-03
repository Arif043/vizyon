<?php

declare(strict_types=1);

namespace Vizyon\Feature\Blog\Controller;

use Psr\Http\Message\{ResponseInterface as Response, ServerRequestInterface as Request};
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\Blog\Service\{BlogService, PostScope};
use Vizyon\Shared\Http\{ApiException, JsonResponder};

/** Maps authenticated HTTP requests to blog use cases without persistence logic. */
final class BlogController
{
    /** Receives identity, application logic and JSON response rendering. */
    public function __construct(private AuthService $auth, private BlogService $blog, private JsonResponder $json, private PostScope $scope) {}
    /** Discovers blogs usable by the current account. */
    public function catalog(Request $request, Response $response): Response
    {
        return $this->json->respond($response, ['data' => $this->blog->catalog($this->auth->requireUser(),
            PostScope::locale($request->getQueryParams()['locale'] ?? null))]);
    }
    /** Reads a bounded page of post summaries. */
    public function overview(Request $request, Response $response, array $args): Response
    {
        $actor = $this->auth->requireUser();
        $query = $request->getQueryParams();
        $offset = $query['offset'] ?? '0';
        if (!is_string($offset) || !preg_match('/\A\d{1,7}\z/', $offset)) throw new ApiException(422, 'invalid_offset', 'Ungültige Seitennummer.');
        $scope = $this->target($request, null);
        return $this->json->respond($response, ['data' => $this->blog->overview($actor, $scope['pageKey'], $scope['locale'], (int) $offset, $this->search($request))]);
    }
    /** Reads only the selected scoped post. */
    public function detail(Request $request, Response $response, array $args): Response
    {
        $actor = $this->auth->requireUser();
        $scope = $this->target($request, $args['id']);
        return $this->json->respond($response, ['data' => $this->blog->detail($actor, $scope['pageKey'], $scope['locale'], $args['id'])]);
    }
    /** Creates or updates directly visible posts. */
    public function save(Request $request, Response $response, array $args): Response
    {
        $actor = $this->auth->requireUser();
        $id = $args['id'] ?? null;
        $scope = $this->target($request, $id);
        return $this->json->respond($response, ['data' => $this->blog->save($actor, $scope['pageKey'],
            $scope['locale'], $id, $this->body($request), false, $request->getUploadedFiles())], $id === null ? 201 : 200);
    }
    /** Supports the CMS's existing POST-based delete convention. */
    public function delete(Request $request, Response $response, array $args): Response
    {
        $actor = $this->auth->requireUser();
        $scope = $this->target($request, $args['id']);
        return $this->json->respond($response, ['data' => $this->blog->save($actor, $scope['pageKey'],
            $scope['locale'], $args['id'], $this->body($request), true, $request->getUploadedFiles())]);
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
        $actor = $this->auth->requireUser();
        $scope = $this->target($request, $args['id']);
        return $this->json->respond($response, ['data' => $this->blog->publication($actor, $scope['pageKey'],
            $scope['locale'], $args['id'], $this->body($request), $args['action'] === 'publish')]);
    }
    private function target(Request $request, ?string $id): array
    {
        $query = $request->getQueryParams();
        if ($id !== null) return $this->scope->resolve($id, $query);
        return ['pageKey' => PostScope::pageKey($query['pageKey'] ?? null), 'locale' => PostScope::locale($query['locale'] ?? null)];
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
