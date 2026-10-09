<?php

declare(strict_types=1);

namespace Vizyon\Feature\Auth\Middleware;

use Vizyon\Feature\Auth\Service\SessionStore;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Opens sessions only for authentication and administration routes. */
final class SessionMiddleware implements MiddlewareInterface
{
    /** Receives the configured session store. */
    public function __construct(private SessionStore $session)
    {
    }

    /** Persists sessions and prevents caching of authenticated responses. */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $this->session->start();
        try {
            return $handler->handle($request)->withHeader('Cache-Control', 'no-store');
        } finally {
            $this->session->close();
        }
    }
}
