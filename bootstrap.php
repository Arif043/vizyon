<?php

declare(strict_types=1);

use Slim\Factory\AppFactory;

require_once __DIR__ . '/vendor/autoload.php';

$container = require __DIR__ . '/config/container.php';
$app = AppFactory::createFromContainer($container);
$app->setBasePath($container->get('settings')['base_path']);

(require __DIR__ . '/config/routes.php')($app);
(require __DIR__ . '/config/middleware.php')($app);

return $app;
