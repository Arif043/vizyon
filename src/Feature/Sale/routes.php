<?php

declare(strict_types=1);

use Slim\App;
use Slim\Routing\RouteCollectorProxy;
use Vizyon\Feature\Auth\Middleware\{CsrfMiddleware, SessionMiddleware};
use Vizyon\Feature\Download\Middleware\VisitorHeaders;
use Vizyon\Feature\Sale\Controller\BuyerController as Buyer;
use Vizyon\Feature\Sale\Controller\PaymentController as Payment;
use Vizyon\Feature\Sale\Controller\SaleAdminController as Admin;
use Vizyon\Feature\Sale\Controller\SalePageController as Visitor;
use Vizyon\Shared\Http\ApiExceptionMiddleware;

return static function (App $app): void {
    $app->group('/api/v1/admin/sales', function (RouteCollectorProxy $routes): void {
        $id = '{id:[1-9][0-9]{0,9}}';
        $routes->get('/orders', [Admin::class, 'orders']);
        $routes->get('/orders/export', [Admin::class, 'export']);
        $routes->post('/products', [Admin::class, 'save'])->add(CsrfMiddleware::class);
        $routes->post("/products/{$id}", [Admin::class, 'save'])->add(CsrfMiddleware::class);
        $routes->post("/products/{$id}/delete", [Admin::class, 'delete'])->add(CsrfMiddleware::class);
    })->add(ApiExceptionMiddleware::class)->add(SessionMiddleware::class);
    // Buyers need no session or cookie; abuse is limited like the funnel form, and the order address is its own key.
    $app->group('', function (RouteCollectorProxy $routes): void {
        $funnel = '{id:[a-f0-9]{32}}';
        $token = '{token:[1-9][0-9]{0,9}\.[A-Za-z0-9_-]{43}}';
        $routes->get("/buy/{$funnel}", [Visitor::class, 'sales']);
        $routes->get("/order/{$funnel}", [Visitor::class, 'form']);
        $routes->post("/order/{$funnel}", [Visitor::class, 'order']);
        $routes->get("/order/{$token}/next", [Buyer::class, 'next']);
        $routes->get("/order/{$token}/thanks", [Buyer::class, 'thanks']);
        $routes->get("/order/{$token}/file/{index:[0-9]{1,2}}", [Buyer::class, 'file']);
        $routes->get("/order/{$token}/{step:upsell|downsell}", [Buyer::class, 'offer']);
        $routes->post("/order/{$token}/{step:upsell|downsell}", [Buyer::class, 'answer']);
        $routes->get('/pay/test/{reference:test_[a-f0-9]{24}}', [Payment::class, 'testPage']);
        $routes->post('/pay/test/{reference:test_[a-f0-9]{24}}', [Payment::class, 'testPay']);
        $routes->post('/api/v1/payments/webhook', [Payment::class, 'webhook']);
    })->add(ApiExceptionMiddleware::class)->add(VisitorHeaders::class);
};
