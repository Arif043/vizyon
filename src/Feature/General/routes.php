<?php

declare(strict_types=1);

use App\Feature\Auth\Middleware\{CsrfMiddleware, RequireAdminMiddleware, SessionMiddleware};
use App\Feature\General\Controller\GeneralController;
use App\Shared\Http\ApiExceptionMiddleware;
use Slim\App;

return static function (App $app): void {
    $app->get('/api/v1/general', [GeneralController::class, 'get'])->add(ApiExceptionMiddleware::class);
    $app->post('/api/v1/admin/general', [GeneralController::class, 'save'])
        ->add(RequireAdminMiddleware::class)->add(CsrfMiddleware::class)->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);
    $app->post('/api/v1/admin/general/seo', [GeneralController::class, 'saveSeo'])
        ->add(RequireAdminMiddleware::class)->add(CsrfMiddleware::class)->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);
};
