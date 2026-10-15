<?php

declare(strict_types=1);

namespace Vizyon\Feature\ApiAccess\Controller;

use Psr\Http\Message\{ResponseInterface as Response, ServerRequestInterface as Request};
use Vizyon\Feature\ApiAccess\Service\TokenService;
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Shared\Http\JsonResponder;

/** Maps administrator requests to token lifecycle services without exposing stored hashes. */
final class TokenController
{
    /** Uses the same authenticated actor as all existing CMS controllers. */
    public function __construct(private TokenService $tokens, private AuthService $auth, private JsonResponder $json) {}
    /** Lists non-secret credential metadata for the chosen user. */
    public function index(Request $request, Response $response, array $args): Response
    {
        return $this->json->respond($response, ['data' => $this->tokens->listing($this->auth->requireUser(), (int) $args['id'])]);
    }
    /** Returns the generated plaintext only once, with non-cacheable headers. */
    public function create(Request $request, Response $response, array $args): Response
    {
        return $this->json->respond($response, ['data' => $this->tokens->create($this->auth->requireUser(), (int) $args['id'], $request->getParsedBody())], 201)
            ->withHeader('Cache-Control', 'no-store')->withHeader('Pragma', 'no-cache');
    }
    /** Revocation is idempotent and restricted to the token's account. */
    public function revoke(Request $request, Response $response, array $args): Response
    {
        return $this->json->respond($response, ['data' => $this->tokens->revoke($this->auth->requireUser(), (int) $args['id'], $args['token'])]);
    }
}
