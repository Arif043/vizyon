<?php

declare(strict_types=1);

use Vizyon\Feature\Auth\Middleware\SessionMiddleware;
use Vizyon\Feature\Dashboard\Controller\DashboardController;
use Vizyon\Feature\Dashboard\Controller\DashboardPageController;
use Vizyon\Shared\Http\ApiExceptionMiddleware;
use Slim\App;

return static function (App $app): void {
    $app->get('/admin', [DashboardPageController::class, 'index'])->setName('home');
    $app->redirect('/admin/', $app->getBasePath() . '/admin', 301);
    $app->get('/api/v1/dashboard', [DashboardController::class, 'overview'])
        ->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);
};
