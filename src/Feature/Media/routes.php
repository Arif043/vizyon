<?php

declare(strict_types=1);

use Vizyon\Feature\Auth\Middleware\{CsrfMiddleware, RequireAdminMiddleware, SessionMiddleware};
use Vizyon\Feature\Media\Controller\MediaController;
use Vizyon\Shared\Http\ApiExceptionMiddleware;
use Slim\App;
use Slim\Routing\RouteCollectorProxy;

return static function (App $app): void {
    $app->get('/media/{id:[a-f0-9]{32}}/{variant:file|icon|icon16|icon48|apple|icon192|icon512|ico|manifest}', [MediaController::class, 'file'])->add(ApiExceptionMiddleware::class);
    $app->group('/api/v1/admin/media', function (RouteCollectorProxy $group): void {
        $group->post('', [MediaController::class, 'upload']);
        $group->get('/{id:[a-f0-9]{32}}', [MediaController::class, 'status']);
    })->add(RequireAdminMiddleware::class)->add(CsrfMiddleware::class)->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);
};
