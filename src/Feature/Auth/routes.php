<?php

declare(strict_types=1);

use App\Feature\Auth\Controller\AuthController;
use App\Feature\Auth\Controller\AuthPageController;
use App\Feature\Auth\Controller\UserController;
use App\Feature\Auth\Middleware\CsrfMiddleware;
use App\Feature\Auth\Middleware\RateLimitMiddleware;
use App\Feature\Auth\Middleware\RequireAdminMiddleware;
use App\Feature\Auth\Middleware\SessionMiddleware;
use App\Shared\Http\ApiExceptionMiddleware;
use Slim\App;
use Slim\Routing\RouteCollectorProxy;

return static function (App $app): void {
    $app->get('/login', [AuthPageController::class, 'login'])->setName('login');
    $app->get('/register', [AuthPageController::class, 'register'])->setName('register');
    $app->group('/api/v1/auth', function (RouteCollectorProxy $group): void {
        $group->get('/session', [AuthController::class, 'session']);
        $group->post('/setup', [AuthController::class, 'setup'])->add(RateLimitMiddleware::class);
        $group->post('/login', [AuthController::class, 'login'])->add(RateLimitMiddleware::class);
        $group->post('/logout', [AuthController::class, 'logout']);
    })->add(CsrfMiddleware::class)->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);

    $app->group('/api/v1/admin', function (RouteCollectorProxy $group): void {
        $group->get('/users', [UserController::class, 'index']);
        $group->post('/users', [UserController::class, 'create']);
        $group->post('/users/{id:[0-9]+}/group', [UserController::class, 'assign']);
        $group->post('/users/{id:[0-9]+}', [UserController::class, 'update']);
        $group->post('/users/{id:[0-9]+}/delete', [UserController::class, 'delete']);
    })->add(RequireAdminMiddleware::class)->add(CsrfMiddleware::class)
        ->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);
};
