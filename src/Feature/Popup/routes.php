<?php

declare(strict_types=1);

use Slim\App;
use Slim\Routing\RouteCollectorProxy;
use Vizyon\Feature\Auth\Middleware\{CsrfMiddleware, SessionMiddleware};
use Vizyon\Feature\Popup\Controller\CampaignController;
use Vizyon\Shared\Http\ApiExceptionMiddleware;

return static function (App $app): void {
    $app->get('/api/v1/popups', [CampaignController::class, 'delivery'])->add(ApiExceptionMiddleware::class)->add(\Vizyon\Feature\Popup\Middleware\DeliveryHeaders::class);
    $app->group('/api/v1/admin/popups', function (RouteCollectorProxy $routes): void {
        $routes->get('', [CampaignController::class, 'overview']);
        $routes->get('/{id:[a-f0-9]{32}}', [CampaignController::class, 'detail']);
        $routes->post('', [CampaignController::class, 'save'])->add(CsrfMiddleware::class);
        $routes->post('/{id:[a-f0-9]{32}}', [CampaignController::class, 'save'])->add(CsrfMiddleware::class);
        $routes->post('/{id:[a-f0-9]{32}}/{action:publish|unpublish|delete}', [CampaignController::class, 'transition'])->add(CsrfMiddleware::class);
    })->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);
};
