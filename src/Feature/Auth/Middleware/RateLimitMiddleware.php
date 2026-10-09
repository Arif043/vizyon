<?php

declare(strict_types=1);

namespace Vizyon\Feature\Auth\Middleware;

use Vizyon\Feature\Auth\Service\LoginRateLimiter;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Limits setup/login attempts using the direct peer rather than untrusted headers. */
final class RateLimitMiddleware implements MiddlewareInterface
{
    /** Receives the shared attempt budget. */
    public function __construct(private LoginRateLimiter $limiter)
    {
    }

    /** Consumes an attempt before credential verification. */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $this->limiter->consume($request->getServerParams()['REMOTE_ADDR'] ?? 'unknown');

        return $handler->handle($request);
    }
}
