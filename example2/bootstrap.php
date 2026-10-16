<?php

declare(strict_types=1);

use Slim\Psr7\Response;
use Vizyon\Core\ApplicationFactory;

require_once __DIR__ . '/vendor/autoload.php';
(require __DIR__ . '/config/environment.php')(__DIR__);
$app = ApplicationFactory::create(__DIR__);
// This checkout demo is deliberately not a public production deployment.
$app->add(function ($request, $handler) {
    $address = $request->getServerParams()['REMOTE_ADDR'] ?? '';
    $response = in_array($address, ['127.0.0.1', '::1'], true) ? $handler->handle($request) : new Response(403);
    return $response->withHeader('X-Robots-Tag', 'noindex, nofollow')->withHeader('Cache-Control', 'no-store');
});
return $app;
