<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Middleware;

use Psr\Http\Message\{ResponseInterface, ServerRequestInterface};
use Psr\Http\Server\{MiddlewareInterface, RequestHandlerInterface};

/** Visitor answers, errors included, are never cached and never leak the cancel token as referrer. */
final class VisitorHeaders implements MiddlewareInterface
{
    /** Adds the headers without starting a session. */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        return $handler->handle($request)->withHeader('Cache-Control', 'no-store')->withHeader('Referrer-Policy', 'no-referrer');
    }
}
