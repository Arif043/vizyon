<?php

declare(strict_types=1);

use Slim\App;
use Slim\Routing\RouteCollectorProxy;
use Vizyon\Feature\Appointment\Controller\AppointmentAdminController as Admin;
use Vizyon\Feature\Auth\Middleware\{CsrfMiddleware, SessionMiddleware};
use Vizyon\Shared\Http\ApiExceptionMiddleware;

return static function (App $app): void {
    $app->group('/api/v1/admin/appointments', function (RouteCollectorProxy $routes): void {
        $id = '{id:[1-9][0-9]{0,8}}';
        $routes->get('', [Admin::class, 'overview']);
        $writes = [
            '/hours' => 'saveHours', '/exceptions' => 'exception', "/exceptions/{$id}/delete" => 'exception',
            '/types' => 'saveType', "/types/{$id}" => 'saveType', "/types/{$id}/delete" => 'deleteType',
            '/staff' => 'saveStaff', "/staff/{$id}" => 'saveStaff', "/staff/{$id}/delete" => 'deleteStaff',
            "/staff/{$id}/absences" => 'absence', '/absences/{absence:[1-9][0-9]{0,8}}/delete' => 'absence',
        ];
        foreach ($writes as $path => $action) $routes->post($path, [Admin::class, $action])->add(CsrfMiddleware::class);
    })->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);
};
