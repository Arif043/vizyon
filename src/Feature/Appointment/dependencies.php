<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use League\Container\Container;
use Vizyon\Api\PublishedAppointments;
use Vizyon\Feature\Appointment\Controller\{AppointmentAdminController, AppointmentPublicController, BookingAdminController, StaffFeedController};
use Vizyon\Feature\Appointment\Service\{AppointmentAccess, AppointmentMailTask, AppointmentOverview, AppointmentRules, AppointmentTeam, AppointmentTypes,
    AppointmentWriter, AvailabilityLoader, BookingAdmin, BookingCancellation, BookingChanges, BookingMails, BookingMetrics, BookingRateLimiter, BookingReminders,
    BookingRetention, BookingService, CancelKey, OpeningSchedule, PublicAppointments, StaffFeeds};
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Feature\General\Service\GeneralService;
use Vizyon\Feature\Mail\Model\MailSettings;
use Vizyon\Feature\Mail\Service\{MailOutbox, MailTransport};
use Vizyon\Shared\Http\{ClientAddress, JsonResponder};
use Vizyon\Shared\View\PhpRenderer;

return static function (Container $container): void {
    $settings = static fn (string $key) => $container->get('settings')[$key];
    $container->addShared(AppointmentAccess::class)->addArguments([ContentCatalog::class, GeneralService::class]);
    $container->addShared(AppointmentWriter::class)->addArguments([EntityManagerInterface::class]);
    $container->addShared(AppointmentRules::class, fn () => new AppointmentRules($container->get(EntityManagerInterface::class), $container->get(AppointmentAccess::class),
        $container->get(AppointmentWriter::class), $container->get(MailTransport::class), $container->get(MailSettings::class), $settings('website_origin')));
    $container->addShared(CancelKey::class, fn () => new CancelKey($settings('appointment_key_directory')));
    $container->addShared(StaffFeeds::class, fn () => new StaffFeeds($container->get(EntityManagerInterface::class), $container->get(AppointmentAccess::class),
        $container->get(AppointmentWriter::class), $container->get(CancelKey::class), $container->get(PublicAppointments::class), $settings('website_origin'), $settings('base_path')));
    $container->addShared(StaffFeedController::class)->addArguments([StaffFeeds::class]);
    $container->addShared(AppointmentOverview::class)->addArguments([EntityManagerInterface::class, AppointmentAccess::class, AppointmentRules::class, StaffFeeds::class]);
    $container->addShared(OpeningSchedule::class)->addArguments([EntityManagerInterface::class, AppointmentAccess::class, AppointmentOverview::class, AppointmentWriter::class]);
    foreach ([AppointmentTypes::class, AppointmentTeam::class] as $service) {
        $container->addShared($service)->addArguments([EntityManagerInterface::class, AppointmentAccess::class, AppointmentWriter::class]);
    }
    $container->addShared(AppointmentAdminController::class)->addArguments([AuthService::class, AppointmentOverview::class,
        OpeningSchedule::class, AppointmentTypes::class, AppointmentTeam::class, AppointmentRules::class, StaffFeeds::class, JsonResponder::class]);
    $container->addShared(\Vizyon\Feature\Appointment\Middleware\VisitorHeaders::class);
    $container->addShared(AvailabilityLoader::class)->addArguments([EntityManagerInterface::class]);
    $container->addShared(PublicAppointments::class)->addArguments([EntityManagerInterface::class, AppointmentAccess::class, AvailabilityLoader::class]);
    $container->addShared(PublishedAppointments::class, fn () => $container->get(PublicAppointments::class));
    $container->addShared(BookingMails::class, fn () => new BookingMails($container->get(MailOutbox::class), $container->get(MailTransport::class), $container->get(MailSettings::class),
        $container->get(AppointmentRules::class), $settings('website_origin'), $settings('base_path')));
    $container->addShared(BookingRateLimiter::class, fn () => new BookingRateLimiter($settings('appointment_limits_directory')));
    $container->addShared(BookingService::class)->addArguments([EntityManagerInterface::class, PublicAppointments::class, AppointmentWriter::class,
        BookingMails::class, MailOutbox::class, BookingRateLimiter::class, AppointmentRules::class, CancelKey::class]);
    $container->addShared(BookingCancellation::class)->addArguments([EntityManagerInterface::class, PublicAppointments::class, AppointmentWriter::class, BookingMails::class, MailOutbox::class, AppointmentRules::class]);
    $container->addShared(BookingChanges::class)->addArguments([BookingMails::class, MailOutbox::class, PublicAppointments::class]);
    $container->addShared(BookingAdmin::class)->addArguments([EntityManagerInterface::class, AppointmentAccess::class, PublicAppointments::class, AppointmentWriter::class, BookingChanges::class, AppointmentRules::class]);
    $container->addShared(BookingMetrics::class)->addArguments([EntityManagerInterface::class, AppointmentAccess::class, PublicAppointments::class]);
    $container->addShared(BookingReminders::class)->addArguments([EntityManagerInterface::class, AppointmentAccess::class, AppointmentRules::class,
        PublicAppointments::class, AppointmentWriter::class, BookingMails::class, MailOutbox::class, CancelKey::class]);
    $container->addShared(BookingRetention::class)->addArguments([EntityManagerInterface::class, AppointmentRules::class, PublicAppointments::class, AppointmentWriter::class, MailOutbox::class]);
    $container->addShared(AppointmentMailTask::class)->addArguments([BookingReminders::class, BookingRetention::class])->addTag('mail.tasks');
    $container->addShared(BookingAdminController::class)->addArguments([AuthService::class, BookingAdmin::class, BookingMetrics::class, JsonResponder::class]);
    $container->addShared(AppointmentPublicController::class, fn () => new AppointmentPublicController($container->get(PublicAppointments::class),
        $container->get(BookingService::class), $container->get(BookingCancellation::class), $container->get(JsonResponder::class),
        $container->get(ClientAddress::class), $container->get(PhpRenderer::class), $container->get('settings')));
};
