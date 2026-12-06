<?php

declare(strict_types=1);

use Slim\App;
use Slim\Routing\RouteCollectorProxy;
use Vizyon\Feature\Auth\Middleware\{CsrfMiddleware, SessionMiddleware};
use Vizyon\Feature\Blog\Controller\{BlogController, BlogOverviewController};
use Vizyon\Shared\Http\ApiExceptionMiddleware;

return static function (App $app): void {
    (require __DIR__ . '/comments.routes.php')($app);
    $app->group('/api/v1', function (RouteCollectorProxy $routes): void {
        $post = '/posts/{id:[a-f0-9]{32}}';
        $routes->get('/blogs', [BlogController::class, 'catalog']);
        $routes->get('/blogs/overview', [BlogOverviewController::class, 'summary']);
        $routes->get('/posts', [BlogController::class, 'overview']);
        $routes->get($post, [BlogController::class, 'detail']);
        $routes->post('/posts', [BlogController::class, 'save']);
        $routes->post($post, [BlogController::class, 'save']);
        $routes->post($post . '/delete', [BlogController::class, 'delete']);
        $routes->post($post . '/{action:publish|unpublish}', [BlogController::class, 'publication']);
    })->add(CsrfMiddleware::class)->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);
};
