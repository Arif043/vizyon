<?php

declare(strict_types=1);

namespace Vizyon\Feature\Popup\Middleware;

use Psr\Http\Message\{ResponseInterface, ServerRequestInterface};
use Psr\Http\Server\{MiddlewareInterface, RequestHandlerInterface};

/** Scheduled delivery must not be frozen by shared caches, including empty/error responses. */
final class DeliveryHeaders implements MiddlewareInterface
{
    /** Adds cache prevention without starting a visitor session. */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        return $handler->handle($request)->withHeader('Cache-Control', 'no-store')->withHeader('X-Content-Type-Options', 'nosniff');
    }
}
