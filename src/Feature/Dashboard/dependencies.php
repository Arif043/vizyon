<?php

declare(strict_types=1);

use App\Feature\Auth\Model\UserRepository;
use App\Feature\Auth\Service\AuthService;
use App\Feature\Dashboard\Controller\DashboardController;
use App\Feature\Dashboard\Controller\DashboardPageController;
use App\Feature\Dashboard\Service\DashboardService;
use App\Shared\Http\JsonResponder;
use App\Shared\View\PhpRenderer;
use League\Container\Container;

return static function (Container $container): void {
    $container->addShared(DashboardPageController::class)->addArguments([PhpRenderer::class, 'settings']);
    $container->addShared(DashboardService::class)->addArgument(UserRepository::class);
    $container->addShared(DashboardController::class)->addArguments([
        AuthService::class, DashboardService::class, JsonResponder::class,
    ]);
};
