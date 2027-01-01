<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use League\Container\Container;
use Vizyon\Feature\Appointment\Service\{AppointmentRules, PublicAppointments};
use Vizyon\Feature\Application\Controller\{ApplicationAdminController, ApplicationPublicController};
use Vizyon\Feature\Application\Service\{ApplicationAdmin, ApplicationKind, ApplicationMails, ApplicationMatcher, ApplicationRevenue, Applications, ApplicationStats};
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\Funnel\Service\{FunnelAccess, FunnelCounter, FunnelPages, FunnelSources, PublicFunnels, VisitorLimiter};
use Vizyon\Feature\General\Service\MailTextService;
use Vizyon\Feature\Mail\Service\MailOutbox;
use Vizyon\Shared\Http\{ClientAddress, JsonResponder};
use Vizyon\Shared\View\PhpRenderer;

return static function (Container $container): void {
    $settings = static fn (string $key) => $container->get('settings')[$key];
    $container->addShared(ApplicationMails::class, fn () => new ApplicationMails($container->get(AppointmentRules::class), $container->get(MailTextService::class),
        $settings('website_origin'), $settings('base_path')));
    $container->addShared(Applications::class)->addArguments([EntityManagerInterface::class, PublicFunnels::class, VisitorLimiter::class, FunnelCounter::class,
        FunnelSources::class, FunnelPages::class, ApplicationMails::class, MailOutbox::class, PublicAppointments::class]);
    $container->addShared(ApplicationMatcher::class)->addArguments([EntityManagerInterface::class, FunnelCounter::class])->addTag('mail.tasks');
    $container->addShared(ApplicationAdmin::class)->addArguments([EntityManagerInterface::class, FunnelAccess::class, ApplicationMatcher::class]);
    $container->addShared(ApplicationStats::class)->addArguments([EntityManagerInterface::class, PublicAppointments::class]);
    $container->addShared(ApplicationKind::class)->addArguments([ApplicationStats::class])->addTag('funnel.kind');
    $container->addShared(ApplicationRevenue::class)->addArguments([ApplicationStats::class])->addTag('funnel.revenue');
    $container->addShared(ApplicationAdminController::class)->addArguments([AuthService::class, ApplicationAdmin::class, JsonResponder::class]);
    $container->addShared(ApplicationPublicController::class, fn () => new ApplicationPublicController($container->get(Applications::class),
        $container->get(JsonResponder::class), $container->get(ClientAddress::class), $container->get(PhpRenderer::class), $container->get('settings')));
};
