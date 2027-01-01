<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use League\Container\Container;
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\Appointment\Service\CancelKey;
use Vizyon\Feature\Download\Service\{DownloadFiles, FreeDownloads};
use Vizyon\Feature\Funnel\Controller\{FunnelPublicController, FunnelStoreController, SignUpController};
use Vizyon\Feature\Email\Service\{EmailPreview, EmailUsage, MailingAccess};
use Vizyon\Feature\Funnel\Service\{FunnelEmailUsage, FunnelKinds};
use Vizyon\Feature\Funnel\Service\{
    ConfirmationMails, FollowUpSeries, FunnelAccess, FunnelCounter, FunnelEvents, FunnelGoals, FunnelSources, ContactFeedback, ContactRequests, ContactRetention,
    Contacts, NewsletterSync, FunnelStore, PublicFunnels, SeriesMails, SeriesPlan, Unsubscribes, VisitorLimiter};
use Vizyon\Feature\General\Service\GeneralService;
use Vizyon\Feature\Media\Service\{MediaCleanup, MediaService, MediaStorage};
use Vizyon\Feature\Mail\Service\{MailOutbox, MailTransport, NewsletterGateway};
use Vizyon\Shared\Http\{ClientAddress, JsonResponder};
use Vizyon\Feature\Website\Service\{WebsiteFunnelRouter, WebsiteService};
use Vizyon\Shared\View\PhpRenderer;

return static function (Container $container): void {
    $settings = static fn (string $key) => $container->get('settings')[$key];
    $container->addShared(FunnelAccess::class, fn () => new FunnelAccess($container->get(GeneralService::class), $container->get(MailTransport::class), $settings('website_origin')));
    $container->addShared(ConfirmationMails::class, fn () => new ConfirmationMails($settings('website_origin'), $settings('base_path'), $container->get(\Vizyon\Feature\General\Service\MailTextService::class)));
    $container->addShared(VisitorLimiter::class, fn () => new VisitorLimiter($settings('visitor_limits_directory')));
    // Own pages of funnels exist once the website has the template website/download-page.
    $container->addShared('funnel.pages', fn (): bool => is_file($settings('website_templates') . '/' . WebsiteFunnelRouter::TEMPLATE . '.php'));
    $container->addShared(FunnelStore::class, fn () => new FunnelStore($container->get(EntityManagerInterface::class), $container->get(FunnelAccess::class),
        $container->get(DownloadFiles::class), $container->get(NewsletterGateway::class), $container->get(MediaService::class), $container->get(MediaStorage::class),
        $container->get(MediaCleanup::class), $container->get(FunnelKinds::class), $container->get('funnel.pages'),
        fn (string $path, string $locale): bool => $container->get(WebsiteService::class)->owns($path, $locale)));
    // The e-mail feature knows nothing about funnels; these answer its three questions.
    $container->addShared(MailingAccess::class, fn () => $container->get(FunnelAccess::class));
    $container->addShared(EmailPreview::class, fn () => $container->get(SeriesMails::class));
    $container->addShared(EmailUsage::class, FunnelEmailUsage::class)->addArguments([EntityManagerInterface::class]);
    $container->addShared(Contacts::class)->addArguments([EntityManagerInterface::class, FunnelAccess::class, NewsletterGateway::class]);
    $container->addShared(PublicFunnels::class)->addArguments([EntityManagerInterface::class, DownloadFiles::class]);
    $container->addShared(FreeDownloads::class, fn () => $container->get(PublicFunnels::class));
    // Counters per step and source, and the follow-up series with its unsubscribe link.
    $container->addShared(FunnelCounter::class)->addArguments([EntityManagerInterface::class]);
    $container->addShared(SeriesPlan::class)->addArguments([CancelKey::class]);
    $container->addShared(SeriesMails::class, fn () => new SeriesMails($settings('website_origin'), $settings('base_path'), $container->get(\Vizyon\Feature\General\Service\MailTextService::class)));
    $container->addShared(FunnelEvents::class)->addArguments([PublicFunnels::class, VisitorLimiter::class, FunnelCounter::class, FunnelSources::class]);
    $container->addShared(ContactFeedback::class)->addArguments([EntityManagerInterface::class, FunnelCounter::class])->addTag('mail.feedback');
    $container->addShared(Unsubscribes::class)->addArguments([EntityManagerInterface::class, FunnelCounter::class]);
    $container->addShared(ContactRequests::class)->addArguments([EntityManagerInterface::class, PublicFunnels::class, FunnelAccess::class,
        ConfirmationMails::class, MailOutbox::class, VisitorLimiter::class, FunnelCounter::class, SeriesPlan::class, FunnelSources::class, \Vizyon\Feature\Funnel\Service\FunnelPages::class]);
    $container->addShared(ContactRetention::class)->addArguments([EntityManagerInterface::class, MailOutbox::class])->addTag('mail.tasks');
    $container->addShared(NewsletterSync::class)->addArguments([EntityManagerInterface::class, NewsletterGateway::class])->addTag('mail.tasks');
    // Goals run before the series, so a contact who booked gets no further e-mail of a series that stops on bookings.
    $container->addShared(FunnelGoals::class)->addArguments([EntityManagerInterface::class, FunnelCounter::class])->addTag('mail.tasks');
    $container->addShared(FollowUpSeries::class, fn () => new FollowUpSeries($container->get(EntityManagerInterface::class), $container->get(SeriesPlan::class),
        $container->get(SeriesMails::class), $container->get(MailOutbox::class), $container->get(FunnelCounter::class), $container->get(FunnelAccess::class),
        null, $container->get(\Vizyon\Feature\Funnel\Service\FunnelAfter::class)))->addTag('mail.tasks');
    $container->addShared(FunnelStoreController::class)->addArguments([AuthService::class, FunnelStore::class, Contacts::class, JsonResponder::class]);
    $container->addShared(FunnelPublicController::class, fn () => new FunnelPublicController($container->get(FunnelEvents::class), $container->get(ContactRequests::class),
        $container->get(Unsubscribes::class), $container->get(JsonResponder::class), $container->get(ClientAddress::class), $container->get(PhpRenderer::class), $container->get('settings')));
    $container->addShared(SignUpController::class, fn () => new SignUpController($container->get(PublicFunnels::class),
        $container->get(ContactRequests::class), $container->get(JsonResponder::class), $container->get(ClientAddress::class),
        $container->get(PhpRenderer::class), $container->get('settings')));
};
