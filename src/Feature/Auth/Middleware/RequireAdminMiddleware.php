<?php

declare(strict_types=1);

namespace Vizyon\Feature\Auth\Middleware;

use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Shared\Http\ApiException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Restricts administrative routes using fresh ORM identity data. */
final class RequireAdminMiddleware implements MiddlewareInterface
{
    /** Receives the shared authentication service. */
    public function __construct(private AuthService $auth)
    {
    }

    /** Requires an active administrator before invoking the controller. */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $user = $this->auth->requireUser();
        if (!$user->isAdmin()) {
            throw new ApiException(403, 'admin_required', 'Diese Aktion erfordert Administratorrechte.');
        }

        return $handler->handle($request->withAttribute('user', $user));
    }
}
