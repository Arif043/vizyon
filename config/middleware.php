<?php

declare(strict_types=1);

use Slim\App;

return static function (App $app): void {
    $settings = $app->getContainer()->get('settings');
    $app->addBodyParsingMiddleware();
    $app->add(\Vizyon\Feature\ApiAccess\Middleware\BearerAuthentication::class);
    $app->addRoutingMiddleware();
    $errors = $app->addErrorMiddleware($settings['debug'], true, true);
    $errors->getDefaultErrorHandler()->forceContentType('application/json');
};
