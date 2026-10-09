<?php

declare(strict_types=1);

use Vizyon\Feature\System\Controller\StatusController;
use Slim\App;

return static function (App $app): void {
    $app->get('/health', StatusController::class)->setName('health');
};
