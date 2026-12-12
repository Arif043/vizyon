<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use League\Container\Container;
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\Download\Controller\{DownloadAdminController, DownloadPublicController};
use Vizyon\Feature\Download\Service\{DownloadAccess, DownloadFiles, DownloadMails, DownloadRateLimiter, DownloadRequests, DownloadRetention,
    HostingerReach, LeadService, OfferService, PublicDownloads, ReachGateway, ReachSync};
use Vizyon\Feature\General\Service\GeneralService;
use Vizyon\Feature\Media\Service\{MediaCleanup, MediaService, MediaStorage};
use Vizyon\Feature\Mail\Service\{MailOutbox, MailTransport};
use Vizyon\Shared\Http\{ClientAddress, JsonResponder};
use Vizyon\Shared\View\PhpRenderer;

return static function (Container $container): void {
    $settings = static fn (string $key) => $container->get('settings')[$key];
    $container->addShared(DownloadFiles::class, fn () => new DownloadFiles($settings('download_directory')));
    $container->addShared(DownloadAccess::class, fn () => new DownloadAccess($container->get(GeneralService::class), $container->get(MailTransport::class), $settings('website_origin')));
    $container->addShared(DownloadMails::class, fn () => new DownloadMails($settings('website_origin'), $settings('base_path'), $container->get(\Vizyon\Feature\General\Service\MailTextService::class)));
    $container->addShared(DownloadRateLimiter::class, fn () => new DownloadRateLimiter($settings('download_limits_directory')));
    $container->addShared(OfferService::class)->addArguments([EntityManagerInterface::class, DownloadAccess::class, DownloadFiles::class, ReachGateway::class,
        MediaService::class, MediaStorage::class, MediaCleanup::class]);
    $container->addShared(LeadService::class)->addArguments([EntityManagerInterface::class, DownloadAccess::class, ReachGateway::class]);
    $container->addShared(PublicDownloads::class)->addArguments([EntityManagerInterface::class, DownloadFiles::class]);
    $container->addShared(DownloadRequests::class)->addArguments([EntityManagerInterface::class, PublicDownloads::class, DownloadAccess::class,
        DownloadMails::class, MailOutbox::class, DownloadRateLimiter::class]);
    $container->addShared(DownloadRetention::class)->addArguments([EntityManagerInterface::class, MailOutbox::class])->addTag('mail.tasks');
    $container->addShared(ReachGateway::class, fn () => new HostingerReach($settings('reach')['token'], $settings('reach')['profile'], $settings('reach')['tags']));
    $container->addShared(ReachSync::class)->addArguments([EntityManagerInterface::class, ReachGateway::class])->addTag('mail.tasks');
    $container->addShared(\Vizyon\Feature\Download\Middleware\VisitorHeaders::class);
    $container->addShared(DownloadAdminController::class)->addArguments([AuthService::class, OfferService::class, LeadService::class, JsonResponder::class]);
    $container->addShared(DownloadPublicController::class, fn () => new DownloadPublicController($container->get(PublicDownloads::class),
        $container->get(DownloadRequests::class), $container->get(JsonResponder::class), $container->get(ClientAddress::class),
        $container->get(PhpRenderer::class), $container->get('settings')));
};
