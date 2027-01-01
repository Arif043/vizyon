<?php

declare(strict_types=1);

use Slim\App;
use Vizyon\Feature\Download\Controller\FreeDownloadController;
use Vizyon\Feature\Download\Middleware\VisitorHeaders;
use Vizyon\Shared\Http\ApiExceptionMiddleware;

return static function (App $app): void {
    // Visitors need no session or cookie.
    $app->get('/api/v1/downloads/{id:[a-f0-9]{32}}/file', [FreeDownloadController::class, 'free'])
        ->add(ApiExceptionMiddleware::class)->add(VisitorHeaders::class);
};
