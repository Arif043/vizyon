<?php

declare(strict_types=1);

use Vizyon\Feature\Auth\Model\UserRepository;
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\Dashboard\Controller\DashboardController;
use Vizyon\Feature\Dashboard\Controller\DashboardPageController;
use Vizyon\Feature\Dashboard\Service\DashboardService;
use Vizyon\Feature\General\Service\GeneralService;
use Vizyon\Shared\Http\JsonResponder;
use Vizyon\Shared\View\PhpRenderer;
use League\Container\Container;

return static function (Container $container): void {
    $container->addShared(DashboardPageController::class)->addArguments([PhpRenderer::class, 'settings']);
    $container->addShared(DashboardService::class)->addArguments([UserRepository::class, GeneralService::class, \Vizyon\Feature\Appointment\Service\AppointmentAccess::class]);
    $container->addShared(DashboardController::class)->addArguments([
        AuthService::class, DashboardService::class, JsonResponder::class,
    ]);
};
