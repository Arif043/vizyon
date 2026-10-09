<?php

declare(strict_types=1);

use Vizyon\Feature\Website\Controller\WebsiteController;
use Slim\App;

return static function (App $app): void {
    $app->get('/[{path:.*}]', [WebsiteController::class, 'index'])->setName('website');
};
