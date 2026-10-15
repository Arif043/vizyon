<?php

declare(strict_types=1);

use Slim\App;
use Vizyon\Feature\Auth\Middleware\{RequireAdminMiddleware, SessionMiddleware};
use Vizyon\Feature\Statistics\Controller\StatisticsController;
use Vizyon\Shared\Http\ApiExceptionMiddleware;

return static function (App $app): void {
    $app->post('/api/v1/statistics/collect', [StatisticsController::class, 'collect'])->add(ApiExceptionMiddleware::class);
    $app->get('/api/v1/admin/statistics', [StatisticsController::class, 'report'])->add(RequireAdminMiddleware::class)->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);
};
