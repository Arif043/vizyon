<?php

declare(strict_types=1);

use Slim\App;
use Slim\Routing\RouteCollectorProxy;
use Vizyon\Feature\Download\Middleware\VisitorHeaders;
use Vizyon\Feature\Funnel\Controller\FunnelPublicController as Visits;
use Vizyon\Feature\Funnel\Controller\SignUpController as SignUp;
use Vizyon\Shared\Http\ApiExceptionMiddleware;

return static function (App $app): void {
    $id = '{id:[a-f0-9]{32}}';
    // Visitors need no session or cookie; abuse is limited per network address and per recipient.
    $visitor = function (RouteCollectorProxy $routes) use ($id): void {
        $token = '/links/{token:[A-Za-z0-9_-]{43}}';
        $routes->get('', [SignUp::class, 'funnels']);
        $routes->post("/{$id}/requests", [SignUp::class, 'request']);
        $routes->get($token, [SignUp::class, 'link']);
        $routes->post($token, [SignUp::class, 'redeem']);
        // Form views, the step after the download and the unsubscribe link of follow-up e-mails.
        $routes->post("/{$id}/views", [Visits::class, 'viewed']);
        $routes->post("/{$id}/welcome", [Visits::class, 'welcomed']);
        $routes->post("{$token}/next", [Visits::class, 'nextStep']);
        $routes->get('/unsubscribe/{token:[A-Za-z0-9_-]{43}}', [Visits::class, 'subscription']);
        $routes->post('/unsubscribe/{token:[A-Za-z0-9_-]{43}}', [Visits::class, 'unsubscribe']);
    };
    $app->group('/api/v1/funnels', $visitor)->add(ApiExceptionMiddleware::class)->add(VisitorHeaders::class);
    // Addresses in sent e-mails.
    $app->get('/downloads/confirm', [SignUp::class, 'page'])->add(ApiExceptionMiddleware::class)->add(VisitorHeaders::class);
    $app->get('/downloads/unsubscribe', [Visits::class, 'page'])->add(ApiExceptionMiddleware::class)->add(VisitorHeaders::class);
};
