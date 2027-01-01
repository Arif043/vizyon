<?php

declare(strict_types=1);

use Slim\App;
use Slim\Routing\RouteCollectorProxy;
use Vizyon\Feature\Auth\Middleware\{CsrfMiddleware, SessionMiddleware};
use Vizyon\Feature\Email\Controller\EmailAdminController as Admin;
use Vizyon\Shared\Http\ApiExceptionMiddleware;

return static function (App $app): void {
    $id = '{id:[a-f0-9]{32}}';
    $app->group('/api/v1/admin/emails', function (RouteCollectorProxy $routes) use ($id): void {
        $routes->get('', [Admin::class, 'overview']);
        $routes->get('/sending', [Admin::class, 'sending']);
        $routes->post('', [Admin::class, 'save'])->add(CsrfMiddleware::class);
        $routes->post('/preview', [Admin::class, 'preview'])->add(CsrfMiddleware::class);
        $routes->post('/sending/unblock', [Admin::class, 'unblock'])->add(CsrfMiddleware::class);
        $routes->post("/{$id}", [Admin::class, 'save'])->add(CsrfMiddleware::class);
        $routes->post("/{$id}/duplicate", [Admin::class, 'duplicate'])->add(CsrfMiddleware::class);
        $routes->post("/{$id}/delete", [Admin::class, 'delete'])->add(CsrfMiddleware::class);
    })->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);
};
