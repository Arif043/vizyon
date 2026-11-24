<?php

declare(strict_types=1);

use Vizyon\Feature\Auth\Middleware\{CsrfMiddleware, SessionMiddleware};
use Vizyon\Feature\Preview\Controller\PreviewController;
use Vizyon\Shared\Http\ApiExceptionMiddleware;
use Slim\App;

return static function (App $app): void {
    $app->post('/api/v1/admin/preview', [PreviewController::class, 'create'])->add(CsrfMiddleware::class)->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);
    $app->get('/admin/preview/{token:[a-f0-9]{32}}', [PreviewController::class, 'show'])->add(SessionMiddleware::class);
};
