<?php

declare(strict_types=1);

use Slim\App;
use Slim\Routing\RouteCollectorProxy;
use Vizyon\Feature\Auth\Middleware\{CsrfMiddleware, SessionMiddleware};
use Vizyon\Feature\Blog\Controller\CommentController;
use Vizyon\Shared\Http\ApiExceptionMiddleware;

return static function (App $app): void {
    $scope = '/content/{key:[a-z][a-z0-9_]{0,79}}/blog/{id:[a-f0-9]{32}}/comments';
    // Reading comments is sessionless; a session starts only when a visitor is about to write one.
    $app->get('/api/v1' . $scope, [CommentController::class, 'listing'])->add(ApiExceptionMiddleware::class);
    $app->group('/api/v1' . $scope, function (RouteCollectorProxy $routes): void {
        $routes->get('/token', [CommentController::class, 'token']);
        $routes->post('', [CommentController::class, 'submit'])->add(CsrfMiddleware::class);
    })->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);
    $app->group('/api/v1/posts/{id:[a-f0-9]{32}}/comments', function (RouteCollectorProxy $routes): void {
        $routes->get('', [CommentController::class, 'overview']);
        $routes->post('', [CommentController::class, 'create'])->add(CsrfMiddleware::class);
        $routes->post('/settings', [CommentController::class, 'settings'])->add(CsrfMiddleware::class);
        $routes->post('/{commentId:[a-f0-9]{32}}/{action:approve|hide|delete}', [CommentController::class, 'moderate'])->add(CsrfMiddleware::class);
    })->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);
};
