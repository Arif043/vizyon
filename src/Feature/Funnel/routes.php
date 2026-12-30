<?php

declare(strict_types=1);

use Slim\App;
use Slim\Routing\RouteCollectorProxy;
use Vizyon\Feature\Auth\Middleware\{CsrfMiddleware, SessionMiddleware};
use Vizyon\Feature\Funnel\Controller\FunnelAdminController as Admin;
use Vizyon\Shared\Http\ApiExceptionMiddleware;

return static function (App $app): void {
    $app->group('/api/v1/admin/funnels', function (RouteCollectorProxy $routes): void {
        $routes->get('', [Admin::class, 'overview']);
        $routes->post('/{id:[a-f0-9]{32}}', [Admin::class, 'save'])->add(CsrfMiddleware::class);
    })->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);
};
