<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use League\Container\Container;
use Vizyon\Api\CmsReader;
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\Content\Service\{ContentCatalog, SectionMedia};
use Vizyon\Feature\Media\Service\MediaCleanup;
use Vizyon\Feature\Funnel\Controller\{FunnelAdminController, FunnelLinkController};
use Vizyon\Feature\Funnel\Service\{
    FollowUpSeries, FunnelAccess, FunnelAfter, FunnelBridges, FunnelContents, FunnelCounter, FunnelEconomics, FunnelExtraSteps, FunnelGraph,
    FunnelHandover, FunnelKinds, FunnelLinkClicks, FunnelLinkCounter, FunnelPages, FunnelPlans, FunnelService, FunnelSources, FunnelStats, FunnelTransitions,
    FunnelWriter, HookAddresses, SeriesPlan, VisitorLimiter};
use Vizyon\Feature\Mail\Service\{NewsletterGateway, NewsletterReportBook, Suppressions};
use Vizyon\Feature\Website\Service\WebsiteService;
use Vizyon\Shared\Http\{ClientAddress, JsonResponder};

return static function (Container $container): void {
    $settings = static fn (string $key) => $container->get('settings')[$key];
    $container->addShared(FunnelExtraSteps::class, fn () => new FunnelExtraSteps($settings('website_origin'), $settings('base_path'), $container->get(NewsletterReportBook::class)));
    $container->addShared(HookAddresses::class, fn () => new HookAddresses($settings('website_origin'), $settings('base_path'),
        fn (string $path, string $locale): ?string => $container->get(WebsiteService::class)->localized($path, $locale)));
    $container->addShared(FunnelPages::class, fn () => new FunnelPages(fn () => $container->get(EntityManagerInterface::class),
        $container->get(ContentCatalog::class), fn () => $container->get(WebsiteService::class), $settings('base_path'), $container->get(HookAddresses::class),
        fn (): bool => $container->get(\Vizyon\Feature\Appointment\Service\PublicAppointments::class)->enabled()));
    $container->addShared(FunnelBridges::class, fn () => new FunnelBridges($container->get(FunnelPages::class), $container->get(HookAddresses::class),
        $container->get(ContentCatalog::class), fn (string $key, string $locale, int $offset) => $container->get(CmsReader::class)->posts($key, $locale, $offset, 50)));
    $container->addShared(FunnelGraph::class)->addArguments([FunnelExtraSteps::class, HookAddresses::class, EntityManagerInterface::class, FunnelPages::class, FunnelBridges::class]);
    $container->addShared(FunnelLinkCounter::class)->addArguments([EntityManagerInterface::class]);
    $container->addShared(FunnelLinkClicks::class, fn () => new FunnelLinkClicks($container->get(EntityManagerInterface::class),
        $container->get(VisitorLimiter::class), $container->get(FunnelLinkCounter::class), $settings('base_path')));
    $container->addShared(FunnelLinkController::class)->addArguments([FunnelLinkClicks::class, ClientAddress::class]);
    $container->addShared(FunnelHandover::class)->addArguments([NewsletterGateway::class, FollowUpSeries::class]);
    $container->addShared(FunnelWriter::class)->addArguments([FunnelHandover::class, EntityManagerInterface::class, FunnelPages::class, FunnelBridges::class, FunnelPlans::class, FunnelKinds::class]);
    $container->addShared(FunnelContents::class)->addArguments([EntityManagerInterface::class, ContentCatalog::class, SectionMedia::class, MediaCleanup::class]);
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
    $container->addShared(FunnelService::class)->addArguments([EntityManagerInterface::class, FunnelAccess::class, FunnelGraph::class, FunnelWriter::class, FunnelStats::class, NewsletterReportBook::class, FunnelHandover::class, FunnelPages::class, FunnelBridges::class, FunnelEconomics::class, FunnelPlans::class, FunnelTransitions::class, FunnelKinds::class, FunnelContents::class]);
    $container->addShared(FunnelAdminController::class)->addArguments([AuthService::class, FunnelService::class, JsonResponder::class]);
};
