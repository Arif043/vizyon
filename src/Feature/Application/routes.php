<?php

declare(strict_types=1);

use Slim\App;
use Slim\Routing\RouteCollectorProxy;
use Vizyon\Feature\Application\Controller\ApplicationAdminController as Admin;
use Vizyon\Feature\Application\Controller\ApplicationPublicController as Visitor;
use Vizyon\Feature\Auth\Middleware\{CsrfMiddleware, SessionMiddleware};
use Vizyon\Feature\Download\Middleware\VisitorHeaders;
use Vizyon\Shared\Http\ApiExceptionMiddleware;

return static function (App $app): void {
    $app->group('/api/v1/admin/applications', function (RouteCollectorProxy $routes): void {
        $id = '{id:[1-9][0-9]{0,9}}';
        $routes->get('', [Admin::class, 'listing']);
        $routes->get('/export', [Admin::class, 'export']);
        $routes->post("/{$id}", [Admin::class, 'decide'])->add(CsrfMiddleware::class);
        $routes->post("/{$id}/delete", [Admin::class, 'delete'])->add(CsrfMiddleware::class);
    })->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);
    // Applicants need no session or cookie; abuse is limited like the download form.
    $app->get('/api/v1/applications/{id:[a-f0-9]{32}}', [Visitor::class, 'form'])->add(ApiExceptionMiddleware::class)->add(VisitorHeaders::class);
    $app->post('/api/v1/applications/{id:[a-f0-9]{32}}', [Visitor::class, 'submit'])->add(ApiExceptionMiddleware::class)->add(VisitorHeaders::class);
    $app->get('/apply/{id:[a-f0-9]{32}}', [Visitor::class, 'page'])->add(ApiExceptionMiddleware::class)->add(VisitorHeaders::class);
};
