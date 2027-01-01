<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use League\Container\Container;
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\Content\Service\{ContentCatalog, SectionMedia};
use Vizyon\Feature\Media\Service\MediaCleanup;
use Vizyon\Feature\Funnel\Controller\{FunnelAdminController, FunnelLinkController, FunnelPageController};
use Vizyon\Feature\Funnel\Service\{
    FollowUpSeries, FunnelAccess, FunnelAfter, FunnelCounter, FunnelEconomics, FunnelExtraSteps, FunnelGraph,
    FunnelHandover, FunnelKinds, FunnelLinkClicks, FunnelLinkCounter, FunnelPageDescription, FunnelPages, FunnelPageWriter, FunnelPlans, FunnelService, FunnelSources, FunnelStats, FunnelTransitions,
    FunnelWriter, HookAddresses, PageMedia, PageValuesInput, PublicPages, SeriesPlan, VisitorLimiter};
use Vizyon\Feature\Mail\Service\{NewsletterGateway, NewsletterReportBook, Suppressions};
use Vizyon\Feature\Website\Service\WebsiteService;
use Vizyon\Shared\Http\{ClientAddress, JsonResponder};

return static function (Container $container): void {
    $settings = static fn (string $key) => $container->get('settings')[$key];
    $container->addShared(FunnelExtraSteps::class, fn () => new FunnelExtraSteps($settings('website_origin'), $settings('base_path'), $container->get(NewsletterReportBook::class)));
    $container->addShared(HookAddresses::class, fn () => new HookAddresses($settings('website_origin')));
    $container->addShared(FunnelPages::class, fn () => new FunnelPages(fn () => $container->get(EntityManagerInterface::class),
        $container->get(ContentCatalog::class), fn () => $container->get(WebsiteService::class), $settings('base_path')));
    $container->addShared(PublicPages::class)->addArguments([EntityManagerInterface::class, FunnelPages::class]);
    $container->addShared(FunnelPageDescription::class)->addArguments([FunnelPages::class]);
    $container->addShared(PageMedia::class)->addArguments([EntityManagerInterface::class, MediaCleanup::class]);
    $container->addShared(PageValuesInput::class)->addArguments([SectionMedia::class]);
    $container->addShared(FunnelPageWriter::class)->addArguments([EntityManagerInterface::class, FunnelAccess::class, FunnelPages::class, PageMedia::class, PageValuesInput::class]);
    $container->addShared(FunnelPageController::class)->addArguments([AuthService::class, FunnelPageWriter::class, FunnelService::class, JsonResponder::class]);
    $container->addShared(FunnelGraph::class)->addArguments([FunnelExtraSteps::class, HookAddresses::class, EntityManagerInterface::class, FunnelPages::class]);
    $container->addShared(FunnelLinkCounter::class)->addArguments([EntityManagerInterface::class]);
    $container->addShared(FunnelLinkClicks::class, fn () => new FunnelLinkClicks($container->get(EntityManagerInterface::class),
        $container->get(VisitorLimiter::class), $container->get(FunnelLinkCounter::class), $settings('base_path')));
    $container->addShared(FunnelLinkController::class)->addArguments([FunnelLinkClicks::class, ClientAddress::class]);
    $container->addShared(FunnelHandover::class)->addArguments([NewsletterGateway::class, FollowUpSeries::class]);
    $container->addShared(FunnelWriter::class)->addArguments([FunnelHandover::class, EntityManagerInterface::class, FunnelPlans::class, FunnelKinds::class]);
    $container->addShared(FunnelPlans::class)->addArguments([EntityManagerInterface::class, FunnelPages::class]);
    $container->addShared(FunnelTransitions::class)->addArguments([EntityManagerInterface::class]);
    $container->addShared(FunnelAfter::class, fn () => new FunnelAfter($container->get(EntityManagerInterface::class), $container->get(SeriesPlan::class),
        $container->get(FunnelCounter::class), $container->get(Suppressions::class)));
    $container->addShared(FunnelSources::class)->addArguments([EntityManagerInterface::class]);
    $container->addShared(FunnelStats::class)->addArguments([EntityManagerInterface::class]);
    // Kinds with steps of their own (application, sale) register with the tag "funnel.kind".
    $container->addShared(FunnelKinds::class, fn () => new FunnelKinds($container->has('funnel.kind') ? $container->get('funnel.kind') : []));
    // Funnel types with real orders add a RevenueSource with the tag "funnel.revenue"; otherwise revenue is estimated.
    $container->addShared(FunnelEconomics::class, fn () => new FunnelEconomics($container->has('funnel.revenue') ? $container->get('funnel.revenue') : []));
    $container->addShared(FunnelService::class)->addArguments([EntityManagerInterface::class, FunnelAccess::class, FunnelGraph::class, FunnelWriter::class, FunnelStats::class, NewsletterReportBook::class, FunnelHandover::class, FunnelPages::class, FunnelPageDescription::class, FunnelEconomics::class, FunnelPlans::class, FunnelTransitions::class, FunnelKinds::class, PageMedia::class]);
    $container->addShared(FunnelAdminController::class)->addArguments([AuthService::class, FunnelService::class, JsonResponder::class]);
};
