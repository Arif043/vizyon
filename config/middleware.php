<?php

declare(strict_types=1);

use Slim\App;

return static function (App $app): void {
    $settings = $app->getContainer()->get('settings');
    $app->addBodyParsingMiddleware();
    $app->addRoutingMiddleware();
    $errors = $app->addErrorMiddleware($settings['debug'], true, true);
    $errors->getDefaultErrorHandler()->forceContentType('application/json');
};
