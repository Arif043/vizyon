<?php

declare(strict_types=1);

use App\Feature\Auth\Service\AuthService;
use App\Feature\General\Controller\GeneralController;
use App\Feature\General\Service\GeneralService;
use App\Feature\Media\Service\MediaService;
use App\Shared\Http\JsonResponder;
use Doctrine\ORM\EntityManagerInterface;
use League\Container\Container;

return static function (Container $container): void {
    $container->addShared(GeneralService::class)->addArguments([EntityManagerInterface::class, MediaService::class]);
    $container->addShared(GeneralController::class)->addArguments([GeneralService::class, AuthService::class, JsonResponder::class, 'settings']);
};
