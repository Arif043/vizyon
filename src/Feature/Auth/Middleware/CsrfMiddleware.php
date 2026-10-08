<?php

declare(strict_types=1);

namespace App\Feature\Auth\Middleware;

use App\Feature\Auth\Service\AuthService;
use App\Shared\Http\ApiException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Protects all cookie-authenticated mutations, including login and setup. */
final class CsrfMiddleware implements MiddlewareInterface
{
    /** Receives session-bound token generation. */
    public function __construct(private AuthService $auth)
    {
    }

    /** Checks a request header instead of accepting tokens in query strings. */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (!in_array($request->getMethod(), ['GET', 'HEAD', 'OPTIONS'], true)
            && !hash_equals($this->auth->csrfToken(), $request->getHeaderLine('X-CSRF-Token'))) {
            throw new ApiException(403, 'invalid_csrf_token', 'Ungültiges Sicherheitstoken. Bitte neu laden.');
        }

        return $handler->handle($request);
    }
}
