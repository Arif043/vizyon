<?php

declare(strict_types=1);

namespace Vizyon\Feature\ApiAccess\Middleware;

use Psr\Http\Message\{ResponseFactoryInterface, ResponseInterface, ServerRequestInterface};
use Psr\Http\Server\{MiddlewareInterface, RequestHandlerInterface};
use Vizyon\Feature\Auth\Service\RequestIdentity;
use Vizyon\Shared\Http\JsonResponder;

/** Keeps external integrations independent of browser sessions, including missing-token errors. */
final readonly class RequireBearerToken implements MiddlewareInterface
{
    /** Receives already verified request identity and safe response construction. */
    public function __construct(private RequestIdentity $identity, private JsonResponder $json, private ResponseFactoryInterface $responses) {}

    /** Never falls back to cookies or opens a session. */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if ($this->identity->bearer()) return $handler->handle($request);
        return $this->json->respond($this->responses->createResponse(), ['error' => ['code' => 'api_token_required',
            'message' => 'Bitte einen API-Token als Bearer-Token senden.']], 401)
            ->withHeader('WWW-Authenticate', 'Bearer realm="Vizyon"')->withHeader('Cache-Control', 'no-store');
    }
}
