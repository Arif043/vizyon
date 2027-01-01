<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use League\Container\Container;
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\Download\Service\{DownloadAccess, DownloadRateLimiter, FollowUpSeries};
use Vizyon\Feature\Mail\Service\{NewsletterGateway, NewsletterReportBook};
use Vizyon\Feature\Website\Service\WebsiteService;
use Vizyon\Feature\Funnel\Controller\{FunnelAdminController, FunnelLinkController};
use Vizyon\Feature\Funnel\Service\{FunnelExtraSteps, FunnelGraph, FunnelHandover, FunnelLinkClicks, FunnelLinkCounter, FunnelService, FunnelSources, FunnelStats, FunnelWriter, HookAddresses};
use Vizyon\Shared\Http\{ClientAddress, JsonResponder};

return static function (Container $container): void {
    $settings = static fn (string $key) => $container->get('settings')[$key];
    $container->addShared(FunnelExtraSteps::class, fn () => new FunnelExtraSteps($settings('website_origin'), $settings('base_path'), $container->get(NewsletterReportBook::class)));
    $container->addShared(HookAddresses::class, fn () => new HookAddresses($settings('website_origin'), $settings('base_path'),
        fn (string $path, string $locale): ?string => $container->get(WebsiteService::class)->localized($path, $locale)));
    $container->addShared(FunnelGraph::class)->addArguments([FunnelExtraSteps::class, HookAddresses::class]);
    $container->addShared(FunnelLinkCounter::class)->addArguments([EntityManagerInterface::class]);
    $container->addShared(FunnelLinkClicks::class, fn () => new FunnelLinkClicks($container->get(EntityManagerInterface::class),
        $container->get(DownloadRateLimiter::class), $container->get(FunnelLinkCounter::class), $settings('base_path')));
    $container->addShared(FunnelLinkController::class)->addArguments([FunnelLinkClicks::class, ClientAddress::class]);
    $container->addShared(FunnelHandover::class)->addArguments([NewsletterGateway::class, FollowUpSeries::class]);
    $container->addShared(FunnelWriter::class)->addArguments([FunnelHandover::class]);
    $container->addShared(FunnelSources::class)->addArguments([EntityManagerInterface::class]);
    $container->addShared(FunnelStats::class)->addArguments([EntityManagerInterface::class]);
    $container->addShared(FunnelService::class)->addArguments([EntityManagerInterface::class, DownloadAccess::class, FunnelGraph::class, FunnelWriter::class, FunnelStats::class, NewsletterReportBook::class, FunnelHandover::class]);
    $container->addShared(FunnelAdminController::class)->addArguments([AuthService::class, FunnelService::class, JsonResponder::class]);
};
