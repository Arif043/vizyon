<?php

declare(strict_types=1);

use Vizyon\Feature\Auth\Middleware\{CsrfMiddleware, SessionMiddleware};
use Vizyon\Feature\Content\Controller\ContentController;
use Vizyon\Shared\Http\ApiExceptionMiddleware;
use Slim\App;

return static function (App $app): void {
    $app->post('/api/v1/admin/content/{key:[a-z][a-z0-9_]{0,79}}/{action:publish|unpublish}', [ContentController::class, 'publication'])->add(CsrfMiddleware::class)->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);
    $app->post('/api/v1/admin/content/{key:[a-z][a-z0-9_]{0,79}}/sections/{section:[a-z][a-z0-9_]{0,79}}', [ContentController::class, 'saveSection'])->add(CsrfMiddleware::class)->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);
    $app->get('/api/v1/admin/content', [ContentController::class, 'overview'])->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);
    $app->get('/api/v1/admin/content/{key:[a-z][a-z0-9_]{0,79}}', [ContentController::class, 'detail'])->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);
    $app->post('/api/v1/admin/content/{key:[a-z][a-z0-9_]{0,79}}', [ContentController::class, 'save'])->add(CsrfMiddleware::class)->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);
};
