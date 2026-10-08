<?php

declare(strict_types=1);

use App\Feature\System\Controller\StatusController;
use Slim\App;

return static function (App $app): void {
    $app->get('/', StatusController::class)->setName('status');
    $app->get('/health', StatusController::class)->setName('health');
};
