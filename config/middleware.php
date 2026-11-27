<?php

declare(strict_types=1);

use Slim\App;
use Slim\Handlers\ErrorHandler;

return static function (App $app): void {
    $settings = $app->getContainer()->get('settings');
    $app->addBodyParsingMiddleware();
    $app->add(\Vizyon\Feature\ApiAccess\Middleware\BearerAuthentication::class);
    $app->addRoutingMiddleware();
    $errors = $app->addErrorMiddleware($settings['debug'], true, true);
    $handler = $errors->getDefaultErrorHandler();
    if ($handler instanceof ErrorHandler) $handler->forceContentType('application/json');
    // Added last so it wraps everything, including error responses.
    $app->add(\Vizyon\Shared\Http\SecurityHeadersMiddleware::class);
};
