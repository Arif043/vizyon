<?php

declare(strict_types=1);

namespace Vizyon\Feature\Auth\Middleware;

use Psr\Http\Message\{ResponseInterface, ServerRequestInterface};
use Psr\Http\Server\{MiddlewareInterface, RequestHandlerInterface};
use Vizyon\Feature\Auth\Service\{AuthService, LoginRateLimiter};

/** Bounds password verification attempts per authenticated account, independently of login IPs. */
final readonly class PasswordRateLimitMiddleware implements MiddlewareInterface
{
    /** Reuses private, atomic rate-limit storage with a separate key namespace. */
    public function __construct(private AuthService $auth, private LoginRateLimiter $limiter) {}

    /** Requires authentication before consuming the password-change budget. */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $user = $this->auth->requireUser();
        $this->limiter->consume('password:' . $user->getId());
        return $handler->handle($request);
    }
}
