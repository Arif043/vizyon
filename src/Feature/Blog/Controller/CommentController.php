<?php

declare(strict_types=1);

namespace Vizyon\Feature\Blog\Controller;

use Psr\Http\Message\{ResponseInterface as Response, ServerRequestInterface as Request};
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\Blog\Service\{CommentService, PostScope};
use Vizyon\Shared\Http\{ApiException, ClientAddress, JsonResponder};

/** Maps public and moderation endpoints to separate comment use cases. */
final class CommentController
{
    /** Receives session-bound CSRF, business rules and safe JSON rendering. */
    public function __construct(private AuthService $auth, private CommentService $comments, private JsonResponder $json,
        private ClientAddress $addresses, private PostScope $scope) {}
    /** Public reads never return pending text, retry IDs or moderation versions, and never start a session. */
    public function listing(Request $request, Response $response, array $args): Response
    {
        $data = $this->comments->publicList($args['key'], $this->locale($request), $args['id'], $this->offset($request));
        return $this->json->respond($response, ['data' => $data])->withHeader('Cache-Control', 'no-store');
    }
    /** Issues the session-bound CSRF token a visitor needs to submit; only for posts that are publicly readable. */
    public function token(Request $request, Response $response, array $args): Response
    {
        $this->comments->publicList($args['key'], $this->locale($request), $args['id'], 0);
        return $this->json->respond($response, ['data' => ['csrfToken' => $this->auth->csrfToken()]]);
    }
    /** Guests may submit plain text, not files or administrative identities. */
    public function submit(Request $request, Response $response, array $args): Response
    {
        return $this->json->respond($response, ['data' => $this->comments->submit($args['key'], $this->locale($request), $args['id'],
            $this->body($request), $this->addresses->resolve($request))]);
    }
    /** Accepts integrations under the same CMS identity and per-post submission policy. */
    public function create(Request $request, Response $response, array $args): Response
    {
        $actor = $this->auth->requireUser();
        $scope = $this->scope->resolve($args['id'], $request->getQueryParams());
        return $this->json->respond($response, ['data' => $this->comments->create($actor, $scope['pageKey'], $scope['locale'], $args['id'],
            $this->body($request), $this->addresses->resolve($request))]);
    }
    /** Lists retained comments for every CMS group, including moderators. */
    public function overview(Request $request, Response $response, array $args): Response
    {
        $actor = $this->auth->requireUser();
        $status = $request->getQueryParams()['status'] ?? null;
        if ($status !== null && !in_array($status, ['pending', 'approved', 'hidden'], true)) throw new ApiException(422, 'invalid_comment_status', 'Ungültiger Kommentarstatus.');
        $scope = $this->scope->resolve($args['id'], $request->getQueryParams());
        return $this->json->respond($response, ['data' => $this->comments->overview($actor, $scope['pageKey'],
            $scope['locale'], $args['id'], $this->offset($request), $status)]);
    }
    /** Applies one explicit CSRF-protected moderation action. */
    public function moderate(Request $request, Response $response, array $args): Response
    {
        $actor = $this->auth->requireUser();
        $scope = $this->scope->resolve($args['id'], $request->getQueryParams());
        return $this->json->respond($response, ['data' => $this->comments->moderate($actor, $scope['pageKey'],
            $scope['locale'], $args['id'], $args['commentId'], $args['action'], $this->body($request))]);
    }
    /** Saves the immediate, versioned comment policy separately from the post editor. */
    public function settings(Request $request, Response $response, array $args): Response
    {
        $actor = $this->auth->requireUser();
        $scope = $this->scope->resolve($args['id'], $request->getQueryParams());
        return $this->json->respond($response, ['data' => $this->comments->settings($actor, $scope['pageKey'],
            $scope['locale'], $args['id'], $this->body($request))]);
    }
    private function body(Request $request): mixed
    {
        if ($request->getUploadedFiles()) throw new ApiException(422, 'invalid_comment', 'Kommentare unterstützen keine Dateianhänge.');
        return $request->getParsedBody();
    }
    private function offset(Request $request): int
    {
        $value = $request->getQueryParams()['offset'] ?? '0';
        if (!is_string($value) || !preg_match('/\A\d{1,7}\z/', $value)) throw new ApiException(422, 'invalid_offset', 'Ungültige Seitennummer.');
        return (int) $value;
    }
    private function locale(Request $request): ?string
    {
        $value = $request->getQueryParams()['locale'] ?? null;
        if ($value !== null && (!is_string($value) || strlen($value) > 12)) throw new ApiException(422, 'invalid_locale', 'Ungültige Sprache.');
        return $value;
    }
}
