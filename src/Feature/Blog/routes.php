<?php

declare(strict_types=1);

use Slim\App;
use Slim\Routing\RouteCollectorProxy;
use Vizyon\Feature\Auth\Middleware\{CsrfMiddleware, SessionMiddleware};
use Vizyon\Feature\Blog\Controller\BlogController;
use Vizyon\Shared\Http\ApiExceptionMiddleware;

return static function (App $app): void {
    (require __DIR__ . '/comments.routes.php')($app);
    $app->group('/api/v1/admin/content/{key:[a-z][a-z0-9_]{0,79}}/blog', function (RouteCollectorProxy $routes): void {
        $routes->get('', [BlogController::class, 'overview']);
        $routes->get('/{id:[a-f0-9]{32}}', [BlogController::class, 'detail']);
        $routes->post('', [BlogController::class, 'save'])->add(CsrfMiddleware::class);
        $routes->post('/{id:[a-f0-9]{32}}', [BlogController::class, 'save'])->add(CsrfMiddleware::class);
        $routes->post('/{id:[a-f0-9]{32}}/delete', [BlogController::class, 'delete'])->add(CsrfMiddleware::class);
        $routes->post('/{id:[a-f0-9]{32}}/{action:publish|unpublish}', [BlogController::class, 'publication'])->add(CsrfMiddleware::class);
        $routes->delete('/{id:[a-f0-9]{32}}', [BlogController::class, 'save'])->add(CsrfMiddleware::class);
    })->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);
};
