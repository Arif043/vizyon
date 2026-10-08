<?php

declare(strict_types=1);

use App\Controller\StatusController;
use App\Http\JsonResponder;
use League\Container\Container;

$container = new Container();
$container->addShared('settings', require __DIR__ . '/settings.php');
$container->addShared(JsonResponder::class);
$container->addShared(StatusController::class)->addArgument(JsonResponder::class);

return $container;
