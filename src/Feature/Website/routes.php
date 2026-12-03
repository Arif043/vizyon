<?php

declare(strict_types=1);

use Vizyon\Feature\Website\Controller\WebsiteController;
use Vizyon\Feature\General\Controller\LlmsController;
use Vizyon\Shared\Http\ApiExceptionMiddleware;
use Slim\App;

return static function (App $app): void {
    $app->get('/robots.txt', [\Vizyon\Feature\General\Controller\RobotsController::class, 'show'])->add(ApiExceptionMiddleware::class);
    $app->get('/llms.txt', [LlmsController::class, 'show'])->add(ApiExceptionMiddleware::class);
    $app->get('/sitemap.xml', [\Vizyon\Feature\Website\Controller\SitemapController::class, 'show'])->add(ApiExceptionMiddleware::class);
    $app->get('/[{path:.*}]', [WebsiteController::class, 'index'])->add(ApiExceptionMiddleware::class)->setName('website');
};
