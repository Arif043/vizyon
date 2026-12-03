<?php

declare(strict_types=1);

use Vizyon\Feature\Auth\Middleware\SessionMiddleware;
use Vizyon\Feature\Visual\Controller\VisualController;
use Slim\App;

return static function (App $app): void {
    $app->get('/admin/visual/{key:[a-z][a-z0-9_]{0,79}}', [VisualController::class, 'show'])->add(SessionMiddleware::class);
};
