<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use League\Container\Container;
use Vizyon\Feature\Appointment\Controller\AppointmentAdminController;
use Vizyon\Feature\Appointment\Service\{AppointmentAccess, AppointmentOverview, AppointmentTeam, AppointmentTypes, AppointmentWriter, OpeningSchedule};
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Feature\General\Service\GeneralService;
use Vizyon\Shared\Http\JsonResponder;

return static function (Container $container): void {
    $container->addShared(AppointmentAccess::class)->addArguments([ContentCatalog::class, GeneralService::class]);
    $container->addShared(AppointmentWriter::class)->addArguments([EntityManagerInterface::class]);
    $container->addShared(AppointmentOverview::class)->addArguments([EntityManagerInterface::class, AppointmentAccess::class]);
    $container->addShared(OpeningSchedule::class)->addArguments([EntityManagerInterface::class, AppointmentAccess::class, AppointmentOverview::class, AppointmentWriter::class]);
    foreach ([AppointmentTypes::class, AppointmentTeam::class] as $service) {
        $container->addShared($service)->addArguments([EntityManagerInterface::class, AppointmentAccess::class, AppointmentWriter::class]);
    }
    $container->addShared(AppointmentAdminController::class)->addArguments([AuthService::class, AppointmentOverview::class,
        OpeningSchedule::class, AppointmentTypes::class, AppointmentTeam::class, JsonResponder::class]);
};
