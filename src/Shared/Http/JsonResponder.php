<?php

declare(strict_types=1);

namespace Vizyon\Shared\Http;

use Psr\Http\Message\ResponseInterface;

/** Encodes HTTP response payloads consistently. */
final class JsonResponder
{
    /** Writes a JSON payload with the requested HTTP status. */
    public function respond(ResponseInterface $response, array $data, int $status = 200): ResponseInterface
    {
        $response->getBody()->write(json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        return $response->withStatus($status)->withHeader('Content-Type', 'application/json; charset=utf-8');
    }
}
