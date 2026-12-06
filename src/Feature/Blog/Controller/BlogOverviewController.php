<?php

declare(strict_types=1);

namespace Vizyon\Feature\Blog\Controller;

use Psr\Http\Message\{ResponseInterface as Response, ServerRequestInterface as Request};
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\Blog\Service\{BlogOverview, PostScope};
use Vizyon\Shared\Http\JsonResponder;

/** Serves the dashboard's collected view of all blogs the account may open. */
final class BlogOverviewController
{
    /** Receives identity, the overview use case and JSON rendering. */
    public function __construct(private AuthService $auth, private BlogOverview $overview, private JsonResponder $json) {}

    /** Returns counts per blog and the latest changed posts for one content language. */
    public function summary(Request $request, Response $response): Response
    {
        $locale = PostScope::locale($request->getQueryParams()['locale'] ?? null);
        return $this->json->respond($response, ['data' => $this->overview->summary($this->auth->requireUser(), $locale)]);
    }
}
