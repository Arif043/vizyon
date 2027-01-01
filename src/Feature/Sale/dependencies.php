<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use League\Container\Container;
use Vizyon\Feature\Appointment\Service\{AppointmentRules, CancelKey};
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\Download\Service\{DownloadAccess, DownloadMails, DownloadRateLimiter, FunnelCounter, PublicDownloads};
use Vizyon\Feature\Funnel\Service\{FunnelPages, FunnelSources};
use Vizyon\Feature\General\Service\MailTextService;
use Vizyon\Feature\Mail\Service\MailOutbox;
use Vizyon\Feature\Payment\Service\PaymentGateway;
use Vizyon\Feature\Sale\Controller\{BuyerController, PaymentController, SaleAdminController, SalePageController, SaleView};
use Vizyon\Feature\Sale\Service\{Access, Buyers, Catalog, Checkouts, Journey, OrderTokens, Payments, PublicSale, SaleAdmin, SaleMails, SaleNumbers, SaleRevenue};
use Vizyon\Shared\Http\{ClientAddress, JsonResponder};
use Vizyon\Shared\View\PhpRenderer;

return static function (Container $container): void {
    $url = static fn (): string => $container->get('settings')['website_origin'] . $container->get('settings')['base_path'];
    $container->addShared(OrderTokens::class)->addArguments([EntityManagerInterface::class, CancelKey::class]);
    $container->addShared(Catalog::class)->addArguments([EntityManagerInterface::class, PublicDownloads::class]);
    $container->addShared(Checkouts::class, fn () => new Checkouts($container->get(EntityManagerInterface::class), $container->get(PaymentGateway::class),
        $container->get(Catalog::class), $container->get(OrderTokens::class), $container->get(DownloadRateLimiter::class), $container->get(FunnelCounter::class),
        $container->get(FunnelSources::class), $url()));
    $container->addShared(SaleMails::class, fn () => new SaleMails($container->get(EntityManagerInterface::class), $container->get(DownloadAccess::class),
        $container->get(MailOutbox::class), $container->get(MailTextService::class), $container->get(AppointmentRules::class), $container->get(OrderTokens::class), $url()));
    $container->addShared(Buyers::class)->addArguments([EntityManagerInterface::class, DownloadAccess::class, DownloadMails::class, MailOutbox::class, FunnelCounter::class]);
    $container->addShared(Payments::class)->addArguments([EntityManagerInterface::class, FunnelCounter::class, Buyers::class, SaleMails::class]);
    $container->addShared(Journey::class)->addArguments([EntityManagerInterface::class, Catalog::class, OrderTokens::class, Checkouts::class, FunnelCounter::class]);
    $container->addShared(Access::class)->addArguments([EntityManagerInterface::class, OrderTokens::class, PublicDownloads::class, FunnelPages::class]);
    $container->addShared(PublicSale::class)->addArguments([Catalog::class, Checkouts::class, PaymentGateway::class, FunnelPages::class]);
    $container->addShared(SaleNumbers::class)->addArguments([EntityManagerInterface::class, PaymentGateway::class]);
    $container->addShared(SaleRevenue::class)->addArguments([EntityManagerInterface::class, SaleNumbers::class])->addTag('funnel.revenue');
    $container->addShared(SaleAdmin::class)->addArguments([EntityManagerInterface::class, DownloadAccess::class]);
    $container->addShared(SaleView::class, fn () => new SaleView($container->get(PhpRenderer::class), $container->get('settings')));
    $container->addShared(SalePageController::class)->addArguments([PublicSale::class, SaleView::class, ClientAddress::class]);
    $container->addShared(BuyerController::class)->addArguments([Journey::class, Access::class, SaleView::class]);
    $container->addShared(PaymentController::class)->addArguments([PaymentGateway::class, Payments::class, EntityManagerInterface::class, OrderTokens::class,
        JsonResponder::class, SaleView::class]);
    $container->addShared(SaleAdminController::class)->addArguments([AuthService::class, SaleAdmin::class, JsonResponder::class]);
};
