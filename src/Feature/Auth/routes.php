<?php

declare(strict_types=1);

use Vizyon\Feature\Auth\Controller\AuthController;
use Vizyon\Feature\Auth\Controller\AuthPageController;
use Vizyon\Feature\Auth\Controller\UserController;
use Vizyon\Feature\Auth\Controller\PasswordController;
use Vizyon\Feature\Auth\Middleware\PasswordRateLimitMiddleware;
use Vizyon\Feature\Auth\Middleware\CsrfMiddleware;
use Vizyon\Feature\Auth\Middleware\RateLimitMiddleware;
use Vizyon\Feature\Auth\Middleware\RequireAdminMiddleware;
use Vizyon\Feature\Auth\Middleware\SessionMiddleware;
use Vizyon\Shared\Http\ApiExceptionMiddleware;
use Slim\App;
use Slim\Routing\RouteCollectorProxy;

return static function (App $app): void {
    $app->get('/admin/login', [AuthPageController::class, 'login'])->setName('login');
    $app->get('/admin/register', [AuthPageController::class, 'register'])->setName('register');
    $basePath = $app->getBasePath();
    $app->redirect('/login', $basePath . '/admin/login', 301);
    $app->redirect('/register', $basePath . '/admin/register', 301);
    $app->group('/api/v1/auth', function (RouteCollectorProxy $group): void {
        $group->get('/session', [AuthController::class, 'session']);
        $group->post('/setup', [AuthController::class, 'setup'])->add(RateLimitMiddleware::class);
        $group->post('/login', [AuthController::class, 'login'])->add(RateLimitMiddleware::class);
        $group->post('/logout', [AuthController::class, 'logout']);
    })->add(CsrfMiddleware::class)->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);

    $app->group('/api/v1/admin/account', function (RouteCollectorProxy $group): void {
        $group->post('/password', [PasswordController::class, 'own'])->add(PasswordRateLimitMiddleware::class);
    })->add(CsrfMiddleware::class)->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);

    $app->group('/api/v1/admin', function (RouteCollectorProxy $group): void {
        $group->get('/users', [UserController::class, 'index']);
        $group->post('/users', [UserController::class, 'create']);
        $group->post('/users/{id:[0-9]+}/group', [UserController::class, 'assign']);
        $group->post('/users/{id:[0-9]+}', [UserController::class, 'update']);
        $group->post('/users/{id:[0-9]+}/delete', [UserController::class, 'delete']);
        $group->post('/users/{id:[0-9]+}/password', [PasswordController::class, 'reset'])->add(PasswordRateLimitMiddleware::class);
    })->add(RequireAdminMiddleware::class)->add(CsrfMiddleware::class)
        ->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);
};
