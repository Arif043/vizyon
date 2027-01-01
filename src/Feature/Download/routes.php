<?php

declare(strict_types=1);

use Slim\App;
use Slim\Routing\RouteCollectorProxy;
use Vizyon\Feature\Auth\Middleware\{CsrfMiddleware, SessionMiddleware};
use Vizyon\Feature\Download\Controller\DownloadAdminController as Admin;
use Vizyon\Feature\Download\Controller\DownloadPublicController as Visitor;
use Vizyon\Feature\Download\Controller\FunnelPublicController as Funnel;
use Vizyon\Feature\Download\Middleware\VisitorHeaders;
use Vizyon\Shared\Http\ApiExceptionMiddleware;

return static function (App $app): void {
    $id = '{id:[a-f0-9]{32}}';
    $app->group('/api/v1/admin/downloads', function (RouteCollectorProxy $routes) use ($id): void {
        $routes->get('', [Admin::class, 'overview']);
        $routes->get('/choices', [Admin::class, 'choices']);
        $routes->get('/contacts', [Admin::class, 'contacts']);
        $routes->get('/contacts/export', [Admin::class, 'export']);
        $routes->post('', [Admin::class, 'save'])->add(CsrfMiddleware::class);
        $routes->post("/{$id}", [Admin::class, 'save'])->add(CsrfMiddleware::class);
        $routes->post("/{$id}/delete", [Admin::class, 'delete'])->add(CsrfMiddleware::class);
        $routes->post('/contacts/{contact:[1-9][0-9]{0,9}}/delete', [Admin::class, 'deleteContact'])->add(CsrfMiddleware::class);
    })->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);
    // Visitors need no session or cookie; abuse is limited per network address and per recipient.
    $app->group('/api/v1/downloads', function (RouteCollectorProxy $routes) use ($id): void {
        $token = '/links/{token:[A-Za-z0-9_-]{43}}';
        $routes->get('', [Visitor::class, 'offers']);
        $routes->post("/{$id}/requests", [Visitor::class, 'request']);
        $routes->get($token, [Visitor::class, 'link']);
        $routes->post($token, [Visitor::class, 'redeem']);
        $routes->get("/{$id}/file", [Visitor::class, 'free']);
        // Funnel: form views, the step after the download and the unsubscribe link of follow-up e-mails.
        $routes->post("/{$id}/views", [Funnel::class, 'viewed']);
        $routes->post("/{$id}/welcome", [Funnel::class, 'welcomed']);
        $routes->post("{$token}/next", [Funnel::class, 'nextStep']);
        $routes->get('/unsubscribe/{token:[A-Za-z0-9_-]{43}}', [Funnel::class, 'subscription']);
        $routes->post('/unsubscribe/{token:[A-Za-z0-9_-]{43}}', [Funnel::class, 'unsubscribe']);
    })->add(ApiExceptionMiddleware::class)->add(VisitorHeaders::class);
    $app->get('/downloads/confirm', [Visitor::class, 'page'])->add(ApiExceptionMiddleware::class)->add(VisitorHeaders::class);
    $app->get('/downloads/unsubscribe', [Funnel::class, 'page'])->add(ApiExceptionMiddleware::class)->add(VisitorHeaders::class);
};
