<?php

declare(strict_types=1);

use Slim\{App, Routing\RouteCollectorProxy};
use Vizyon\Feature\ApiAccess\Controller\TokenController;
use Vizyon\Feature\Auth\Middleware\{CsrfMiddleware, RequireAdminMiddleware, SessionMiddleware};
use Vizyon\Shared\Http\ApiExceptionMiddleware;

return static function (App $app): void {
    (require __DIR__ . '/integration.routes.php')($app);
    $app->group('/api/v1/admin/users/{id:[0-9]+}/tokens', function (RouteCollectorProxy $routes): void {
        $routes->get('', [TokenController::class, 'index']);
        $routes->post('', [TokenController::class, 'create']);
        $routes->post('/{token:[a-f0-9]{32}}/revoke', [TokenController::class, 'revoke']);
    })->add(RequireAdminMiddleware::class)->add(CsrfMiddleware::class)->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);
};
