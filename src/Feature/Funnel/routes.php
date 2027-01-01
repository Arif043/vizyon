<?php

declare(strict_types=1);

use Slim\App;
use Slim\Routing\RouteCollectorProxy;
use Vizyon\Feature\Auth\Middleware\{CsrfMiddleware, SessionMiddleware};
use Vizyon\Feature\Download\Middleware\VisitorHeaders;
use Vizyon\Feature\Funnel\Controller\FunnelAdminController as Admin;
use Vizyon\Feature\Funnel\Controller\FunnelLinkController as Link;
use Vizyon\Shared\Http\ApiExceptionMiddleware;

return static function (App $app): void {
    $app->group('/api/v1/admin/funnels', function (RouteCollectorProxy $routes): void {
        $routes->get('', [Admin::class, 'overview']);
        $routes->post('/{id:[a-f0-9]{32}}', [Admin::class, 'save'])->add(CsrfMiddleware::class);
        $routes->post('/{id:[a-f0-9]{32}}/economics', [Admin::class, 'spend'])->add(CsrfMiddleware::class);
    })->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);
    // Tracked links in e-mails: no session, no cookie, never cached.
    $app->get('/go/{offer:[a-f0-9]{32}}/{link:[a-f0-9]{8,16}}', [Link::class, 'follow'])->add(ApiExceptionMiddleware::class)->add(VisitorHeaders::class);
};
