<?php

declare(strict_types=1);

namespace Vizyon\Feature\Dashboard\Controller;

use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\Dashboard\Service\DashboardService;
use Vizyon\Shared\Http\JsonResponder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/** Serves the CMS shell and its authenticated overview. */
final class DashboardController
{
    /** Receives presentation, identity and overview collaborators. */
    public function __construct(
        private AuthService $auth,
        private DashboardService $dashboard,
        private JsonResponder $json,
    ) {
    }

    /** Requires an active identity before returning any overview data. */
    public function overview(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return $this->json->respond($response, ['data' => $this->dashboard->overview($this->auth->requireUser())]);
    }
}
