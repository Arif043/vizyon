<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use League\Container\Container;
use Vizyon\Feature\Appointment\Service\{AppointmentRules, CancelKey};
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\Funnel\Service\{ConfirmationMails, FunnelAccess, FunnelCounter, FunnelPages, FunnelSources, PublicFunnels, VisitorLimiter};
use Vizyon\Feature\General\Service\MailTextService;
use Vizyon\Feature\Mail\Service\MailOutbox;
use Vizyon\Feature\Payment\Service\PaymentGateway;
use Vizyon\Feature\Sale\Controller\{BuyerController, PaymentController, SaleAdminController, SalePageController, SaleView};
use Vizyon\Feature\Sale\Service\{Access, Buyers, Catalog, Checkouts, Journey, OrderTokens, Payments, PublicSale, SaleAdmin, SaleMails, SaleNumbers, SaleRevenue, SaleKind, SaleStations};
use Vizyon\Shared\Http\{ClientAddress, JsonResponder};
use Vizyon\Shared\View\PhpRenderer;
use Vizyon\Feature\Website\Service\{WebsitePageView, WebsiteService};

return static function (Container $container): void {
    $url = static fn (): string => $container->get('settings')['website_origin'] . $container->get('settings')['base_path'];
    $container->addShared(OrderTokens::class)->addArguments([EntityManagerInterface::class, CancelKey::class]);
    $container->addShared(Catalog::class)->addArguments([EntityManagerInterface::class, PublicFunnels::class]);
    $container->addShared(Checkouts::class, fn () => new Checkouts($container->get(EntityManagerInterface::class), $container->get(PaymentGateway::class),
        $container->get(Catalog::class), $container->get(OrderTokens::class), $container->get(VisitorLimiter::class), $container->get(FunnelCounter::class),
        $container->get(FunnelSources::class), $container->get(FunnelPages::class), $url()));
    $container->addShared(SaleMails::class, fn () => new SaleMails($container->get(EntityManagerInterface::class), $container->get(FunnelAccess::class),
        $container->get(MailOutbox::class), $container->get(MailTextService::class), $container->get(AppointmentRules::class), $container->get(OrderTokens::class), $url()));
    $container->addShared(Buyers::class)->addArguments([EntityManagerInterface::class, FunnelAccess::class, ConfirmationMails::class, MailOutbox::class, FunnelCounter::class]);
    $container->addShared(Payments::class)->addArguments([EntityManagerInterface::class, FunnelCounter::class, Buyers::class, SaleMails::class]);
    $container->addShared(Journey::class)->addArguments([EntityManagerInterface::class, Catalog::class, OrderTokens::class, Checkouts::class, FunnelCounter::class, FunnelPages::class]);
    $container->addShared(Access::class)->addArguments([EntityManagerInterface::class, OrderTokens::class, PublicFunnels::class, FunnelPages::class]);
    $container->addShared(PublicSale::class)->addArguments([Catalog::class, Checkouts::class, PaymentGateway::class, FunnelPages::class]);
    $container->addShared(SaleNumbers::class)->addArguments([EntityManagerInterface::class, PaymentGateway::class]);
    $container->addShared(SaleKind::class)->addArguments([Catalog::class, SaleNumbers::class])->addTag('funnel.kind');
    $container->addShared(SaleRevenue::class)->addArguments([EntityManagerInterface::class, SaleNumbers::class])->addTag('funnel.revenue');
    $container->addShared(SaleAdmin::class)->addArguments([EntityManagerInterface::class, FunnelAccess::class]);
    $container->addShared(SaleStations::class, fn () => new SaleStations($container->get(PublicSale::class), $container->get(Journey::class),
        $container->get(Access::class), $container->get('settings')['base_path']));
    $container->addShared(SaleView::class, fn () => new SaleView($container->get(PhpRenderer::class), $container->get('settings')));
    $container->addShared(SalePageController::class)->addArguments([PublicSale::class, WebsiteService::class, WebsitePageView::class, ClientAddress::class]);
    $container->addShared(BuyerController::class)->addArguments([Journey::class, Access::class, SaleView::class]);
    $container->addShared(PaymentController::class)->addArguments([PaymentGateway::class, Payments::class, EntityManagerInterface::class, OrderTokens::class,
        JsonResponder::class, SaleView::class, Journey::class]);
    $container->addShared(SaleAdminController::class)->addArguments([AuthService::class, SaleAdmin::class, JsonResponder::class]);
};
