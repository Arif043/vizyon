<?php

declare(strict_types=1);

namespace Vizyon\Feature\ApiAccess\Controller;

use Psr\Http\Message\{ResponseInterface as Response, ServerRequestInterface as Request};
use Vizyon\Feature\ApiAccess\Model\IntegrationInput;
use Vizyon\Feature\ApiAccess\Service\IntegrationBlogService;
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Shared\Http\{ApiException, ClientAddress, JsonResponder};

/** Exposes a token-only JSON contract without CMS editor implementation details. */
final readonly class IntegrationBlogController
{
    /** Receives verified identity, the adapter service and JSON responses. */
    public function __construct(private AuthService $auth, private IntegrationBlogService $blog, private JsonResponder $json,
        private ClientAddress $addresses) {}

    /** Lists usable blogs and their configured fields. */
    public function blogs(Request $request, Response $response): Response
    {
        return $this->json->respond($response, ['data' => $this->blog->blogs($this->auth->requireUser(),
            IntegrationInput::locale($request->getQueryParams()['locale'] ?? null))]);
    }

    /** Searches one blog with bounded pagination. */
    public function listing(Request $request, Response $response): Response
    {
        $query = $request->getQueryParams();
        return $this->json->respond($response, ['data' => $this->blog->listing($this->auth->requireUser(),
            IntegrationInput::pageKey($query['pageKey'] ?? null), IntegrationInput::locale($query['locale'] ?? null), IntegrationInput::listing($query))]);
    }

    /** Returns one post without requiring the caller to know its page or locale. */
    public function read(Request $request, Response $response, array $args): Response
    {
        return $this->json->respond($response, ['data' => $this->blog->read($this->auth->requireUser(), $args['id'])]);
    }

    /** Creates a draft from plain text or Quill content and optional custom elements. */
    public function create(Request $request, Response $response): Response
    {
        $this->noFiles($request);
        return $this->json->respond($response, ['data' => $this->blog->create($this->auth->requireUser(),
            IntegrationInput::post($request->getParsedBody()))], 201);
    }

    /** Publishes the current saved draft without exposing internal config or version tokens. */
    public function publish(Request $request, Response $response, array $args): Response
    {
        $this->noFiles($request);
        IntegrationInput::publication($request->getParsedBody());
        return $this->json->respond($response, ['data' => $this->blog->publish($this->auth->requireUser(), $args['id'])]);
    }

    /** Returns comment moderation data with optional status filtering. */
    public function comments(Request $request, Response $response, array $args): Response
    {
        $query = $request->getQueryParams();
        return $this->json->respond($response, ['data' => $this->blog->comments($this->auth->requireUser(), $args['id'],
            IntegrationInput::listing($query)['offset'], IntegrationInput::status($query['status'] ?? null))]);
    }

    /** Applies the post's current comment policy without implicit administrative approval. */
    public function comment(Request $request, Response $response, array $args): Response
    {
        $this->noFiles($request);
        return $this->json->respond($response, ['data' => $this->blog->comment($this->auth->requireUser(), $args['id'],
            $request->getParsedBody(), $this->addresses->resolve($request))]);
    }

    private function noFiles(Request $request): void
    {
        if ($request->getUploadedFiles()) throw new ApiException(422, 'integration_files_unsupported', 'Bitte JSON senden; Medienuploads bleiben Teil der Verwaltungs-API.');
    }
}
