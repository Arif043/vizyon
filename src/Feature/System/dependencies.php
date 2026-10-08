<?php

declare(strict_types=1);

use App\Feature\System\Controller\StatusController;
use App\Shared\Http\JsonResponder;
use League\Container\Container;

return static function (Container $container): void {
    $container->addShared(StatusController::class)->addArgument(JsonResponder::class);
};
