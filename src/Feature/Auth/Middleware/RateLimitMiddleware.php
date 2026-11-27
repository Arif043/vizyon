<?php

declare(strict_types=1);

namespace Vizyon\Feature\Auth\Middleware;

use Vizyon\Feature\Auth\Model\Username;
use Vizyon\Feature\Auth\Service\LoginRateLimiter;
use Vizyon\Shared\Http\{ApiException, ClientAddress};
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Limits setup/login attempts per client address and per targeted account. */
final class RateLimitMiddleware implements MiddlewareInterface
{
    /** Receives the shared attempt budget and the proxy-aware address resolver. */
    public function __construct(private LoginRateLimiter $limiter, private ClientAddress $addresses)
    {
    }

    /** Consumes both budgets before credential verification. */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $this->limiter->consume(ClientAddress::normalize($this->addresses->resolve($request)));
        $username = $this->username($request->getParsedBody());
        if ($username !== null) $this->limiter->consumeAccount($username);

        return $handler->handle($request);
    }

    /** Only well-formed usernames get a counter; malformed input is rejected by the controller anyway. */
    private function username(mixed $body): ?string
    {
        try { return Username::fromInput($body)->value; } catch (ApiException) { return null; }
    }
}
