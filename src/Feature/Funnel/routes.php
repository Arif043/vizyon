<?php

declare(strict_types=1);

use Slim\App;
use Slim\Routing\RouteCollectorProxy;
use Vizyon\Feature\Auth\Middleware\{CsrfMiddleware, SessionMiddleware};
use Vizyon\Feature\Download\Middleware\VisitorHeaders;
use Vizyon\Feature\Funnel\Controller\FunnelAdminController as Admin;
use Vizyon\Feature\Funnel\Controller\FunnelLinkController as Link;
use Vizyon\Feature\Funnel\Controller\FunnelPageController as Pages;
use Vizyon\Feature\Funnel\Controller\FunnelStoreController as Store;
use Vizyon\Shared\Http\ApiExceptionMiddleware;

return static function (App $app): void {
    $app->group('/api/v1/admin/funnels', function (RouteCollectorProxy $routes): void {
        $id = '{id:[a-f0-9]{32}}';
        $routes->get('', [Admin::class, 'overview']);
        // Form, page and file of a funnel; also the free downloads, which are funnels without an e-mail address.
        $routes->get('/settings', [Store::class, 'overview']);
        $routes->post('/settings', [Store::class, 'save'])->add(CsrfMiddleware::class);
        $routes->post("/settings/{$id}", [Store::class, 'save'])->add(CsrfMiddleware::class);
        $routes->post("/settings/{$id}/delete", [Store::class, 'delete'])->add(CsrfMiddleware::class);
        $routes->get('/choices', [Store::class, 'choices']);
        $routes->get('/contacts', [Store::class, 'contacts']);
        $routes->get('/contacts/export', [Store::class, 'export']);
        $routes->post('/contacts/{contact:[1-9][0-9]{0,9}}/delete', [Store::class, 'deleteContact'])->add(CsrfMiddleware::class);
        $routes->post('/{id:[a-f0-9]{32}}', [Admin::class, 'save'])->add(CsrfMiddleware::class);
        $page = '/{id:[a-f0-9]{32}}/pages/{role:optin|bridge|thanks|sales|upsell|downsell|apply}';
        $routes->post($page, [Pages::class, 'save'])->add(CsrfMiddleware::class);
        $routes->post("{$page}/delete", [Pages::class, 'delete'])->add(CsrfMiddleware::class);
        $routes->post('/{id:[a-f0-9]{32}}/economics', [Admin::class, 'spend'])->add(CsrfMiddleware::class);
    })->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);
    // Tracked links in e-mails: no session, no cookie, never cached.
    $app->get('/go/{funnel:[a-f0-9]{32}}/{link:[a-f0-9]{8,16}}', [Link::class, 'follow'])->add(ApiExceptionMiddleware::class)->add(VisitorHeaders::class);
};
