<?php

declare(strict_types=1);

namespace Vizyon\Feature\System\Controller;

use Vizyon\Shared\Http\JsonResponder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/** Reports that the HTTP application is running, without checking a database. */
final class StatusController
{
    /** Receives the shared response encoder from the DI container. */
    public function __construct(private readonly JsonResponder $jsonResponder)
    {
    }

    /** Returns the application's liveness status. */
    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return $this->jsonResponder->respond($response, [
            'data' => ['application' => 'Vizyon CMS', 'status' => 'ok'],
        ]);
    }
}
