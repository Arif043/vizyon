<?php

declare(strict_types=1);

use Slim\App;
use Slim\Handlers\ErrorHandler;
use Vizyon\Feature\Website\Controller\WebsiteErrorHandler;
use Vizyon\Shared\Http\ApiExceptionMiddleware;
use Vizyon\Shared\View\PhpRenderer;

return static function (App $app): void {
    $settings = $app->getContainer()->get('settings');
    $app->addBodyParsingMiddleware();
    $app->add(\Vizyon\Feature\ApiAccess\Middleware\BearerAuthentication::class);
    $app->addRoutingMiddleware();
    $errors = $app->addErrorMiddleware($settings['debug'], true, true);
    $handler = $errors->getDefaultErrorHandler();
    if ($handler instanceof ErrorHandler) {
        $handler->forceContentType('application/json');
        $errors->setDefaultErrorHandler(new WebsiteErrorHandler($handler, $app->getResponseFactory(),
            $app->getContainer()->get(ApiExceptionMiddleware::class),
            new PhpRenderer(dirname(__DIR__) . '/templates'), $settings['base_path'], $settings['assets_path']));
    }
    // Added last so it wraps everything, including error responses.
    $app->add(\Vizyon\Shared\Http\SecurityHeadersMiddleware::class);
};
