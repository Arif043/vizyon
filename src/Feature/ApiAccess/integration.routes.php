<?php

declare(strict_types=1);

use Slim\{App, Routing\RouteCollectorProxy};
use Vizyon\Feature\ApiAccess\Controller\IntegrationBlogController;
use Vizyon\Feature\ApiAccess\Middleware\RequireBearerToken;
use Vizyon\Shared\Http\ApiExceptionMiddleware;

return static function (App $app): void {
    $app->group('/api/v1/integration', function (RouteCollectorProxy $routes): void {
        $routes->get('/blogs', [IntegrationBlogController::class, 'blogs']);
        $routes->get('/posts', [IntegrationBlogController::class, 'listing']);
        $routes->post('/posts', [IntegrationBlogController::class, 'create']);
        $routes->get('/posts/{id:[a-f0-9]{32}}', [IntegrationBlogController::class, 'read']);
        $routes->post('/posts/{id:[a-f0-9]{32}}/publish', [IntegrationBlogController::class, 'publish']);
        $routes->get('/posts/{id:[a-f0-9]{32}}/comments', [IntegrationBlogController::class, 'comments']);
        $routes->post('/posts/{id:[a-f0-9]{32}}/comments', [IntegrationBlogController::class, 'comment']);
    })->add(RequireBearerToken::class)->add(ApiExceptionMiddleware::class);
};
