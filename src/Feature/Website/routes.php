<?php

declare(strict_types=1);

use Vizyon\Feature\Website\Controller\WebsiteController;
use Vizyon\Shared\Http\ApiExceptionMiddleware;
use Slim\App;

return static function (App $app): void {
    $app->get('/sitemap.xml', [WebsiteController::class, 'sitemap'])->add(ApiExceptionMiddleware::class);
    $app->get('/[{path:.*}]', [WebsiteController::class, 'index'])->add(ApiExceptionMiddleware::class)->setName('website');
};
