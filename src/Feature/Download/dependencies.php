<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use League\Container\Container;
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\Appointment\Service\CancelKey;
use Vizyon\Feature\Download\Controller\{DownloadAdminController, DownloadPublicController, FunnelPublicController};
use Vizyon\Feature\Download\Service\{DownloadAccess, DownloadFiles, DownloadMails, DownloadRateLimiter, DownloadRequests, DownloadRetention,
    FollowUpSeries, FunnelCounter, FunnelEvents, FunnelGoals, LeadFeedback, LeadService, OfferService, NewsletterSync, PublicDownloads, SeriesMails, SeriesPlan, Unsubscribes};
use Vizyon\Feature\Funnel\Service\FunnelSources;
use Vizyon\Feature\General\Service\GeneralService;
use Vizyon\Feature\Media\Service\{MediaCleanup, MediaService, MediaStorage};
use Vizyon\Feature\Mail\Service\{MailOutbox, MailTransport, NewsletterGateway};
use Vizyon\Shared\Http\{ClientAddress, JsonResponder};
use Vizyon\Feature\Website\Service\{WebsiteDownloadRouter, WebsiteService};
use Vizyon\Shared\View\PhpRenderer;

return static function (Container $container): void {
    $settings = static fn (string $key) => $container->get('settings')[$key];
    $container->addShared(DownloadFiles::class, fn () => new DownloadFiles($settings('download_directory')));
    $container->addShared(DownloadAccess::class, fn () => new DownloadAccess($container->get(GeneralService::class), $container->get(MailTransport::class), $settings('website_origin')));
    $container->addShared(DownloadMails::class, fn () => new DownloadMails($settings('website_origin'), $settings('base_path'), $container->get(\Vizyon\Feature\General\Service\MailTextService::class)));
    $container->addShared(DownloadRateLimiter::class, fn () => new DownloadRateLimiter($settings('download_limits_directory')));
    // Own pages of offers exist once the website has the template website/download-page.
    $container->addShared('download.pages', fn (): bool => is_file($settings('website_templates') . '/' . WebsiteDownloadRouter::TEMPLATE . '.php'));
    $container->addShared(OfferService::class, fn () => new OfferService($container->get(EntityManagerInterface::class), $container->get(DownloadAccess::class),
        $container->get(DownloadFiles::class), $container->get(NewsletterGateway::class), $container->get(MediaService::class), $container->get(MediaStorage::class),
        $container->get(MediaCleanup::class), $container->get('download.pages'),
        fn (string $path, string $locale): bool => $container->get(WebsiteService::class)->owns($path, $locale)));
    $container->addShared(LeadService::class)->addArguments([EntityManagerInterface::class, DownloadAccess::class, NewsletterGateway::class]);
    $container->addShared(PublicDownloads::class)->addArguments([EntityManagerInterface::class, DownloadFiles::class]);
    // Funnel: counters per step and source, and the follow-up series with its unsubscribe link; the diagram lives in Feature/Funnel.
    $container->addShared(FunnelCounter::class)->addArguments([EntityManagerInterface::class]);
    $container->addShared(SeriesPlan::class)->addArguments([CancelKey::class]);
    $container->addShared(SeriesMails::class, fn () => new SeriesMails($settings('website_origin'), $settings('base_path'), $container->get(\Vizyon\Feature\General\Service\MailTextService::class)));
    $container->addShared(FunnelEvents::class)->addArguments([PublicDownloads::class, DownloadRateLimiter::class, FunnelCounter::class, FunnelSources::class]);
    $container->addShared(LeadFeedback::class)->addArguments([EntityManagerInterface::class, FunnelCounter::class])->addTag('mail.feedback');
    $container->addShared(Unsubscribes::class)->addArguments([EntityManagerInterface::class, FunnelCounter::class]);
    $container->addShared(DownloadRequests::class)->addArguments([EntityManagerInterface::class, PublicDownloads::class, DownloadAccess::class,
        DownloadMails::class, MailOutbox::class, DownloadRateLimiter::class, FunnelCounter::class, SeriesPlan::class, FunnelSources::class, \Vizyon\Feature\Funnel\Service\FunnelPages::class]);
    $container->addShared(DownloadRetention::class)->addArguments([EntityManagerInterface::class, MailOutbox::class])->addTag('mail.tasks');
    $container->addShared(NewsletterSync::class)->addArguments([EntityManagerInterface::class, NewsletterGateway::class])->addTag('mail.tasks');
    // Goals run before the series, so a contact who booked gets no further e-mail of a series that stops on bookings.
    $container->addShared(FunnelGoals::class)->addArguments([EntityManagerInterface::class, FunnelCounter::class])->addTag('mail.tasks');
    $container->addShared(FollowUpSeries::class, fn () => new FollowUpSeries($container->get(EntityManagerInterface::class), $container->get(SeriesPlan::class),
        $container->get(SeriesMails::class), $container->get(MailOutbox::class), $container->get(FunnelCounter::class), $container->get(DownloadAccess::class),
        null, $container->get(\Vizyon\Feature\Funnel\Service\FunnelAfter::class)))->addTag('mail.tasks');
    $container->addShared(\Vizyon\Feature\Download\Middleware\VisitorHeaders::class);
    $container->addShared(DownloadAdminController::class)->addArguments([AuthService::class, OfferService::class, LeadService::class, JsonResponder::class]);
    $container->addShared(FunnelPublicController::class, fn () => new FunnelPublicController($container->get(FunnelEvents::class), $container->get(DownloadRequests::class),
        $container->get(Unsubscribes::class), $container->get(JsonResponder::class), $container->get(ClientAddress::class), $container->get(PhpRenderer::class), $container->get('settings')));
    $container->addShared(DownloadPublicController::class, fn () => new DownloadPublicController($container->get(PublicDownloads::class),
        $container->get(DownloadRequests::class), $container->get(JsonResponder::class), $container->get(ClientAddress::class),
        $container->get(PhpRenderer::class), $container->get('settings')));
};
