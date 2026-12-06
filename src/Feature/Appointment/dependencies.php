<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use League\Container\Container;
use Vizyon\Api\PublishedAppointments;
use Vizyon\Feature\Appointment\Controller\{AppointmentAdminController, AppointmentPublicController, BookingAdminController};
use Vizyon\Feature\Appointment\Service\{AppointmentAccess, AppointmentOverview, AppointmentTeam, AppointmentTypes, AppointmentWriter, AvailabilityLoader,
    BookingAdmin, BookingCancellation, BookingChanges, BookingMails, BookingRateLimiter, BookingService, OpeningSchedule, PublicAppointments};
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Feature\General\Service\GeneralService;
use Vizyon\Feature\Mail\Model\MailSettings;
use Vizyon\Feature\Mail\Service\MailOutbox;
use Vizyon\Shared\Http\{ClientAddress, JsonResponder};
use Vizyon\Shared\View\PhpRenderer;

return static function (Container $container): void {
    $settings = static fn (string $key) => $container->get('settings')[$key];
    $container->addShared(AppointmentAccess::class)->addArguments([ContentCatalog::class, GeneralService::class]);
    $container->addShared(AppointmentWriter::class)->addArguments([EntityManagerInterface::class]);
    $container->addShared(AppointmentOverview::class)->addArguments([EntityManagerInterface::class, AppointmentAccess::class]);
    $container->addShared(OpeningSchedule::class)->addArguments([EntityManagerInterface::class, AppointmentAccess::class, AppointmentOverview::class, AppointmentWriter::class]);
    foreach ([AppointmentTypes::class, AppointmentTeam::class] as $service) {
        $container->addShared($service)->addArguments([EntityManagerInterface::class, AppointmentAccess::class, AppointmentWriter::class]);
    }
    $container->addShared(AppointmentAdminController::class)->addArguments([AuthService::class, AppointmentOverview::class,
        OpeningSchedule::class, AppointmentTypes::class, AppointmentTeam::class, JsonResponder::class]);
    $container->addShared(\Vizyon\Feature\Appointment\Middleware\VisitorHeaders::class);
    $container->addShared(AvailabilityLoader::class)->addArguments([EntityManagerInterface::class]);
    $container->addShared(PublicAppointments::class)->addArguments([EntityManagerInterface::class, AppointmentAccess::class, AvailabilityLoader::class]);
    $container->addShared(PublishedAppointments::class, fn () => $container->get(PublicAppointments::class));
    $container->addShared(BookingMails::class, fn () => new BookingMails($container->get(MailOutbox::class), $container->get(\Vizyon\Feature\Mail\Service\MailTransport::class), $container->get(MailSettings::class),
        $settings('website_origin'), $settings('base_path')));
    $container->addShared(BookingRateLimiter::class, fn () => new BookingRateLimiter($settings('appointment_limits_directory')));
    $container->addShared(BookingService::class)->addArguments([EntityManagerInterface::class, PublicAppointments::class, AppointmentWriter::class,
        BookingMails::class, MailOutbox::class, BookingRateLimiter::class]);
    $container->addShared(BookingCancellation::class)->addArguments([EntityManagerInterface::class, PublicAppointments::class, AppointmentWriter::class, BookingMails::class, MailOutbox::class]);
    $container->addShared(BookingChanges::class, fn () => new BookingChanges($container->get(BookingMails::class), $container->get(MailOutbox::class),
        $container->get(PublicAppointments::class), $settings('website_origin') !== ''));
    $container->addShared(BookingAdmin::class)->addArguments([EntityManagerInterface::class, AppointmentAccess::class, PublicAppointments::class, AppointmentWriter::class, BookingChanges::class]);
    $container->addShared(BookingAdminController::class)->addArguments([AuthService::class, BookingAdmin::class, JsonResponder::class]);
    $container->addShared(AppointmentPublicController::class, fn () => new AppointmentPublicController($container->get(PublicAppointments::class),
        $container->get(BookingService::class), $container->get(BookingCancellation::class), $container->get(JsonResponder::class),
        $container->get(ClientAddress::class), $container->get(PhpRenderer::class), $container->get('settings')));
};
