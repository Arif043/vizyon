<?php

declare(strict_types=1);

use Slim\App;
use Slim\Routing\RouteCollectorProxy;
use Vizyon\Feature\Appointment\Controller\AppointmentAdminController as Admin;
use Vizyon\Feature\Appointment\Controller\AppointmentPublicController as Visitor;
use Vizyon\Feature\Appointment\Controller\BookingAdminController as Bookings;
use Vizyon\Feature\Appointment\Controller\StaffFeedController as Feeds;
use Vizyon\Feature\Appointment\Middleware\VisitorHeaders;
use Vizyon\Feature\Auth\Middleware\{CsrfMiddleware, SessionMiddleware};
use Vizyon\Shared\Http\ApiExceptionMiddleware;

return static function (App $app): void {
    $app->group('/api/v1/admin/appointments', function (RouteCollectorProxy $routes): void {
        $id = '{id:[1-9][0-9]{0,8}}';
        $routes->get('', [Admin::class, 'overview']);
        $routes->get('/bookings', [Bookings::class, 'listing']);
        $routes->get('/bookings/metrics', [Bookings::class, 'metrics']);
        $routes->get("/bookings/{$id}", [Bookings::class, 'detail']);
        $writes = [
            '/settings' => [Admin::class, 'saveSettings'], '/hours' => [Admin::class, 'saveHours'], '/exceptions' => [Admin::class, 'exception'], "/exceptions/{$id}/delete" => [Admin::class, 'exception'],
            '/types' => [Admin::class, 'saveType'], "/types/{$id}" => [Admin::class, 'saveType'], "/types/{$id}/delete" => [Admin::class, 'deleteType'],
            '/staff' => [Admin::class, 'saveStaff'], "/staff/{$id}" => [Admin::class, 'saveStaff'], "/staff/{$id}/delete" => [Admin::class, 'deleteStaff'],
            "/staff/{$id}/absences" => [Admin::class, 'absence'], "/staff/{$id}/feed[/{action:delete}]" => [Admin::class, 'feed'], '/absences/{absence:[1-9][0-9]{0,8}}/delete' => [Admin::class, 'absence'],
            "/bookings/{$id}/{action:cancel|no-show|confirm|note|assign}" => [Bookings::class, 'change'],
        ];
        foreach ($writes as $path => $action) $routes->post($path, $action)->add(CsrfMiddleware::class);
    })->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);
    // Visitors book without a session or cookie; abuse is limited per address and per e-mail.
    $app->group('/api/v1/appointments', function (RouteCollectorProxy $routes): void {
        $token = '/bookings/cancel/{token:[A-Za-z0-9_-]{43}}';
        $routes->get('/services', [Visitor::class, 'services']);
        $routes->get('/slots', [Visitor::class, 'slots']);
        $routes->post('/bookings', [Visitor::class, 'book']);
        $routes->get($token, [Visitor::class, 'cancellation']);
        $routes->post($token, [Visitor::class, 'cancel']);
        // Calendar apps fetch this without a session; the token in the path is the only credential.
        $routes->get('/feeds/{token:[A-Za-z0-9_-]{43}}.ics', [Feeds::class, 'calendar']);
    })->add(ApiExceptionMiddleware::class)->add(VisitorHeaders::class);
    $app->get('/appointments/cancel', [Visitor::class, 'page'])->add(ApiExceptionMiddleware::class)->add(VisitorHeaders::class);
};
