<?php

declare(strict_types=1);

namespace Vizyon\Shared\Http;

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Converts expected application failures to structured JSON errors. */
final class ApiExceptionMiddleware implements MiddlewareInterface
{
    /** Receives shared HTTP response dependencies. */
    public function __construct(private JsonResponder $json, private ResponseFactoryInterface $responses)
    {
    }

    /** Renders known failures while allowing unexpected errors to reach Slim. */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        try {
            return $handler->handle($request);
        } catch (ApiException $error) {
            return $this->respond($error);
        }
    }

    /** Builds the JSON error response for callers that also support HTML errors. */
    public function respond(ApiException $error): ResponseInterface
    {
        return $this->json->respond($this->responses->createResponse(), [
            'error' => ['code' => $error->errorCode, 'message' => $error->getMessage(),
                ...($error->fields ? ['fields' => $error->fields] : [])],
        ], $error->status);
    }
}
