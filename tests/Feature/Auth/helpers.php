<?php

declare(strict_types=1);

use Slim\App;
use Slim\Psr7\Factory\ServerRequestFactory;

require_once __DIR__ . '/isolate-pepper.php';

/** Makes assertions independent of the zend.assertions setting. */
function authCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** Sends a JSON HTTP request through the real Slim middleware stack. */
function authRequest(App $app, string $method, string $path, array $data = [], array $headers = []): array
{
    $request = (new ServerRequestFactory())->createServerRequest($method, $app->getBasePath() . $path)
        ->withHeader('Content-Type', 'application/json');
    $request->getBody()->write(json_encode($data, JSON_THROW_ON_ERROR));
    foreach ($headers as $name => $value) {
        $request = $request->withHeader($name, $value);
    }
    $response = $app->handle($request);
    authCheck($response->getHeaderLine('Cache-Control') === 'no-store', 'Auth responses must not be cached.');

    return [$response->getStatusCode(), json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR)];
}
