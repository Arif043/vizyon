<?php

declare(strict_types=1);

use Vizyon\Core\ApplicationFactory;
use Slim\Psr7\Response;

require_once __DIR__ . '/vendor/autoload.php';
if (PHP_SAPI === 'cli-server') {
    (require __DIR__ . '/config/development.php')(__DIR__, (int) ($_SERVER['SERVER_PORT'] ?? 8889));
}
$app = ApplicationFactory::create(__DIR__);
(require __DIR__ . '/config/dependencies.php')($app->getContainer());

// Draft preview is deliberately local-only, including when accidentally deployed.
$app->add(function ($request, $handler) {
    $address = $request->getServerParams()['REMOTE_ADDR'] ?? '';
    if (!in_array($address, ['127.0.0.1', '::1'], true)) {
        $response = new Response(403);
        $response->getBody()->write('Diese Entwurfsvorschau ist nur lokal erreichbar.');
    } else {
        $response = $handler->handle($request);
    }
    return $response->withHeader('X-Robots-Tag', 'noindex, nofollow')->withHeader('Cache-Control', 'no-store');
});
return $app;
