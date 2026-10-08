<?php

declare(strict_types=1);

use App\Feature\Auth\Middleware\SessionMiddleware;
use App\Feature\Dashboard\Controller\DashboardController;
use App\Feature\Dashboard\Controller\DashboardPageController;
use App\Shared\Http\ApiExceptionMiddleware;
use Slim\App;

return static function (App $app): void {
    $app->get('/', [DashboardPageController::class, 'index'])->setName('home');
    $app->get('/api/v1/dashboard', [DashboardController::class, 'overview'])
        ->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);
};
